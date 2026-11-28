<?php

namespace App\Domain\Crawling\Services;

use App\Domain\Crawling\Jobs\CrawlLeadJob;
use App\Domain\Leads\Models\Lead;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chooses which leads to audit next: highest potential score first, within per-run and per-day caps.
 * Every crawl dispatch goes through queue(): a lead is never queued twice while its first job is pending, and explicit
 * user actions (single crawl, pasted URLs, Places + audit) are counted in today's usage but never blocked by the cap.
 * Only the automatic / "run now" batch is limited by per_run and per_day.
 */
class AutoCrawlPlanner
{
    private const MAX_ATTEMPTS = 3;

    private const REQUEUE_AFTER_HOURS = 24;

    private const COUNTER_KEY = 'crawl.counter';

    public function __construct(private CrawlSettings $settings) {}

    /** Pure: how many websites may be queued right now. */
    public static function allowance(int $perRun, int $perDay, int $usedToday, int $eligible): int
    {
        return max(0, min($perRun, $perDay - $usedToday, $eligible));
    }

    /**
     * Two sources, one per setting: 'unaudited' = sites never audited; 'stale' = sites already audited whose last audit is
     * older than recrawl_days (a refresh, so changes like a new CMS or lost SSL show up). Both are best-score first.
     */
    private function eligibleQuery(int $minScore)
    {
        $s = $this->settings->all();
        $q = Lead::query()
            ->whereNotNull('website_url')
            ->whereNotIn('status', ['won', 'lost'])
            ->where('lead_score', '>=', $minScore);
        if ($s['source'] === 'stale') {
            $q->where('last_crawled_at', '<=', now()->subDays(max(1, (int) $s['recrawl_days'])))->orderBy('last_crawled_at');

            return $q->orderByDesc('lead_score')->orderBy('id');
        }

        return $q->whereNull('last_crawled_at')->orderByDesc('lead_score')->orderBy('id');
    }

    /**
     * Best-first pickable leads (not queued recently, not out of attempts). Scans the ordered cursor and stops as soon as
     * enough are found, so a block of already-queued leads at the top never starves the ones below.
     *
     * @return Collection<int,Lead>
     */
    public function candidates(int $limit, int $scanCap = 2000)
    {
        $min = (int) $this->settings->all()['min_score'];
        $out = collect();
        $scanned = 0;
        foreach ($this->eligibleQuery($min)->cursor() as $lead) {
            if (++$scanned > $scanCap || $out->count() >= $limit) {
                break;
            }
            if ($this->isPickable($lead)) {
                $out->push($lead);
            }
        }

        return $out;
    }

    private function isPickable(Lead $lead): bool
    {
        $meta = $lead->source_metadata ?? [];
        if ((int) ($meta['crawl_attempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            return false;
        }
        $queued = $meta['crawl_queued_at'] ?? null;

        return ! $queued || now()->diffInHours($queued, true) >= self::REQUEUE_AFTER_HOURS;
    }

    public function usedToday(): int
    {
        $row = DB::table('prospectai_settings')->where('key', self::COUNTER_KEY)->first();
        $v = $row ? (json_decode((string) $row->value, true)['value'] ?? null) : null;

        return is_array($v) && ($v['date'] ?? null) === now()->toDateString() ? (int) $v['count'] : 0;
    }

    /** Atomically reserve up to $n of today's quota. Returns how many were granted. */
    private function reserveToday(int $n, int $perDay): int
    {
        return DB::transaction(function () use ($n, $perDay) {
            DB::table('prospectai_settings')->insertOrIgnore(['key' => self::COUNTER_KEY, 'value' => json_encode(['value' => ['date' => now()->toDateString(), 'count' => 0]]), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('prospectai_settings')->where('key', self::COUNTER_KEY)->lockForUpdate()->first();
            $v = json_decode((string) $row->value, true)['value'] ?? [];
            $count = ($v['date'] ?? null) === now()->toDateString() ? (int) $v['count'] : 0;
            $grant = max(0, min($n, $perDay - $count));
            DB::table('prospectai_settings')->where('key', self::COUNTER_KEY)->update(['value' => json_encode(['value' => ['date' => now()->toDateString(), 'count' => $count + $grant]]), 'updated_at' => now()]);

            return $grant;
        });
    }

    /** Count explicit user crawls toward today's usage without ever refusing them. */
    private function bump(int $n): void
    {
        DB::transaction(function () use ($n) {
            DB::table('prospectai_settings')->insertOrIgnore(['key' => self::COUNTER_KEY, 'value' => json_encode(['value' => ['date' => now()->toDateString(), 'count' => 0]]), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('prospectai_settings')->where('key', self::COUNTER_KEY)->lockForUpdate()->first();
            $v = json_decode((string) $row->value, true)['value'] ?? [];
            $count = ($v['date'] ?? null) === now()->toDateString() ? (int) $v['count'] : 0;
            DB::table('prospectai_settings')->where('key', self::COUNTER_KEY)->update(['value' => json_encode(['value' => ['date' => now()->toDateString(), 'count' => $count + $n]]), 'updated_at' => now()]);
        });
    }

    /** Queue one crawl (used by every dispatch site). Marks the lead so it is not queued again while pending. */
    public function queue(Lead $lead, int $delaySeconds = 0, bool $countToday = true): void
    {
        if ($countToday) {
            $this->bump(1);
        }
        $meta = $lead->source_metadata ?? [];
        $meta['crawl_queued_at'] = now()->toIso8601String();
        $meta['crawl_attempts'] = (int) ($meta['crawl_attempts'] ?? 0) + 1;
        $lead->update(['source_metadata' => $meta]);
        CrawlLeadJob::dispatch($lead->id)->delay(now()->addSeconds($delaySeconds));
    }

    /** Run the planner once: pick the top candidates within the caps and queue them (20 s apart). @return int number queued */
    public function run(): int
    {
        $s = $this->settings->all();
        $wanted = self::allowance((int) $s['per_run'], (int) $s['per_day'], $this->usedToday(), PHP_INT_MAX);
        if ($wanted < 1) {
            return 0;
        }

        $picked = $this->candidates($wanted);
        $granted = $picked->isEmpty() ? 0 : $this->reserveToday($picked->count(), (int) $s['per_day']);
        foreach ($picked->take($granted)->values() as $i => $lead) {
            $this->queue($lead, $i * 20, false);   // already counted by reserveToday()
        }

        return $granted;
    }

    /** @return array<string,mixed> for the UI */
    public function status(): array
    {
        $s = $this->settings->all();
        $used = $this->usedToday();
        $top = $this->candidates(5);
        $eligible = $this->candidates(1000)->count();

        return [
            'settings' => $s,
            'used_today' => $used,
            'remaining_today' => max(0, (int) $s['per_day'] - $used),
            'eligible' => $eligible,
            'next_batch' => self::allowance((int) $s['per_run'], (int) $s['per_day'], $used, $eligible),
            'top' => $top->map(fn (Lead $l) => ['id' => $l->id, 'business_name' => $l->business_name, 'city' => $l->city, 'website_url' => $l->website_url, 'lead_score' => $l->lead_score, 'score_band' => $l->score_band])->all(),
        ];
    }
}
