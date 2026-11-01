<?php

namespace App\Domain\Intelligence\Services;

use App\Domain\Intelligence\Models\CompetitorSite;
use App\Domain\Intelligence\Models\CompetitorSnapshot;
use App\Support\Security\PublicUrlGuard;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CompetitorSnapshotService
{
    public function capture(CompetitorSite $competitor): CompetitorSnapshot
    {
        $url = $this->validatePublicUrl($competitor->website_url);
        $fetched = $this->requestWithValidatedRedirects($url);
        $body = $fetched['body'];
        $response = $fetched['response'];
        $signals = $this->extractSignals($fetched['url'], $body, $response->status());
        $score = $this->score($signals);

        return CompetitorSnapshot::create([
            'competitor_site_id' => $competitor->id,
            'signals' => $signals,
            'seo_score' => $score,
            'technology_signals' => $signals['technology_signals'],
            'captured_at' => now(),
            'status' => 'completed',
            'page_count' => 1,
            'content_hash' => hash('sha256', $body),
        ]);
    }

    private function requestWithValidatedRedirects(string $url)
    {
        $max = (int) config('prospectai-competitors.max_redirects', 3);
        for ($i = 0; $i <= $max; $i++) {
            $url = $this->validatePublicUrl($url);
            $response = Http::timeout((int) config('prospectai-competitors.timeout', 12))
                ->connectTimeout(5)
                ->withOptions(['allow_redirects' => false, 'verify' => true, 'stream' => true] + (empty($this->pins[$url]) ? [] : ['curl' => $this->pins[$url]]))
                ->withHeaders([
                    'User-Agent' => config('prospectai-competitors.user_agent'),
                    'Accept' => 'text/html,application/xhtml+xml',
                ])->get($url);
            if (! in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                if (! $response->successful()) {
                    throw new RuntimeException('Competitor returned HTTP '.$response->status());
                }
                $type = strtolower($response->header('Content-Type', ''));
                if (! str_contains($type, 'text/html') && ! str_contains($type, 'application/xhtml+xml')) {
                    throw new RuntimeException('Competitor URL did not return an HTML document.');
                }
                $limit = (int) config('prospectai-competitors.max_bytes', 1048576);
                $contentLength = (int) $response->header('Content-Length', 0);
                if ($contentLength > $limit) {
                    throw new RuntimeException('Competitor page exceeds the configured response-size limit.');
                }
                $stream = $response->toPsrResponse()->getBody();
                $body = $stream->read($limit + 1);
                if (strlen($body) > $limit) {
                    throw new RuntimeException('Competitor page exceeds the configured response-size limit.');
                }

                return ['response' => $response, 'body' => $body, 'url' => $url];
            }
            $location = $response->header('Location');
            if (! $location || $i === $max) {
                throw new RuntimeException('Redirect limit exceeded or invalid redirect.');
            }
            $url = $this->resolveUrl($url, $location);
        }
        throw new RuntimeException('Unable to fetch competitor website.');
    }

    /** @var array<string, array<int, mixed>> validated URL => cURL options pinning DNS results */
    private array $pins = [];

    private function validatePublicUrl(string $url): string
    {
        $validated = app(PublicUrlGuard::class)->validate($url);
        $this->pins[$validated['url']] = $validated['curl'];

        return $validated['url'];
    }

    private function resolveUrl(string $base, string $location): string
    {
        if (preg_match('~^https?://~i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        $origin = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        if (str_starts_with($location, '//')) {
            return $p['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $path = $p['path'] ?? '/';

        return $origin.rtrim(substr($path, 0, (int) strrpos($path, '/') + 1), '/').'/'.$location;
    }

    private function extractSignals(string $url, string $html, int $status): array
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        $xp = new \DOMXPath($dom);
        $text = trim(preg_replace('/\s+/u', ' ', $dom->textContent ?? ''));
        $title = trim($xp->evaluate('string(//title)'));
        $description = trim($xp->evaluate('string(//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]/@content)'));
        $canonical = trim($xp->evaluate('string(//link[contains(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"canonical")]/@href)'));
        $h1 = [];
        foreach ($xp->query('//h1') as $node) {
            $h1[] = trim($node->textContent);
        }
        $jsonLd = $xp->query('//script[translate(@type,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="application/ld+json"]')->length;
        $ogTitle = trim($xp->evaluate('string(//meta[@property="og:title"]/@content)'));
        $robots = trim($xp->evaluate('string(//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="robots"]/@content)'));
        $scripts = [];
        foreach ($xp->query('//script[@src]') as $node) {
            $scripts[] = strtolower((string) $node->getAttribute('src'));
        }
        $source = strtolower($html);
        $tech = [];
        foreach (['WordPress' => ['wp-content', 'wp-includes'], 'Shopify' => ['cdn.shopify.com', 'shopify'], 'Next.js' => ['_next/static', '__next_data__'], 'React' => ['react-dom', 'react.production.min.js'], 'Laravel' => ['laravel_session', '/vendor/laravel'], 'Wix' => ['wixstatic.com'], 'Webflow' => ['webflow.js']] as $name => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($source, strtolower($needle))) {
                    $tech[] = $name;
                    break;
                }
            }
        }
        $analytics = [];
        foreach (['Google Analytics' => ['googletagmanager.com/gtag', 'google-analytics.com'], 'Meta Pixel' => ['connect.facebook.net', 'fbq('], 'Hotjar' => ['static.hotjar.com']] as $name => $needles) {
            foreach ($needles as $needle) {
                if (str_contains($source, $needle)) {
                    $analytics[] = $name;
                    break;
                }
            }
        }

        return [
            'url' => $url, 'http_status' => $status, 'title' => $title ?: null,
            'title_length' => mb_strlen($title), 'meta_description' => $description ?: null,
            'description_length' => mb_strlen($description), 'canonical' => $canonical ?: null,
            'h1_count' => count($h1), 'h1' => array_slice($h1, 0, 5),
            'word_count' => str_word_count(strip_tags($text)), 'schema_count' => $jsonLd,
            'og_title' => $ogTitle ?: null, 'robots' => $robots ?: null,
            'technology_signals' => array_values(array_unique($tech)),
            'analytics_signals' => array_values(array_unique($analytics)),
        ];
    }

    private function score(array $s): int
    {
        $score = 0;
        $score += ! empty($s['title']) && $s['title_length'] >= 20 && $s['title_length'] <= 65 ? 20 : (! empty($s['title']) ? 10 : 0);
        $score += ! empty($s['meta_description']) && $s['description_length'] >= 70 && $s['description_length'] <= 170 ? 20 : (! empty($s['meta_description']) ? 10 : 0);
        $score += $s['h1_count'] === 1 ? 15 : ($s['h1_count'] > 0 ? 7 : 0);
        $score += ! empty($s['canonical']) ? 10 : 0;
        $score += $s['schema_count'] > 0 ? 15 : 0;
        $score += ! empty($s['og_title']) ? 10 : 0;
        $score += $s['word_count'] >= 300 ? 10 : ($s['word_count'] >= 100 ? 5 : 0);

        return min(100, $score);
    }
}
