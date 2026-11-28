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

        $model = $provider === 'claude' ? app(ClaudeClient::class)->model() : config("prospectai.{$provider}.model");
        $hash = hash('sha256', $provider.'|'.$model.'|'.json_encode(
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

        return ['provider' => $driver->name(), 'model' => $model, 'analysis' => $driver->analyze($lead), 'cached' => false, 'input_hash' => $hash];
    }

    /** Same as analyze(), and a fresh (non-cached) result is stored so later calls for the same input cost nothing. */
    public function analyzeAndStore(Lead $lead, ?string $provider = null): array
    {
        $result = $this->analyze($lead, $provider);
        if (! $result['cached']) {
            $analysis = $result['analysis'];
            $confidence = (float) ($analysis['confidence'] ?? 0);
            $lead->opportunityAnalyses()->create([
                'input_hash' => $result['input_hash'], 'provider' => $result['provider'], 'model' => $result['model'],
                'analysis' => $analysis, 'business_summary' => $analysis['business_summary'] ?? null,
                'confidence' => (int) round($confidence * ($confidence <= 1 ? 100 : 1)),
            ]);
        }

        return $result;
    }

    /**
     * Whether AI buttons can run right now, with a short label of the backend and, if not, the reason.
     *
     * @return array{mode:'ai'|'template',label:string,reason:?string}
     */
    public function readiness(): array
    {
        $ai = $this->describe();
        $status = app(AiGate::class)->status();
        $label = $ai['provider'] === 'claude' ? 'Claude '.($ai['transport'] === 'cli' ? 'CLI' : 'API')." · {$ai['model']}" : "{$ai['provider']} · {$ai['model']}";
        $reason = match (true) {
            ! $ai['available'] => 'Claude belum terhubung',
            ! $status['enabled'] => 'AI dimatikan di Integrasi',
            $status['blocked_reason'] !== null => rtrim($status['blocked_reason'], '.'),   // the UI adds the full stop
            default => null,
        };

        return ['mode' => $reason ? 'template' : 'ai', 'label' => $label, 'reason' => $reason];
    }

    /** What the UI should show about the active analysis backend. @return array<string,mixed> */
    public function describe(): array
    {
        $provider = config('prospectai.ai.default_provider', 'claude');
        if ($provider === 'claude') {
            $claude = app(ClaudeClient::class);

            return [
                'provider' => 'claude', 'transport' => $claude->transport(), 'model' => $claude->model(),
                'profile' => $claude->transport() === 'cli' ? $claude->profile() : null, 'available' => $claude->available(),
            ];
        }

        return [
            'provider' => $provider, 'transport' => 'api', 'model' => (string) config("prospectai.{$provider}.model"),
            'profile' => null, 'available' => filled(config("prospectai.{$provider}.key")),
        ];
    }
}
