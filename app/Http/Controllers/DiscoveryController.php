<?php

namespace App\Http\Controllers;

use App\Domain\AI\Services\AiGate;
use App\Domain\AI\Services\AiSettings;
use App\Domain\AI\Services\BusinessAnalysisManager;
use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\Crawling\Services\CrawlSettings;
use App\Domain\Discovery\Jobs\DiscoverWithClaudeJob;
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

    private const MAX_AI_PER_SEARCH = 25;

    public function index(Request $request, PlacesSettings $settings, PlacesUsageGuard $guard, AutoCrawlPlanner $planner, BusinessAnalysisManager $ai, AiGate $gate, AiSettings $aiSettings)
    {
        $usage = $gate->status();
        $limits = $aiSettings->all();

        return Inertia::render('Discovery/Index', [
            'ai' => $ai->describe() + [
                'enabled' => $usage['enabled'], 'remaining' => $usage['remaining'],
                'windows' => $usage['windows'], 'blocked_reason' => $usage['blocked_reason'],
                // Rough per-lead cost for the hint: compact context + prompt overhead in, capped output out.
                'est_tokens_per_lead' => (int) round($limits['max_input_chars'] / 3.5) + 700 + (int) $limits['max_output_tokens'],
                'max_per_search' => self::MAX_AI_PER_SEARCH,
            ],
            'configured' => (bool) config('prospectai.google_places.key'),
            'usage' => $guard->status(),
            'settings' => $settings->all(),
            'retentionDays' => (int) config('prospectai.google_places.retention_days', 30),
            'auto' => $planner->status(),
            // Last "Cari otomatis" run of this user (running / done / empty / failed); the page polls it while running.
            'claudeRun' => DiscoverWithClaudeJob::status((int) $request->user()->id),
            'claudeSearch' => [
                'max_results' => (int) config('prospectai.claude_search.max_results', 20),
                'est_tokens' => 12000,   // measured: ~11k in + ~1k out for one search of 8 businesses
            ],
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
            'source' => 'required|in:'.implode(',', CrawlSettings::SOURCES),
            'recrawl_days' => 'required|integer|min:7|max:365',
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
     * Every mode ends the same way: lead saved and scored → crawl & audit → optional AI analysis.
     * mode: auto = Claude searches the web for the category + city (queued job) · crawl = pasted website URLs · places = Google Places.
     */
    public function search(Request $request, GooglePlacesDiscovery $provider, ProspectFitScorer $scorer, PlacesSettings $settings, AutoCrawlPlanner $planner)
    {
        $data = $request->validate([
            'mode' => 'required|in:auto,crawl,places',
            'query' => 'required_unless:mode,crawl|nullable|string|max:250',
            'limit' => 'nullable|integer|min:1|max:60',
            'urls' => 'required_if:mode,crawl|nullable|string|max:20000',
            'country_code' => ['nullable', 'string', 'size:2', 'in:'.implode(',', array_keys(PlaceArea::COUNTRIES))],
            'city' => 'nullable|string|max:80',
            'engine' => 'nullable|in:'.implode(',', config('prospectai.crawler.engines')),
            // Crawling is only for sites the user may assess; make that an explicit, recorded confirmation.
            'confirm_authorized' => 'accepted',
            // Optional AI analysis after the audit, only for leads whose post-audit score reaches ai_min_score.
            'ai_analyze' => 'nullable|boolean',
            'ai_min_score' => 'nullable|integer|min:0|max:100',
            'ai_max' => 'nullable|integer|min:1|max:'.self::MAX_AI_PER_SEARCH,
        ], ['confirm_authorized.accepted' => 'Centang pernyataan bahwa Anda berhak memeriksa website yang ditemukan.']);
        $engine = $data['engine'] ?? config('prospectai.crawler.engine', 'builtin');

        if ($data['mode'] === 'auto') {
            $userId = (int) $request->user()->id;
            if (($run = DiscoverWithClaudeJob::status($userId)) && $run['status'] === 'running'
                && now()->diffInSeconds($run['started_at'] ?? now(), true) < 600) {
                return back()->with('error', 'Pencarian sebelumnya masih berjalan. Tunggu sampai selesai.');
            }
            DiscoverWithClaudeJob::start($userId, [
                'category' => trim($data['query']), 'city' => trim((string) ($data['city'] ?? '')) ?: null,
                'country_code' => $data['country_code'] ?? null,
                'limit' => min((int) ($data['limit'] ?? 10), (int) config('prospectai.claude_search.max_results', 20)),
                'engine' => $engine, 'ai_analyze' => (bool) ($data['ai_analyze'] ?? false),
                'ai_min_score' => (int) ($data['ai_min_score'] ?? 50), 'ai_max' => (int) ($data['ai_max'] ?? 10),
            ]);

            return back()->with('success', 'Claude mulai mencari. Hasilnya muncul di halaman ini dalam ±1 menit, lalu website diaudit otomatis.');
        }

        $created = 0;
        $skipped = 0;
        $queued = 0;
        $outside = 0;
        $notes = [];
        $autoCrawl = true;   // every source ends in crawl & audit
        $aiFlagged = 0;
        $aiWanted = $autoCrawl && ($data['ai_analyze'] ?? false);
        $aiMax = (int) ($data['ai_max'] ?? 10);
        $aiMin = (int) ($data['ai_min_score'] ?? 50);
        $schedule = function (Lead $lead) use (&$queued, &$aiFlagged, $autoCrawl, $aiWanted, $aiMax, $aiMin, $planner) {
            if ($autoCrawl && $lead->website_url) {
                if ($aiWanted && $aiFlagged < $aiMax) {
                    // Saved by $planner->queue() below together with the queue bookkeeping.
                    $lead->source_metadata = array_merge($lead->source_metadata ?? [], ['ai_analysis' => ['enabled' => true, 'min_score' => $aiMin]]);
                    $aiFlagged++;
                }
                // Stagger crawls (1 per 20 s) so a batch does not hit the queue or third-party sites at once.
                $planner->queue($lead, $queued * 20);
                $queued++;
            }
        };

        if ($data['mode'] === 'places') {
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
                        'crawl_engine' => $engine,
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
                    'source_metadata' => ['fetched_at' => now()->toIso8601String(), 'crawl_engine' => $engine, 'crawl_authorized_by' => $request->user()->id],
                ]);
                $created++;
                $scorer->score($lead);
                $schedule($lead);
            }
            if ($invalid) {
                $notes[] = count($invalid).' baris dilewati karena bukan URL yang valid.';
            }
        }

        $msg = "{$created} lead baru disimpan".($skipped ? ", {$skipped} duplikat dilewati" : '').($queued ? ", {$queued} website dijadwalkan untuk audit" : '')
            .($aiFlagged ? ", {$aiFlagged} dianalisis AI setelah audit bila skornya ≥ {$aiMin}" : '').'.';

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
