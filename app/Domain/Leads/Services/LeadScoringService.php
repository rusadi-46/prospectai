<?php

namespace App\Domain\Leads\Services;

use App\Domain\Leads\Models\Lead;

class LeadScoringService
{
    public function score(Lead $lead, array $signals = []): array
    {
        $weights = [
            'website_quality' => 25,
            'growth_potential' => 20,
            'seo_opportunity' => 20,
            'ai_opportunity' => 15,
            'credibility' => 10,
            'contactability' => 10,
        ];

        $score = 0;
        $breakdown = [];
        foreach ($weights as $key => $max) {
            $value = max(0, min($max, (int) ($signals[$key] ?? 0)));
            $breakdown[$key] = ['score' => $value, 'max' => $max];
            $score += $value;
        }

        $band = match (true) {
            $score >= 80 => 'high',
            $score >= 60 => 'medium',
            $score >= 40 => 'low',
            default => 'not_qualified',
        };

        $lead->update(['lead_score' => $score, 'score_band' => $band]);

        return ['score' => $score, 'band' => $band, 'breakdown' => $breakdown];
    }
}
