<?php

namespace App\Domain\Crawling\Services;

use App\Domain\Crawling\Models\CrawlPage;
use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Leads\Models\Lead;
use App\Support\Security\HostScope;
use App\Support\Security\PublicUrlGuard;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class SafeWebsiteCrawler
{
    public function crawl(Lead $lead): CrawlRun
    {
        if (! $lead->website_url) {
            throw new RuntimeException('Lead has no website URL.');
        }

        // Fail fast: an unsafe start URL is rejected before any run record or network request exists.
        $start = $this->validatePublicUrl($lead->website_url);

        $run = CrawlRun::create(['lead_id' => $lead->id, 'status' => 'running', 'started_at' => now()]);
        try {
            $queue = [$start];
            $emails = [];
            $firstTitle = null;
            $seen = [];
            $max = (int) config('prospectai.crawler.max_pages', 12);

            while ($queue && count($seen) < $max) {
                $url = array_shift($queue);
                $normalized = $this->validatePublicUrl($url);
                if (isset($seen[$normalized])) {
                    continue;
                }
                $seen[$normalized] = true;

                if (! app(RobotsGate::class)->allows($normalized)) {
                    continue; // disallowed by the site's robots.txt
                }

                $response = $this->fetchWithoutAutomaticRedirects($normalized);
                if ($response['status'] >= 300 && $response['status'] < 400 && $response['location']) {
                    $redirect = $this->absoluteUrl($normalized, $response['location']);
                    $this->validatePublicUrl($redirect);
                    if (! HostScope::same($redirect, (string) $lead->website_url)) {
                        continue; // never follow a redirect off the lead's own site
                    }
                    if (count($seen) < $max) {
                        $queue[] = $redirect;
                    }

                    continue;
                }

                if (! $this->isHtml($response['content_type'])) {
                    continue; // only parse HTML documents
                }

                $html = $response['body'];
                $page = $this->extract($normalized, $response['status'], $html);
                $firstTitle ??= $page['title'] ?? null;
                $emails = array_merge($emails, $page['_emails'] ?? []);
                unset($page['_emails']);
                $page['crawl_run_id'] = $run->id;
                CrawlPage::updateOrCreate(
                    ['crawl_run_id' => $run->id, 'url' => $normalized],
                    $page
                );

                foreach ($page['links'] as $link) {
                    if (count($queue) + count($seen) >= $max * 2) {
                        break;
                    }
                    $candidate = $this->absoluteUrl($normalized, $link);
                    if ($candidate && parse_url($candidate, PHP_URL_HOST) === parse_url($normalized, PHP_URL_HOST)) {
                        $queue[] = $candidate;
                    }
                }
                usleep(350000);
            }

            $this->completeRun($run, $lead, array_keys($seen), $firstTitle, $emails, $normalized ?? $lead->website_url);
        } catch (\Throwable $e) {
            $run->update(['status' => 'failed', 'error_message' => Str::limit($e->getMessage(), 1000), 'finished_at' => now()]);
            throw $e;
        }

        return $run->fresh('pages');
    }

    /** Shared by every crawl engine: close the run, stamp the lead, adopt the site title as name, store contacts. */
    public function completeRun(CrawlRun $run, Lead $lead, array $visitedUrls, ?string $firstTitle, array $emails, string $sourceUrl): void
    {
        $run->update([
            'status' => 'completed',
            'pages_crawled' => count($visitedUrls),
            'summary' => ['visited_urls' => $visitedUrls],
            'finished_at' => now(),
        ]);
        // A successful crawl clears the failed-attempt counter so a later refresh starts with a full allowance.
        $meta = $lead->source_metadata ?? [];
        unset($meta['crawl_attempts'], $meta['crawl_queued_at']);
        $lead->update(['last_crawled_at' => now(), 'source_metadata' => $meta]);
        // A lead created from a bare URL is named after its domain; use the site's own title once known.
        if ($firstTitle && $lead->business_name === $lead->domain) {
            $lead->update(['business_name' => Str::limit(trim(preg_split('/\s[|\-–—]\s/u', $firstTitle)[0]) ?: $lead->domain, 120, '')]);
        }
        $this->storeContacts($lead, $emails, $sourceUrl);
        $this->storeReachability($lead, $run);
    }

    /** WhatsApp / phone / social profiles from the links saved for this run (works for both crawl engines). */
    public function storeReachability(Lead $lead, CrawlRun $run): void
    {
        $links = (function () use ($run) {
            foreach (CrawlPage::where('crawl_run_id', $run->id)->pluck('links') as $pageLinks) {
                yield from (array) $pageLinks;
            }
        })();
        $reach = ReachabilityExtractor::fromLinks($links);
        if (! $reach['whatsapp'] && ! $reach['phone'] && $reach['socials'] === []) {
            return;
        }
        $lead->refresh();
        $meta = $lead->source_metadata ?? [];
        $meta['reach'] = array_filter(['whatsapp' => $reach['whatsapp'], 'phone' => $reach['phone'], 'socials' => $reach['socials'] ?: null]);
        $update = ['source_metadata' => $meta];
        if (! $lead->phone && $reach['phone']) {
            $update['phone'] = '+'.$reach['phone'];   // never overwrites a number from Google or typed by hand
        }
        $lead->update($update);
    }

    /** @var array<string, array<int, mixed>> validated URL => cURL options pinning DNS results */
    private array $pins = [];

    private function validatePublicUrl(string $url): string
    {
        $validated = app(PublicUrlGuard::class)->validate($url);
        $this->pins[$validated['url']] = $validated['curl'];

        return $validated['url'];
    }

    private function fetchWithoutAutomaticRedirects(string $url): array
    {
        $maxBytes = (int) config('prospectai.crawler.max_response_kb', 2048) * 1024;
        // Abort the transfer as soon as it exceeds the limit (works with the cURL handler, which DNS pinning requires).
        $options = [
            'allow_redirects' => false,
            'verify' => true,
            'progress' => function ($dlTotal, $dlNow) use ($maxBytes) {
                if ($dlNow > $maxBytes || $dlTotal > $maxBytes) {
                    throw new RuntimeException('Response exceeds configured size limit.');
                }
            },
        ];
        if (! empty($this->pins[$url])) {
            $options['curl'] = $this->pins[$url];
        }

        $response = Http::timeout((int) config('prospectai.crawler.timeout', 12))
            ->connectTimeout(5)
            ->withUserAgent(config('prospectai.crawler.user_agent'))
            ->withOptions($options)
            ->withHeaders(['Accept' => 'text/html,application/xhtml+xml'])
            ->get($url);

        $status = $response->status();
        $location = $response->header('Location');
        $body = ($status >= 300 && $status < 400) ? '' : $response->body();
        if (strlen($body) > $maxBytes) {
            throw new RuntimeException('Response exceeds configured size limit.');
        }

        return ['status' => $status, 'location' => $location, 'body' => $body, 'content_type' => (string) $response->header('Content-Type')];
    }

    /** Empty content-type is tolerated (some servers omit it); anything declared must be HTML/XHTML. */
    public function isHtml(?string $contentType): bool
    {
        $ct = strtolower(trim((string) $contentType));

        return $ct === '' || str_contains($ct, 'text/html') || str_contains($ct, 'application/xhtml');
    }

    private function absoluteUrl(string $base, ?string $target): ?string
    {
        if (! $target) {
            return null;
        }
        if (str_starts_with($target, 'http://') || str_starts_with($target, 'https://')) {
            return $target;
        }
        $p = parse_url($base);
        if (str_starts_with($target, '//')) {
            return ($p['scheme'] ?? 'https').':'.$target;
        }
        $origin = ($p['scheme'] ?? 'https').'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        if (str_starts_with($target, '/')) {
            return $origin.$target;
        }
        $path = $p['path'] ?? '/';

        return $origin.rtrim(dirname($path), '/').'/'.$target;
    }

    private function detectTechnologySignals(string $html): array
    {
        $patterns = [
            'cms' => [
                'WordPress' => '/wp-content|wp-includes|name=["\']generator["\'] content=["\']WordPress/i',
                'Shopify' => '/cdn\.shopify\.com|Shopify\.theme/i',
                'Wix' => '/wixstatic\.com|wix-code/i',
                'Squarespace' => '/static\.squarespace\.com|squarespace/i',
                'Webflow' => '/webflow\.com|assets\.website-files\.com/i',
            ],
            'frameworks' => [
                'Next.js' => '/__NEXT_DATA__|_next\/static/i',
                'Nuxt' => '/__NUXT__|_nuxt\//i',
                'React' => '/data-reactroot|react-dom|__REACT/i',
                'Vue.js' => '/data-v-[a-f0-9]+|__VUE__/i',
                'Laravel' => '/laravel_session|csrf-token/i',
                'Angular' => '/ng-version|ng-app/i',
            ],
            'analytics' => [
                'Google Analytics' => '/googletagmanager\.com|google-analytics\.com|gtag\(/i',
                'Meta Pixel' => '/connect\.facebook\.net|fbq\(/i',
                'Hotjar' => '/static\.hotjar\.com|hj\(/i',
                'Google Tag Manager' => '/googletagmanager\.com\/gtm/i',
            ],
            'marketing_tools' => [
                'HubSpot' => '/js\.hs-scripts\.com|hubspot/i',
                'Intercom' => '/widget\.intercom\.io|intercom/i',
                'Crisp' => '/client\.crisp\.chat|crisp\.chat/i',
                'Tawk.to' => '/embed\.tawk\.to|tawk\.to/i',
            ],
        ];

        $signals = [];
        foreach ($patterns as $group => $items) {
            $signals[$group] = [];
            foreach ($items as $name => $pattern) {
                if (preg_match($pattern, $html)) {
                    $signals[$group][] = $name;
                }
            }
        }

        return $signals;
    }

    /** Business e-mail addresses published on the lead's own public pages (mailto links and visible text). */
    public function findEmails(string $html, string $text): array
    {
        $found = [];
        if (preg_match_all('/mailto:([^"\'?\s<>]+)/i', $html, $m)) {
            $found = array_merge($found, $m[1]);
        }
        if (preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $text, $m)) {
            $found = array_merge($found, $m[0]);
        }

        $clean = [];
        foreach ($found as $email) {
            $email = strtolower(trim(rawurldecode($email), " .,;:()[]<>\"'"));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
                continue;
            }
            if (preg_match('/\.(png|jpe?g|gif|webp|svg|css|js)$/', $email)) {
                continue;
            }
            if (preg_match('/@(example\.|sentry|wixpress|domain\.)|^(noreply|no-reply|donotreply)@/', $email)) {
                continue;
            }
            $clean[$email] = true;
        }

        return array_keys($clean);
    }

    public function storeContacts(Lead $lead, array $emails, ?string $sourceUrl): void
    {
        $emails = array_values(array_unique($emails));
        $domain = strtolower(preg_replace('/^www\./', '', (string) $lead->domain));
        // Prefer addresses on the lead's own domain, then role mailboxes; keep at most 5.
        usort($emails, fn ($a, $b) => (int) str_ends_with($b, '@'.$domain) <=> (int) str_ends_with($a, '@'.$domain));
        foreach (array_slice($emails, 0, 5) as $i => $email) {
            $contact = $lead->contacts()->firstOrCreate(
                ['email' => $email],
                ['contact_type' => preg_match('/^(info|hello|halo|contact|kontak|sales|admin|cs|support)@/', $email) ? 'business' : 'named', 'verification_status' => 'unverified', 'source_url' => $sourceUrl, 'is_primary' => false]
            );
            if ($i === 0 && ! $lead->contacts()->where('is_primary', true)->exists()) {
                $contact->update(['is_primary' => true]);
            }
        }
        if (! $lead->email && $emails) {
            $lead->update(['email' => $emails[0]]);
        }
    }

    public function extract(string $url, int $status, string $html): array
    {
        libxml_use_internal_errors(true);
        $dom = new \DOMDocument;
        $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $title = trim($xpath->evaluate('string(//title)'));
        $description = trim($xpath->evaluate('string(//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]/@content)'));
        $canonical = trim($xpath->evaluate('string(//link[contains(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"canonical")]/@href)'));
        $headings = [];
        foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') as $node) {
            $headings[] = ['tag' => strtolower($node->nodeName), 'text' => trim($node->textContent)];
        }
        $links = [];
        foreach ($xpath->query('//a[@href]') as $node) {
            $href = trim($node->getAttribute('href'));
            if ($href && ! str_starts_with($href, '#') && ! str_starts_with(strtolower($href), 'mailto:') && ! str_starts_with(strtolower($href), 'javascript:')) {
                $links[] = $href;
            }
        }
        $images = [];
        foreach ($xpath->query('//img') as $node) {
            $images[] = ['src' => $node->getAttribute('src'), 'alt' => $node->getAttribute('alt')];
        }
        $structuredData = [];
        foreach ($xpath->query('//script[translate(@type,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="application/ld+json"]') as $script) {
            $decoded = json_decode(trim($script->textContent), true);
            if (is_array($decoded)) {
                $structuredData[] = $decoded;
            }
            if (count($structuredData) >= 10) {
                break;
            }
        }
        $text = trim(preg_replace('/\s+/', ' ', $dom->textContent));

        return [
            'url' => $url, 'http_status' => $status, 'title' => $title ?: null,
            'meta_description' => $description ?: null, 'canonical_url' => $canonical ?: null,
            'word_count' => str_word_count($text), 'headings' => array_slice($headings, 0, 100),
            'links' => array_values(array_unique(array_slice($links, 0, 200))),
            'images' => array_slice($images, 0, 200), 'structured_data' => $structuredData,
            'technology_signals' => $this->detectTechnologySignals($html),
            '_emails' => $this->findEmails($html, $text),
        ];
    }
}
