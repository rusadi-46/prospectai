<?php

namespace App\Domain\Guardrails\Services;

class AntiSlopGuardrail
{
    public function inspect(string $text, array $allowedEvidenceIds = []): array
    {
        $findings = [];
        $config = config('prospectai-phase6.guardrails');

        $words = preg_split('/\s+/u', trim(strip_tags($text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) > (int) $config['max_output_words']) {
            $findings[] = ['code' => 'output_too_long', 'severity' => 'block'];
        }

        foreach ($config['slop_phrases'] as $phrase) {
            if (mb_stripos($text, $phrase) !== false) {
                $findings[] = ['code' => 'generic_filler', 'severity' => 'warn', 'match' => $phrase];
            }
        }

        foreach ($config['blocked_claim_patterns'] as $pattern) {
            if (preg_match($pattern, $text)) {
                $findings[] = ['code' => 'unsupported_guarantee', 'severity' => 'block'];
            }
        }

        if (preg_match('/\b\d{1,3}(?:[.,]\d+)?\s?(%|persen|x lipat|kali lipat)\b/i', $text)) {
            $findings[] = ['code' => 'numeric_claim_requires_evidence', 'severity' => 'warn'];
        }

        $blocked = collect($findings)->contains(fn ($finding) => $finding['severity'] === 'block');

        return [
            'allowed' => ! $blocked,
            'findings' => $findings,
            'word_count' => count($words),
            'requires_human_review' => count($findings) > 0,
        ];
    }
}
