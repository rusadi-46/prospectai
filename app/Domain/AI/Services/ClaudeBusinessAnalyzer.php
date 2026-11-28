<?php

namespace App\Domain\AI\Services;

use App\Domain\AI\Contracts\BusinessAnalysisProvider;
use App\Domain\Leads\Models\Lead;

class ClaudeBusinessAnalyzer implements BusinessAnalysisProvider
{
    public function __construct(private ClaudeClient $claude) {}

    public function name(): string
    {
        return 'claude';
    }

    public function analyze(Lead $lead): array
    {
        $limits = app(AiSettings::class)->all();
        $context = LeadAnalysisContext::build($lead, (int) $limits['max_input_chars']);

        return $this->claude->json(
            'You are a careful B2B digital consultant. Use only supplied evidence. Do not invent company facts, analytics, rankings, competitors, or budgets. Clearly label hypotheses. Return valid JSON only with keys: business_summary, identified_issues, opportunities, recommended_services, confidence, missing_information.',
            'Analyze this prospect and return JSON. Context: '.json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            (int) $limits['max_output_tokens'],
        );
    }
}
