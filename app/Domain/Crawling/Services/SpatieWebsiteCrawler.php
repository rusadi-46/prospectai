<?php

namespace App\Domain\Crawling\Services;

use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Crawling\Spatie\LeadCrawlObserver;
use App\Domain\Crawling\Spatie\SafeCrawlProfile;
use App\Domain\Leads\Models\Lead;
use App\Support\Security\HostScope;
use App\Support\Security\PublicUrlGuard;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Spatie\Crawler\Crawler;

/**
 * Alternative crawl engine built on spatie/crawler (concurrent, link-graph aware).
 *
 * Security is NOT delegated to the package. Every request, including each redirect hop, passes through a Guzzle
 * middleware that re-validates the target with PublicUrlGuard (public IPs only, ports 80/443, no credentials),
 * pins the validated IPs into cURL, caps the download size, and keeps redirects on the lead's own site.
 * JavaScript execution (Browsershot) is never enabled, robots.txt is enforced by RobotsGate, and the crawl is bounded
 * by page, depth and wall-clock limits.
 */
class SpatieWebsiteCrawler
{
    public function __construct(private SafeWebsiteCrawler $helper) {}

    public function crawl(Lead $lead): CrawlRun
    {
        if (! $lead->website_url) {
            throw new RuntimeException('Lead has no website URL.');
        }
        $start = app(PublicUrlGuard::class)->validate($lead->website_url)['url'];
        $run = CrawlRun::create(['lead_id' => $lead->id, 'status' => 'running', 'started_at' => now()]);

        try {
            $observer = new LeadCrawlObserver($run, $this->helper);
            $maxBytes = (int) config('prospectai.crawler.max_response_kb', 2048) * 1024;

            $crawler = new Crawler($this->client($start, $maxBytes), (int) config('prospectai.crawler.spatie.concurrency', 2));
            $crawler->setCrawlProfile(new SafeCrawlProfile($start, app(RobotsGate::class)))
                ->setCrawlObserver($observer)
                ->setTotalCrawlLimit((int) config('prospectai.crawler.max_pages', 12))
                ->setMaximumDepth($this->depthFor($lead))
                ->setDelayBetweenRequests((int) config('prospectai.crawler.spatie.delay_ms', 350))
                ->setTotalExecutionTimeLimit((int) config('prospectai.crawler.spatie.time_limit', 90))
                ->setMaximumResponseSize($maxBytes)
                ->setParseableMimeTypes(['text/html', 'application/xhtml+xml'])
                ->ignoreRobots()          // enforced by SafeCrawlProfile → RobotsGate (guarded fetch)
                ->rejectNofollowLinks()
                ->doNotExecuteJavaScript();
            $crawler->startCrawling($start);

            $visited = array_values(array_unique($observer->visited));
            if ($visited === [] && $observer->errors !== []) {
                throw new RuntimeException('Spatie crawl fetched no pages: '.Str::limit($observer->errors[0], 300));
            }
            $this->helper->completeRun($run, $lead, $visited, $observer->firstTitle, $observer->emails, $visited[0] ?? $start);
            $run->update(['summary' => ['visited_urls' => $visited, 'engine' => 'spatie', 'failed' => count($observer->errors)]]);
        } catch (\Throwable $e) {
            $run->update(['status' => 'failed', 'error_message' => Str::limit($e->getMessage(), 1000), 'finished_at' => now()]);
            throw $e;
        }

        return $run->fresh('pages');
    }

    /** Per-lead depth (set when found through search), clamped to the configured ceiling; otherwise the engine default. */
    private function depthFor(Lead $lead): int
    {
        $ceiling = max(1, (int) config('prospectai.crawler.max_crawl_depth', 5));
        $own = (int) ($lead->source_metadata['crawl_depth'] ?? 0);

        return $own > 0 ? min($own, $ceiling) : (int) config('prospectai.crawler.spatie.max_depth', 3);
    }

    private function client(string $startUrl, int $maxBytes): Client
    {
        $guard = app(PublicUrlGuard::class);
        $stack = HandlerStack::create();
        // Placed inside the redirect middleware so it runs for the first request AND for every redirect hop.
        $stack->before('prepare_body', function (callable $handler) use ($guard, $maxBytes, $startUrl) {
            return function (RequestInterface $request, array $options) use ($handler, $guard, $maxBytes, $startUrl) {
                try {
                    $uri = (string) $request->getUri();
                    $validated = $guard->validate($uri);
                    if (! HostScope::same($uri, $startUrl)) {
                        throw new RuntimeException('Request leaves the lead\'s site.');
                    }
                } catch (RuntimeException $e) {
                    return Create::rejectionFor(new RequestException('Blocked: '.$e->getMessage(), $request));
                }
                if (! empty($validated['curl'])) {
                    $options['curl'] = ($options['curl'] ?? []) + $validated['curl'];
                }
                $options['progress'] = function ($dlTotal, $dlNow) use ($maxBytes) {
                    if ($dlNow > $maxBytes || $dlTotal > $maxBytes) {
                        throw new RuntimeException('Response exceeds configured size limit.');
                    }
                };

                return $handler($request, $options);
            };
        }, 'public_url_guard');

        return new Client([
            'handler' => $stack,
            'cookies' => false,
            'verify' => true,
            'connect_timeout' => 5,
            'timeout' => (int) config('prospectai.crawler.timeout', 12),
            'allow_redirects' => ['max' => 3, 'strict' => false, 'protocols' => ['http', 'https'], 'track_redirects' => true],
            'headers' => ['User-Agent' => (string) config('prospectai.crawler.user_agent'), 'Accept' => 'text/html,application/xhtml+xml'],
        ]);
    }
}
