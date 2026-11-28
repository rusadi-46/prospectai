<?php

namespace App\Domain\Discovery\Jobs;

use App\Domain\AI\Services\AiBudgetExceededException;
use App\Domain\AI\Services\AiDisabledException;
use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\Discovery\Services\ClaudeBusinessFinder;
use App\Domain\Discovery\Services\PlaceArea;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Services\ProspectFitScorer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Cari otomatis": Claude searches the web for the category + city, every website found becomes a lead, and each lead
 * goes straight into the crawl → audit (→ optional AI analysis) chain. Progress is kept per user in the cache so the
 * Discover page can show it while the search runs.
 */
class DiscoverWithClaudeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;   // a retry would pay for the whole search again

    /** @param array{category:string,city:?string,country_code:?string,limit:int,engine:string,ai_analyze:bool,ai_min_score:int,ai_max:int} $opts */
    public function __construct(public int $userId, public array $opts)
    {
        $this->onQueue(config('prospectai.queues.intelligence', 'default'));
    }

    public static function statusKey(int $userId): string
    {
        return 'discovery:claude:'.$userId;
    }

    /** @return array<string,mixed>|null */
    public static function status(int $userId): ?array
    {
        return Cache::get(self::statusKey($userId));
    }

    public static function start(int $userId, array $opts): void
    {
        Cache::put(self::statusKey($userId), [
            'status' => 'running', 'query' => self::label($opts), 'started_at' => now()->toIso8601String(),
        ], now()->addDay());
        self::dispatch($userId, $opts);
    }

    public function handle(ClaudeBusinessFinder $finder, ProspectFitScorer $scorer, AutoCrawlPlanner $planner): void
    {
        $o = $this->opts;
        $country = PlaceArea::COUNTRIES[$o['country_code'] ?? ''] ?? null;

        try {
            $found = $finder->find($o['category'], $o['city'] ?: null, $country, (int) $o['limit']);
        } catch (AiDisabledException|AiBudgetExceededException $e) {
            $this->finish('failed', $e->getMessage().' Pencarian otomatis butuh AI aktif; pakai “Tempel URL” untuk tanpa AI.');

            return;
        } catch (\Throwable $e) {
            report($e);
            $this->finish('failed', 'Claude gagal mencari: '.Str::limit($e->getMessage(), 160));

            return;
        }

        $created = $skipped = $queued = $aiFlagged = 0;
        $ids = [];
        foreach ($found as $e) {
            if (Lead::where('domain', $e['domain'])->exists()) {
                $skipped++;

                continue;
            }
            $meta = array_filter([
                'fetched_at' => now()->toIso8601String(), 'discovery_query' => self::label($o), 'discovered_by' => 'claude',
                'crawl_engine' => $o['engine'], 'crawl_authorized_by' => $this->userId,
            ], fn ($v) => $v !== null);
            if ($o['ai_analyze'] && $aiFlagged < $o['ai_max']) {
                $meta['ai_analysis'] = ['enabled' => true, 'min_score' => $o['ai_min_score']];
                $aiFlagged++;
            }
            $lead = Lead::create([
                'business_name' => $e['name'], 'slug' => Str::slug($e['name']).'-'.Str::lower(Str::random(5)),
                'category' => $o['category'], 'website_url' => $e['url'], 'domain' => $e['domain'],
                'source' => 'claude_search', 'status' => 'new',
                'country' => $country ?? config('prospectai.default_country'), 'city' => $e['city'],
                'source_metadata' => $meta,
            ]);
            $scorer->score($lead);
            $planner->queue($lead, $queued * 20);   // 1 site per 20 s, same pacing as manual crawl
            $queued++;
            $created++;
            $ids[] = $lead->id;
        }

        $msg = $found === []
            ? 'Claude tidak menemukan website bisnis baru untuk pencarian ini. Coba kategori atau kota lain.'
            : "{$created} lead baru dari ".count($found).' website'.($skipped ? ", {$skipped} sudah ada" : '').". {$queued} dijadwalkan untuk audit"
                .($aiFlagged ? ", {$aiFlagged} dianalisis AI bila skornya ≥ {$o['ai_min_score']}" : '').'.';
        $this->finish($created > 0 ? 'done' : 'empty', $msg, ['found' => count($found), 'created' => $created, 'skipped' => $skipped, 'lead_ids' => $ids]);
    }

    public function failed(\Throwable $e): void
    {
        $this->finish('failed', 'Pencarian berhenti: '.Str::limit($e->getMessage(), 160));
    }

    private function finish(string $status, string $message, array $extra = []): void
    {
        Cache::put(self::statusKey($this->userId), [
            'status' => $status, 'query' => self::label($this->opts), 'message' => $message, 'finished_at' => now()->toIso8601String(),
        ] + $extra, now()->addDay());
    }

    private static function label(array $o): string
    {
        return trim($o['category'].($o['city'] ? ' di '.$o['city'] : ''));
    }
}
