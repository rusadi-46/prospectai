<?php

namespace App\Domain\Intelligence\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google PageSpeed Insights API v5: Lighthouse run on Google's servers. No headless browser on this machine, and the
 * response includes a screenshot of the page as Google saw it. Needs a free API key (the anonymous quota is shared
 * and usually exhausted). One call takes 10–30 s, so it only runs from a queued job.
 */
class PageSpeedService
{
    private const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    public static function enabled(): bool
    {
        return (bool) config('prospectai-intelligence.pagespeed.enabled') && filled(config('prospectai-intelligence.pagespeed.key'));
    }

    /** @return array{scores:array<string,?int>,metrics:array<string,mixed>,screenshot:?string} screenshot = raw image bytes */
    public function run(string $url, string $strategy = 'mobile'): array
    {
        $query = http_build_query([
            'url' => $url, 'strategy' => $strategy, 'key' => config('prospectai-intelligence.pagespeed.key'), 'locale' => 'id',
        ]).'&category=performance&category=seo&category=accessibility&category=best-practices';

        $res = Http::timeout(90)->acceptJson()->get(self::ENDPOINT.'?'.$query);
        if (! $res->successful()) {
            throw new RuntimeException('PageSpeed API HTTP '.$res->status().': '.mb_substr((string) data_get($res->json(), 'error.message', ''), 0, 200));
        }

        return self::parse($res->json() ?? []);
    }

    /** Pure: scores 0–100, a few metrics a client understands, and the decoded final screenshot. */
    public static function parse(array $json): array
    {
        $lr = $json['lighthouseResult'] ?? [];
        $scores = [];
        foreach (['performance', 'seo', 'accessibility', 'best-practices'] as $key) {
            $score = $lr['categories'][$key]['score'] ?? null;
            $scores[$key] = is_numeric($score) ? (int) round($score * 100) : null;
        }
        $audit = fn (string $id) => $lr['audits'][$id] ?? [];
        $metrics = [
            'lcp_ms' => $audit('largest-contentful-paint')['numericValue'] ?? null,
            'lcp' => $audit('largest-contentful-paint')['displayValue'] ?? null,
            'cls' => $audit('cumulative-layout-shift')['displayValue'] ?? null,
            'tbt' => $audit('total-blocking-time')['displayValue'] ?? null,
            'fcp' => $audit('first-contentful-paint')['displayValue'] ?? null,
            'source' => 'pagespeed_insights',
        ];

        $shot = null;
        $data = (string) ($audit('final-screenshot')['details']['data'] ?? '');
        if (preg_match('#^data:image/(?:jpeg|png|webp);base64,(.+)$#', $data, $m)) {
            $decoded = base64_decode($m[1], true);
            $shot = $decoded !== false && strlen($decoded) < 2_000_000 ? $decoded : null;
        }

        return ['scores' => $scores, 'metrics' => array_filter($metrics, fn ($v) => $v !== null), 'screenshot' => $shot];
    }
}
