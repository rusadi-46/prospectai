<?php

namespace App\Domain\AI\Services;

use App\Domain\AI\Contracts\BusinessAnalysisProvider;
use App\Domain\Leads\Models\Lead;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ClaudeBusinessAnalyzer implements BusinessAnalysisProvider
{
    public function name(): string
    {
        return 'claude';
    }

    public function analyze(Lead $lead): array
    {
        $key = config('prospectai.claude.key');
        if (! $key) {
            throw new RuntimeException('PROSPECTAI_CLAUDE_API_KEY is not configured.');
        }

        $limits = app(AiSettings::class)->all();
        $context = LeadAnalysisContext::build($lead, (int) $limits['max_input_chars']);

        $response = Http::timeout(60)->withHeaders([
            'x-api-key' => $key,
            'anthropic-version' => config('prospectai.claude.version'),
            'content-type' => 'application/json',
        ])->post(config('prospectai.claude.endpoint'), [
            'model' => config('prospectai.claude.model'),
            'max_tokens' => (int) $limits['max_output_tokens'],
            'system' => 'You are a careful B2B digital consultant. Use only supplied evidence. Do not invent company facts, analytics, rankings, competitors, or budgets. Clearly label hypotheses. Return valid JSON only with keys: business_summary, identified_issues, opportunities, recommended_services, confidence, missing_information.',
            'messages' => [[
                'role' => 'user',
                'content' => 'Analyze this prospect and return JSON. Context: '.json_encode($context, JSON_UNESCAPED_SLASHES),
            ]],
        ])->throw()->json();

        $text = collect($response['content'] ?? [])->firstWhere('type', 'text')['text'] ?? '';
        $json = json_decode($text, true);
        if (! is_array($json)) {
            throw new RuntimeException('AI provider did not return valid JSON.');
        }

        return $json;
    }
}
