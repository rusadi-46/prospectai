<?php

namespace App\Domain\AI\Services;

use App\Domain\Leads\Models\Lead;
use Illuminate\Support\Str;

/**
 * Builds the smallest useful prompt context for a lead: top findings only, long text trimmed, raw evidence dropped,
 * and a hard character budget. Fewer input tokens, and a stable shape so identical inputs hash identically (cache hits).
 */
class LeadAnalysisContext
{
    private const SEVERITY = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3, 'info' => 4];

    public static function build(Lead $lead, int $maxChars = 6000, int $maxFindings = 8): array
    {
        $audit = $lead->audits()->latest()->with('findings')->first();
        $findings = ($audit?->findings ?? collect())
            ->sortBy(fn ($f) => self::SEVERITY[$f->severity] ?? 5)->take($maxFindings)->values()
            ->map(fn ($f) => array_filter([
                'category' => $f->category, 'severity' => $f->severity, 'title' => Str::limit((string) $f->title, 140, ''),
                'description' => Str::limit((string) $f->description, 200, ''), 'recommendation' => Str::limit((string) $f->recommendation, 200, ''),
            ], fn ($v) => $v !== null && $v !== ''))->all();

        $context = [
            'business' => array_filter($lead->only(['business_name', 'category', 'website_url', 'city', 'country']), fn ($v) => $v !== null && $v !== ''),
            'has_website' => (bool) $lead->website_url,
            'audit_score' => $audit?->overall_score,
            'findings' => $findings,
        ];

        // Drop the least severe findings until the JSON fits the character budget.
        while (count($context['findings']) > 0 && mb_strlen(json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > $maxChars) {
            array_pop($context['findings']);
        }

        return $context;
    }
}
