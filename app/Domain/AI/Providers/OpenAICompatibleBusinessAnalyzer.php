<?php

namespace App\Domain\AI\Providers;

use App\Domain\AI\Contracts\BusinessAnalysisProvider;
use App\Domain\AI\Services\AiSettings;
use App\Domain\AI\Services\LeadAnalysisContext;
use App\Domain\Leads\Models\Lead;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAICompatibleBusinessAnalyzer implements BusinessAnalysisProvider
{
    public function __construct(
        private readonly string $providerName,
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly ?string $sessionHeader = null,
    ) {}

    public function name(): string
    {
        return $this->providerName;
    }

    public function analyze(Lead $lead): array
    {
        if (! $this->apiKey) {
            throw new RuntimeException(strtoupper($this->providerName).' API key is not configured.');
        }

        $limits = app(AiSettings::class)->all();
        $context = LeadAnalysisContext::build($lead, (int) $limits['max_input_chars']);

        $headers = ['Authorization' => 'Bearer '.$this->apiKey];
        if ($this->sessionHeader) {
            $headers['x-opencode-session'] = $this->sessionHeader;
        }

        $response = Http::timeout(60)->withHeaders($headers)->post(
            $this->baseUrl.'/chat/completions',
            [
                'model' => $this->model,
                'temperature' => 0.2,
                'max_tokens' => (int) $limits['max_output_tokens'],
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You are a careful B2B digital consultant. Use only supplied evidence. Do not invent company facts, analytics, rankings, competitors, or budgets. Clearly label hypotheses. Return valid JSON only with keys: business_summary, identified_issues, opportunities, recommended_services, confidence, missing_information.',
                    ],
                    [
                        'role' => 'user',
                        'content' => 'Analyze this prospect and return JSON. Context: '.json_encode($context, JSON_UNESCAPED_SLASHES),
                    ],
                ],
            ]
        )->throw()->json();

        $content = $response['choices'][0]['message']['content'] ?? '';
        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw new RuntimeException($this->providerName.' did not return valid JSON.');
        }

        return $decoded;
    }
}
