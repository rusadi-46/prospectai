<?php

namespace App\Domain\Proposals\Services;

use App\Domain\Leads\Models\Lead;
use App\Domain\Sales\Services\ProposalPricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builds a complete, professional proposal from stored evidence only (audit findings, scores, detected technology,
 * Lighthouse, opportunity recommendations, service catalogue) — no AI call, no invented facts. Bilingual (id/en).
 * Everything it returns is plain text/numbers that the user can edit afterwards.
 */
class ProposalTemplateBuilder
{
    /** Services billed per month: shown as a recurring row after launch, not as a project phase. */
    private const MONTHLY = ['maintenance'];

    private const SEVERITY_ORDER = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];

    public function __construct(private ProposalPricingService $pricing) {}

    /** @return array{title:string,content:array,scope_of_work:string,timeline:string,notes:string,items:array,totals:array} */
    public function build(Lead $lead, string $locale = 'id'): array
    {
        $l = ProposalCopy::locale($locale);
        $audit = DB::table('website_audits')->where('lead_id', $lead->id)->latest('id')->first();
        $findings = $audit ? DB::table('audit_findings')->where('website_audit_id', $audit->id)->get(['title', 'severity', 'evidence']) : collect();
        $tech = Schema::hasTable('lead_technology_profiles') ? DB::table('lead_technology_profiles')->where('lead_id', $lead->id)->first() : null;
        $speed = Schema::hasTable('lighthouse_reports')
            ? DB::table('lighthouse_reports')->where('lead_id', $lead->id)->where('status', 'completed')->where('strategy', 'mobile')->latest('id')->first()
            : null;
        $recs = DB::table('opportunity_recommendations')->where('lead_id', $lead->id)->where('status', 'suggested')->orderByDesc('opportunity_score')->pluck('service_key')->unique()->values()->all();

        $serviceKeys = array_values(array_filter($recs, fn ($k) => ProposalCopy::service($l, $k)));
        if (! $lead->website_url) {
            $serviceKeys = array_values(array_unique(array_merge(['web_development', 'local_seo'], $serviceKeys)));
        }

        $services = array_map(fn ($k) => ['key' => $k] + ProposalCopy::service($l, $k), $serviceKeys);
        $items = $this->items($lead, $services, $l);
        $totals = $this->pricing->calculate($items, 0, 0);

        $summary = $this->summary($lead, $audit, $l);
        $name = ['name' => $lead->business_name];

        return [
            'title' => ProposalCopy::t($l, $lead->website_url ? 'letter_title' : 'letter_title_nosite'),   // the client name is on the cover
            'content' => [
                'locale' => $l,
                'generated_by' => 'template',
                // Offer letter: same sections as the AI version, written from the audit evidence without AI.
                'opening' => ProposalCopy::t($l, $lead->website_url ? 'opening' : 'opening_nosite', $name),
                'background' => $summary,
                'problems' => $this->problems($lead, $findings, $tech, $speed, $l),
                'solutions' => array_map(fn ($s) => [
                    'service_key' => $s['key'],
                    'title' => $s['name'],
                    'explanation' => mb_strtoupper(mb_substr($s['why'], 0, 1)).mb_substr($s['why'], 1),
                    'points' => $s['deliverables'],
                    'result' => '',
                ], $services),
                'closing' => ProposalCopy::t($l, 'closing'),
                'phases' => $this->phases($services, $l),
                // Older keys, still read by lists and the e-mail draft.
                'executive_summary' => $summary,
                'current_assessment' => $this->assessment($lead, $audit, $findings, $tech, $speed, $l),
                'opportunities' => array_map(fn ($s) => ProposalCopy::t($l, 'opp_line', ['name' => $s['name'], 'why' => $s['why']]), $services),
                'recommended_services' => array_column($services, 'name'),
                'investment_note' => ProposalCopy::t($l, 'investment'),
                'next_steps' => [ProposalCopy::t($l, 'next_1'), ProposalCopy::t($l, 'next_2'), ProposalCopy::t($l, 'next_3')],
                'assumptions' => [ProposalCopy::t($l, 'assume_1'), ProposalCopy::t($l, 'assume_2'), ProposalCopy::t($l, 'assume_3')],
            ],
            'scope_of_work' => $this->scope($services),
            'timeline' => $this->totalWeeks > 0 ? ProposalCopy::t($l, 'timeline_total', ['weeks' => $this->totalWeeks]) : $this->timeline($services, $l),
            'notes' => null,   // printed for the client; the "review before sending" reminder lives in the app, not on paper
            'items' => $items,
            'totals' => $totals,
            // Not stored: lets the AI writer phrase solutions for exactly these services (and no others).
            'services' => array_map(fn ($s) => ['key' => $s['key'], 'name' => $s['name'], 'why' => $s['why']], $services),
        ];
    }

    private function summary(Lead $lead, ?object $audit, string $l): string
    {
        if (! $lead->website_url) {
            $text = ProposalCopy::t($l, 'summary_nosite', ['name' => $lead->business_name]);
        } elseif ($audit) {
            $score = (int) $audit->overall_score;
            $pages = (int) (json_decode((string) $audit->summary, true)['pages_analyzed'] ?? json_decode((string) $audit->summary, true)['pages_reviewed'] ?? 0);
            $band = ProposalCopy::t($l, $score >= 80 ? 'band_good' : ($score >= 60 ? 'band_fair' : 'band_poor'));
            $text = ProposalCopy::t($l, 'summary_audited', ['name' => $lead->business_name, 'url' => $lead->website_url, 'pages' => max(1, $pages), 'score' => $score, 'band' => $band]);
        } else {
            $text = ProposalCopy::t($l, 'summary_unaudited', ['name' => $lead->business_name, 'url' => $lead->website_url]);
        }

        $count = (int) ($lead->source_metadata['user_rating_count'] ?? 0);
        if ((float) $lead->business_rating >= 4.0 && $count >= 10) {
            $text .= ' '.ProposalCopy::t($l, 'summary_reviews', ['rating' => number_format((float) $lead->business_rating, 1), 'count' => $count]);
        }

        return $text;
    }

    /**
     * Problems in plain language for the offer letter: one per kind of audit finding (worst first), plus speed,
     * missing analytics, or a missing website. @return list<array{title:string,explanation:string,impact:string}>
     */
    private function problems(Lead $lead, $findings, ?object $tech, ?object $speed, string $l): array
    {
        $cap = fn (string $s) => mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
        if (! $lead->website_url) {
            return [['title' => ProposalCopy::t($l, 'p_nosite_title'), 'explanation' => ProposalCopy::t($l, 'p_nosite_text'), 'impact' => ProposalCopy::t($l, 'p_nosite_impact'), 'severity' => 'high']];
        }
        $out = [];
        foreach (array_slice($this->groups($findings), 0, 8, true) as $kind => $g) {
            $copy = ProposalCopy::finding($l, $kind);
            $count = count($g['urls']);
            $out[] = [
                'title' => $copy['label'],
                'explanation' => ProposalCopy::t($l, $count > 1 ? 'problem_many' : 'problem_one', ['count' => $count, 'fix' => $copy['fix']]),
                'impact' => $cap($copy['impact']),
                // Audit table "Dampak" column: critical/high → high, medium → medium, low → low.
                'severity' => self::level($g['severity']),
            ];
        }
        $perf = json_decode((string) ($speed->scores ?? ''), true)['performance'] ?? null;
        if (is_numeric($perf) && $perf < 70) {
            $out[] = ['title' => ProposalCopy::t($l, 'p_speed_title'), 'explanation' => ProposalCopy::t($l, 'p_speed_text', ['score' => (int) $perf]), 'impact' => ProposalCopy::t($l, 'p_speed_impact'), 'severity' => $perf < 50 ? 'high' : 'medium'];
        }
        if ($tech && (json_decode((string) $tech->analytics, true) === [] || $tech->analytics === null)) {
            $out[] = ['title' => ProposalCopy::t($l, 'p_analytics_title'), 'explanation' => ProposalCopy::t($l, 'p_analytics_text'), 'impact' => ProposalCopy::t($l, 'p_analytics_impact'), 'severity' => 'medium'];
        }

        return $out;
    }

    public static function level(?string $severity): string
    {
        return match ($severity) {
            'critical', 'high' => 'high',
            'medium' => 'medium',
            default => 'low',
        };
    }

    /**
     * Timeline table (Periode · Fase · Deliverable): discovery, one phase per one-off service in sequence,
     * testing & launch, then monthly services. Durations come from the service catalogue copy, never from AI.
     *
     * @return list<array{period:string,phase:string,deliverables:string}>
     */
    /** Length of the project phases from the last phases() call; keeps the timeline sentence in step with the table. */
    private int $totalWeeks = 0;

    private function phases(array $services, string $l): array
    {
        if ($services === []) {
            return [];
        }
        $week = fn (int $a, int $b) => $a === $b ? ProposalCopy::t($l, 'period_week', ['a' => $a]) : ProposalCopy::t($l, 'period_weeks', ['a' => $a, 'b' => $b]);
        $rows = [['period' => $week(1, 1), 'phase' => ProposalCopy::t($l, 'phase_discovery'), 'deliverables' => ProposalCopy::t($l, 'phase_discovery_do')]];
        $at = 2;
        $monthly = [];
        foreach ($services as $s) {
            if (in_array($s['key'], self::MONTHLY, true)) {
                $monthly[] = $s;

                continue;
            }
            $len = max(1, (int) $s['weeks'][0]);
            $rows[] = ['period' => $week($at, $at + $len - 1), 'phase' => $s['name'], 'deliverables' => implode(', ', $s['deliverables'])];
            $at += $len;
        }
        $rows[] = ['period' => $week($at, $at), 'phase' => ProposalCopy::t($l, 'phase_launch'), 'deliverables' => ProposalCopy::t($l, 'phase_launch_do')];
        $this->totalWeeks = $at;
        foreach ($monthly as $s) {
            $rows[] = ['period' => ProposalCopy::t($l, 'period_monthly'), 'phase' => $s['name'], 'deliverables' => implode(', ', $s['deliverables'])];
        }

        return $rows;
    }

    /** Per-page audit rows collapsed into one entry per kind of problem, worst first. @return array<string,array{severity:string,urls:array}> */
    private function groups($findings): array
    {
        $groups = [];
        foreach ($findings as $f) {
            $kind = $this->kind((string) $f->title);
            if (! $kind) {
                continue;
            }
            $g = $groups[$kind] ?? ['severity' => 'low', 'urls' => []];
            if ((self::SEVERITY_ORDER[$f->severity] ?? 9) < (self::SEVERITY_ORDER[$g['severity']] ?? 9)) {
                $g['severity'] = $f->severity;
            }
            $g['urls'][$f->evidence ?: spl_object_id($f)] = true;
            $groups[$kind] = $g;
        }
        uasort($groups, fn ($a, $b) => (self::SEVERITY_ORDER[$a['severity']] ?? 9) <=> (self::SEVERITY_ORDER[$b['severity']] ?? 9) ?: count($b['urls']) <=> count($a['urls']));

        return $groups;
    }

    /** @return array<int,string> */
    private function assessment(Lead $lead, ?object $audit, $findings, ?object $tech, ?object $speed, string $l): array
    {
        if (! $lead->website_url) {
            return [ProposalCopy::t($l, 'nosite_line')];
        }
        $lines = [];
        $groups = $this->groups($findings);
        foreach (array_slice($groups, 0, 8, true) as $kind => $g) {
            $copy = ProposalCopy::finding($l, $kind);
            $count = count($g['urls']);
            $lines[] = ProposalCopy::t($l, $count > 1 ? 'finding_line' : 'finding_line_single', [
                'severity' => ProposalCopy::t($l, 'severity_'.$g['severity']), 'label' => $copy['label'], 'impact' => $copy['impact'], 'fix' => $copy['fix'], 'count' => $count,
            ]);
        }
        if ($audit && $groups === []) {
            $lines[] = ProposalCopy::t($l, 'no_findings');
        }

        $perf = json_decode((string) ($speed->scores ?? ''), true)['performance'] ?? null;
        if (is_numeric($perf)) {
            $lines[] = ProposalCopy::t($l, 'speed_line', ['score' => (int) $perf]);
        }
        if ($tech) {
            $cms = json_decode((string) $tech->cms, true)[0] ?? null;
            if ($cms) {
                $lines[] = ProposalCopy::t($l, 'tech_line', ['cms' => $cms]);
            }
            if (json_decode((string) $tech->analytics, true) === [] || $tech->analytics === null) {
                $lines[] = ProposalCopy::t($l, 'analytics_none');
            }
        }

        return $lines;
    }

    /** Map the stored (English) audit title to a kind we have bilingual wording for. */
    private function kind(string $title): ?string
    {
        return match (true) {
            str_starts_with($title, 'No crawlable pages') => 'no_pages',
            str_starts_with($title, 'Page returns HTTP') => 'http_error',
            $title === 'Missing page title' => 'title',
            $title === 'Missing meta description' => 'meta',
            $title === 'Missing H1 heading' => 'h1',
            $title === 'Multiple H1 headings' => 'multi_h1',
            str_starts_with($title, 'Canonical URL') => 'canonical',
            (bool) preg_match('/missing alt text/i', $title) => 'alt',
            str_starts_with($title, 'Low visible text') => 'thin',
            default => null,
        };
    }

    /** @param array<int,array> $services */
    private function scope(array $services): string
    {
        return implode("\n\n", array_map(
            fn ($s) => $s['name'].":\n".implode("\n", array_map(fn ($d) => '- '.$d, $s['deliverables'])),
            $services
        ));
    }

    /** @param array<int,array> $services */
    private function timeline(array $services, string $l): string
    {
        if ($services === []) {
            return ProposalCopy::t($l, 'timeline_tbc');
        }
        $min = max(array_map(fn ($s) => $s['weeks'][0], $services));
        $max = min(16, array_sum(array_map(fn ($s) => $s['weeks'][1], $services)));

        return ProposalCopy::t($l, 'timeline', ['min' => $min, 'max' => max($min, $max)]);
    }

    /** Priced lines from the user's own service catalogue; services without a catalogue row are listed in scope only. */
    private function items(Lead $lead, array $services, string $l): array
    {
        if ($services === [] || ! Schema::hasTable('service_catalog')) {
            return [];
        }
        $catalog = DB::table('service_catalog')->where('workspace_key', $lead->workspace_key ?? 'internal')->where('is_active', true)
            ->whereIn('code', array_column($services, 'key'))->get()->keyBy('code');
        $items = [];
        foreach ($services as $s) {
            $row = $catalog[$s['key']] ?? null;
            if (! $row) {
                continue;
            }
            $desc = implode('; ', array_slice($s['deliverables'], 0, 3));
            $items[] = [
                // The billing period sits in the name, so the price line, the print and the AI reviewer all see it.
                'service_name' => ($l === 'id' ? $row->name : $s['name']).($row->billing_type === 'monthly' ? ' ('.ProposalCopy::t($l, 'monthly').')' : ''),
                'description' => $desc,
                'quantity' => 1,
                'unit_price' => (float) $row->default_price,
                'service_catalog_id' => $row->id,
            ];
        }

        return $items;
    }
}
