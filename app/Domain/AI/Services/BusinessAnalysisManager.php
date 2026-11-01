<?php

namespace App\Domain\AI\Services;

use App\Domain\AI\Contracts\BusinessAnalysisProvider;
use App\Domain\AI\Providers\OpenAIBusinessAnalyzer;
use App\Domain\AI\Providers\OpenCodeBusinessAnalyzer;
use App\Domain\Leads\Models\Lead;
use RuntimeException;

class BusinessAnalysisManager
{
    /**
     * Returns the analysis for a lead. An identical input (same provider, model and compact context) within the cache
     * window is served from the database: no AI request, no tokens, and it works even while AI is switched off.
     *
     * @return array{provider:string,analysis:array,cached:bool,input_hash:string}
     */
    public function analyze(Lead $lead, ?string $provider = null): array
    {
        $provider = $provider ?: config('prospectai.ai.default_provider', 'claude');
        $limits = app(AiSettings::class)->all();

        $hash = hash('sha256', $provider.'|'.config("prospectai.{$provider}.model").'|'.json_encode(
            LeadAnalysisContext::build($lead, (int) $limits['max_input_chars']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));

        $cached = $lead->opportunityAnalyses()->where('input_hash', $hash)
            ->where('created_at', '>=', now()->subDays(max(1, (int) $limits['cache_days'])))->latest('id')->first();
        if ($cached) {
            return ['provider' => $provider, 'analysis' => $cached->analysis, 'cached' => true, 'input_hash' => $hash];
        }

        /** @var BusinessAnalysisProvider $driver */
        $driver = match ($provider) {
            'claude' => app(ClaudeBusinessAnalyzer::class),
            'openai' => app(OpenAIBusinessAnalyzer::class),
            'opencode' => app(OpenCodeBusinessAnalyzer::class),
            default => throw new RuntimeException("Unsupported AI provider: {$provider}"),
        };

        return ['provider' => $driver->name(), 'analysis' => $driver->analyze($lead), 'cached' => false, 'input_hash' => $hash];
    }
}
