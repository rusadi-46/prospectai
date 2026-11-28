<?php

namespace App\Domain\Discovery\Services;

use App\Domain\AI\Services\ClaudeClient;
use App\Domain\Leads\Models\Lead;

/**
 * Finds business websites for "category + location" by letting Claude run web searches (CLI login or API).
 * Replaces the Brave / Google Custom Search integration: no search-engine key, one AI call per search.
 * Every returned URL is normalised to its homepage and checked against a list of non-business domains, so a
 * directory, marketplace or social profile never becomes a lead. The crawl that follows is the real check
 * that the site exists.
 */
class ClaudeBusinessFinder
{
    private const SKIP_DOMAINS = [
        'facebook.com', 'instagram.com', 'tiktok.com', 'twitter.com', 'x.com', 'youtube.com', 'linkedin.com', 'pinterest.com', 'threads.net',
        'wikipedia.org', 'google.com', 'goo.gl', 'g.page', 'bing.com', 'maps.apple.com', 'tripadvisor.com', 'yelp.com', 'foursquare.com',
        'tokopedia.com', 'shopee.co.id', 'bukalapak.com', 'lazada.co.id', 'blibli.com', 'olx.co.id', 'gofood.co.id', 'grab.com',
        'kaskus.co.id', 'quora.com', 'reddit.com', 'medium.com', 'detik.com', 'kompas.com', 'tribunnews.com',
        'yellowpages.co.id', 'indonetwork.co.id', 'jobstreet.co.id', 'glints.com',
        'alodokter.com', 'halodoc.com', 'idalamat.com', 'cari.co.id', 'wa.me', 'linktr.ee', 'bit.ly', 'wordpress.com', 'blogspot.com',
    ];

    public function __construct(private ClaudeClient $claude) {}

    /** @return list<array{url:string,domain:string,name:string,city:?string}> */
    public function find(string $category, ?string $city, ?string $country, int $limit): array
    {
        $cfg = config('prospectai.claude_search');
        $limit = max(1, min($limit, (int) ($cfg['max_results'] ?? 20)));
        $where = trim(implode(', ', array_filter([$city, $country])));

        // Known domains for this area: Claude skips them, so a repeated search brings new businesses instead of duplicates.
        $known = Lead::query()->whereNotNull('domain')
            ->when($city, fn ($q) => $q->where('city', $city))
            ->latest('id')->limit(40)->pluck('domain')->all();

        $out = $this->claude->json(
            implode("\n", [
                'You find real local businesses for a sales prospecting tool, using web search.',
                'Only include a business when you found its OWN website (its own domain). Never list directories, marketplaces, review sites, news, social media or map links.',
                'Never invent or guess a website. If unsure, leave the business out. Fewer correct results are better than many wrong ones.',
                'Skip every domain listed in "exclude".',
                'Search as many times as needed (different phrasings, neighbourhoods) to reach the requested count.',
                'Return one JSON object only: {"businesses":[{"name":"...","website":"https://...","city":"..."}]}. No commentary.',
            ]),
            json_encode(['category' => $category, 'location' => $where ?: null, 'count' => $limit, 'exclude' => $known], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            (int) ($cfg['max_output_tokens'] ?? 2000),
            webSearch: true,
            maxTurns: (int) ($cfg['max_turns'] ?? 6),
            timeout: (int) ($cfg['timeout'] ?? 240),
        );

        $seen = [];
        $found = [];
        foreach (is_array($out['businesses'] ?? null) ? $out['businesses'] : [] as $b) {
            $entry = is_array($b) ? self::normalize((string) ($b['website'] ?? ''), (string) ($b['name'] ?? '')) : null;
            if (! $entry || isset($seen[$entry['domain']])) {
                continue;
            }
            $seen[$entry['domain']] = true;
            $found[] = $entry + ['city' => is_string($b['city'] ?? null) && $b['city'] !== '' ? mb_substr($b['city'], 0, 80) : $city];
            if (count($found) >= $limit) {
                break;
            }
        }

        return $found;
    }

    /** Pure: homepage entry for a business site, or null for anything that is not one. @return array{url:string,domain:string,name:string}|null */
    public static function normalize(string $url, string $name): ?array
    {
        $url = trim($url);
        if ($url !== '' && ! preg_match('~^https?://~i', $url)) {
            $url = 'https://'.$url;
        }
        $p = parse_url($url);
        if (! $p || ! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) {
            return null;
        }
        $host = strtolower($p['host']);
        $domain = preg_replace('/^www\./', '', $host);
        if (! str_contains($domain, '.') || filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }
        foreach (self::SKIP_DOMAINS as $skip) {
            if ($domain === $skip || str_ends_with($domain, '.'.$skip)) {
                return null;
            }
        }
        $name = trim((string) preg_split('/\s[|\-–—]\s/u', $name)[0]);

        return ['url' => strtolower($p['scheme']).'://'.$host, 'domain' => $domain, 'name' => mb_substr($name !== '' ? $name : $domain, 0, 120)];
    }
}
