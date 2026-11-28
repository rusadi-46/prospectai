<?php

namespace App\Domain\Copilot\Services;

use App\Domain\AI\Services\AiSettings;
use App\Domain\AI\Services\ClaudeClient;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Copilot JSON completions. Driver "claude" goes through ClaudeClient (CLI or API); "openai" uses the endpoint in config. */
class OpenAiCompatibleCopilot
{
    public function completeJson(string $system, array $payload): array
    {
        $config = config('prospectai-copilot.ai');
        $maxTokens = (int) app(AiSettings::class)->all()['max_output_tokens'];
        $user = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (($config['driver'] ?? 'openai') === 'claude') {
            return app(ClaudeClient::class)->json($system, $user, $maxTokens);
        }

        if (empty($config['api_key'])) {
            throw new RuntimeException('PROSPECTAI_AI_API_KEY is not configured (or set PROSPECTAI_AI_DRIVER=claude).');
        }

        $base = rtrim((string) $config['base_url'], '/');
        $response = Http::acceptJson()
            ->withToken($config['api_key'])
            ->timeout((int) $config['timeout'])
            ->post($base.'/chat/completions', [
                'model' => $config['model'],
                'temperature' => (float) $config['temperature'],
                'max_tokens' => $maxTokens,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $user],
                ],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('AI provider request failed: HTTP '.$response->status());
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        $decoded = is_string($content) ? json_decode($content, true) : null;
        if (! is_array($decoded)) {
            throw new RuntimeException('AI provider returned invalid JSON content.');
        }

        return $decoded;
    }
}
