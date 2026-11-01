<?php

namespace App\Http\Controllers;

use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\Crawling\Services\CrawlSettings;
use App\Domain\Discovery\Services\GooglePlacesDiscovery;
use App\Domain\Discovery\Services\PlaceArea;
use App\Domain\Discovery\Services\PlacesSettings;
use App\Domain\Discovery\Services\PlacesUsageGuard;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Services\ProspectFitScorer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;
use Throwable;

class DiscoveryController extends Controller
{
    private const MAX_URLS = 50;

    public function index(PlacesSettings $settings, PlacesUsageGuard $guard, AutoCrawlPlanner $planner)
    {
        return Inertia::render('Discovery/Index', [
            'configured' => (bool) config('prospectai.google_places.key'),
            'usage' => $guard->status(),
            'settings' => $settings->all(),
            'retentionDays' => (int) config('prospectai.google_places.retention_days', 30),
            'auto' => $planner->status(),
            'countries' => PlaceArea::COUNTRIES,
            'defaultCountry' => array_search(config('prospectai.default_country'), PlaceArea::COUNTRIES, true) ?: 'ID',
        ]);
    }

    public function updateSettings(Request $request, PlacesSettings $settings)
    {
        $data = $request->validate([
            'allow_over_free' => 'required|boolean',
            'max_extra_spend_usd' => 'required|numeric|min:0|max:10000',
            'max_pages' => 'required|integer|min:1|max:3',
            'storage' => 'required|in:safe,full',
            'free_quota' => 'required|integer|min:0|max:1000000',
            'price_per_1000' => 'required|numeric|min:0|max:1000',
        ]);
        $settings->save($data);

        return back()->with('success', 'Pengaturan Google Places disimpan.');
    }

    public function updateAutoCrawl(Request $request, CrawlSettings $settings)
    {
        $data = $request->validate([
            'auto_enabled' => 'required|boolean',
            'per_run' => 'required|integer|min:1|max:50',
            'per_day' => 'required|integer|min:1|max:500',
            'min_score' => 'required|integer|min:0|max:100',
        ]);
        $settings->save($data);

        return back()->with('success', 'Pengaturan audit otomatis disimpan.');
    }

    public function runAutoCrawl(AutoCrawlPlanner $planner)
    {
        $n = $planner->run();

        return back()->with($n ? 'success' : 'error', $n ? "{$n} website teratas dijadwalkan untuk audit." : 'Tidak ada yang dijadwalkan: batas harian tercapai atau tidak ada website yang memenuhi syarat.');
    }

    /**
     * mode: places = Google Places only · crawl = pasted website URLs only (no Google) · both = Places + auto-audit of found websites.
     */
    public function search(Request $request, GooglePlacesDiscovery $provider, ProspectFitScorer $scorer, PlacesSettings $settings, AutoCrawlPlanner $planner)
    {
        $data = $request->validate([
            'mode' => 'required|in:places,crawl,both',
            'query' => 'required_unless:mode,crawl|nullable|string|max:250',
            'limit' => 'nullable|integer|min:1|max:60',
            'urls' => 'required_if:mode,crawl|nullable|string|max:20000',
            'country_code' => ['nullable', 'string', 'size:2', 'in:'.implode(',', array_keys(PlaceArea::COUNTRIES))],
            'city' => 'nullable|string|max:80',
        ]);

        $created = 0;
        $skipped = 0;
        $queued = 0;
        $outside = 0;
        $notes = [];
        $autoCrawl = $data['mode'] !== 'places';
        $schedule = function (Lead $lead) use (&$queued, $autoCrawl, $planner) {
            if ($autoCrawl && $lead->website_url) {
                // Stagger crawls (1 per 20 s) so a batch does not hit the queue or third-party sites at once.
                $planner->queue($lead, $queued * 20);
                $queued++;
            }
        };

        if (in_array($data['mode'], ['places', 'both'], true)) {
            try {
                $cc = $data['country_code'] ?? null;
                $city = trim((string) ($data['city'] ?? ''));
                $results = $provider->search(PlaceArea::composeQuery($data['query'], $city), (int) ($data['limit'] ?? 20), $cc);
            } catch (RuntimeException $e) {
                return back()->withErrors(['query' => $e->getMessage()]);
            } catch (Throwable $e) {
                report($e);

                return back()->withErrors(['query' => 'Pencarian gagal. Coba lagi beberapa saat.']);
            }

            $run = $provider->lastRun();
            if ($run['limited']) {
                $notes[] = $run['requests'] === 0
                    ? 'Batas pemakaian Google Places bulan ini tercapai; tidak ada permintaan dikirim ke Google.'
                    : 'Pencarian dihentikan karena batas pemakaian Google Places tercapai.';
            }
            if ($outside) {
                $notes[] = "{$outside} hasil di luar area dibuang (tetap dihitung sebagai pemakaian kuota Google).";
            }
            $safe = $settings->all()['storage'] === 'safe';
            $expires = now()->addDays((int) config('prospectai.google_places.retention_days', 30))->toIso8601String();

            foreach ($results as $item) {
                if (! PlaceArea::matches($item['address_components'], $item['address'], $cc, $city)) {
                    $outside++;

                    continue;
                }
                $area = PlaceArea::details($item['address_components']);
                $domain = $this->domainOf($item['website_url']);
                if ($this->exists($item['external_id'], $domain)) {
                    $skipped++;

                    continue;
                }

                $lead = Lead::create([
                    'business_name' => $item['business_name'],
                    'slug' => Str::slug($item['business_name']).'-'.Str::lower(Str::random(5)),
                    'category' => $item['category'], 'website_url' => $item['website_url'], 'domain' => $domain,
                    'phone' => $item['phone'], 'address' => $item['address'], 'business_rating' => $item['rating'],
                    'source' => 'google_places', 'source_external_id' => $item['external_id'],
                    'country' => $area['country'] ?? ($cc ? PlaceArea::COUNTRIES[$cc] : config('prospectai.default_country')),
                    'city' => $area['city'] ?? ($city !== '' ? $city : null), 'status' => 'new',
                    'source_metadata' => array_filter([
                        'user_rating_count' => $item['rating_count'], 'maps_url' => $item['maps_url'],
                        'discovery_query' => $data['query'], 'fetched_at' => now()->toIso8601String(),
                        'google_expires_at' => $safe ? $expires : null,
                    ], fn ($v) => $v !== null),
                ]);
                $created++;
                $scorer->score($lead);
                $schedule($lead);
            }
        }

        if ($data['mode'] === 'crawl') {
            [$entries, $invalid] = $this->parseUrls($data['urls'] ?? '');
            foreach ($entries as $e) {
                if ($this->exists(null, $e['domain'])) {
                    $skipped++;

                    continue;
                }
                $lead = Lead::create([
                    'business_name' => $e['name'] ?: $e['domain'],
                    'slug' => Str::slug($e['name'] ?: $e['domain']).'-'.Str::lower(Str::random(5)),
                    'website_url' => $e['url'], 'domain' => $e['domain'], 'source' => 'web_crawl', 'status' => 'new',
                    'country' => config('prospectai.default_country'),
                    'source_metadata' => ['fetched_at' => now()->toIso8601String()],
                ]);
                $created++;
                $scorer->score($lead);
                $schedule($lead);
            }
            if ($invalid) {
                $notes[] = count($invalid).' baris dilewati karena bukan URL yang valid.';
            }
        }

        $msg = "{$created} lead baru disimpan".($skipped ? ", {$skipped} duplikat dilewati" : '').($queued ? ", {$queued} website dijadwalkan untuk audit" : '').'.';

        return back()->with($created === 0 && $notes ? 'error' : 'success', trim($msg.' '.implode(' ', $notes)));
    }

    private function exists(?string $placeId, ?string $domain): bool
    {
        return ($placeId && Lead::where('source', 'google_places')->where('source_external_id', $placeId)->exists())
            || ($domain && Lead::where('domain', $domain)->exists());
    }

    private function domainOf(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host !== '' ? preg_replace('/^www\./', '', $host) : null;
    }

    /** One entry per line: "https://site.com", "site.com", "Nama, https://site.com" or "Nama | site.com". @return array{0:array,1:array} */
    private function parseUrls(string $raw): array
    {
        $entries = [];
        $invalid = [];
        $seen = [];
        foreach (preg_split('/\R/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (count($entries) >= self::MAX_URLS) {
                break;
            }
            if (preg_match('~\b(?!https?://)[a-z][a-z0-9+.-]*://~i', $line)) {
                $invalid[] = $line;

                continue;
            }   // ftp://, file://, …
            if (! preg_match('~(https?://[^\s,|;]+|(?:[a-z0-9-]+\.)+[a-z]{2,}(?:/[^\s,|;]*)?)~i', $line, $m)) {
                $invalid[] = $line;

                continue;
            }
            $url = preg_match('~^https?://~i', $m[1]) ? $m[1] : 'https://'.$m[1];
            $domain = $this->domainOf($url);
            if (! $domain || ! str_contains($domain, '.') || ! filter_var($url, FILTER_VALIDATE_URL) || isset($seen[$domain])) {
                if (! isset($seen[$domain ?? ''])) {
                    $invalid[] = $line;
                }

                continue;
            }
            $seen[$domain] = true;
            $name = trim(str_replace($m[1], '', $line), " \t,|;-:");
            $entries[] = ['url' => $url, 'domain' => $domain, 'name' => Str::limit($name, 120, '')];
        }

        return [$entries, $invalid];
    }
}
