<?php

namespace App\Domain\Intelligence\Services;

use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Intelligence\Models\CompetitorSite;
use App\Domain\Leads\Models\Lead;

class CompetitorBenchmarkService
{
    public function build(Lead $lead): array
    {
        $competitors = CompetitorSite::where('lead_id', $lead->id)->where('status', 'active')
            ->with(['snapshots' => fn ($q) => $q->where('status', 'completed')->latest()->limit(1)])
            ->get();
        $latestRun = CrawlRun::where('lead_id', $lead->id)->where('status', 'completed')->latest()->first();
        $target = null;
        if ($latestRun) {
            $page = $latestRun->pages()->orderBy('id')->first();
            if ($page) {
                $target = [
                    'title' => $page->title, 'meta_description' => $page->meta_description,
                    'canonical' => $page->canonical_url, 'h1_count' => count(array_filter($page->headings ?? [], fn ($h) => in_array(($h['tag'] ?? null), ['h1', 'H1'], true) || ($h['level'] ?? null) === 1)),
                    'word_count' => $page->word_count ?? null, 'structured_data_count' => count($page->structured_data ?? []),
                    'technology_signals' => $page->technology_signals ?? [],
                ];
            }
        }
        $rows = $competitors->map(function (CompetitorSite $site) use ($target) {
            $snapshot = $site->snapshots->first();
            $signals = $snapshot?->signals ?? [];

            return [
                'id' => $site->id, 'name' => $site->name, 'website_url' => $site->website_url,
                'snapshot_status' => $snapshot?->status ?? 'not_scanned', 'seo_score' => $snapshot?->seo_score,
                'signals' => $signals,
                'gaps_vs_competitor' => $this->gaps($target, $signals),
            ];
        })->values()->all();
        $scores = collect($rows)->pluck('seo_score')->filter(fn ($v) => is_numeric($v));

        return [
            'target' => $target,
            'competitors' => $rows,
            'competitor_count' => count($rows),
            'scanned_count' => collect($rows)->where('snapshot_status', 'completed')->count(),
            'average_competitor_seo_heuristic' => $scores->isNotEmpty() ? round($scores->avg(), 1) : null,
            'target_gaps' => $this->aggregateGaps($rows),
            'limitations' => [
                'Single homepage snapshots only; no backlink, traffic, keyword-rank, or conversion data.',
                'Scores are heuristic indicators and are not Lighthouse or Google ranking scores.',
                'Competitor signals must be manually checked before client-facing claims.',
            ],
        ];
    }

    private function gaps(?array $target, array $competitor): array
    {
        if (! $target) {
            return ['Target website has no completed crawl page to compare yet.'];
        }
        $gaps = [];
        foreach (['title', 'meta_description', 'canonical'] as $key) {
            if (empty($target[$key]) && ! empty($competitor[$key])) {
                $gaps[] = "Target website is missing {$key}; competitor has it.";
            }
        }
        if (($target['h1_count'] ?? 0) !== 1 && ($competitor['h1_count'] ?? 0) === 1) {
            $gaps[] = 'Competitor has exactly one H1; target does not.';
        }
        if (($target['structured_data_count'] ?? 0) === 0 && ($competitor['schema_count'] ?? 0) > 0) {
            $gaps[] = 'Competitor exposes JSON-LD structured data; target crawl did not detect it.';
        }
        if (($target['word_count'] ?? 0) < 300 && ($competitor['word_count'] ?? 0) >= 300) {
            $gaps[] = 'Competitor homepage has more substantive visible text.';
        }

        return $gaps;
    }

    private function aggregateGaps(array $rows): array
    {
        return collect($rows)->flatMap(fn ($r) => $r['gaps_vs_competitor'] ?? [])->unique()->values()->all();
    }
}
