<?php

namespace App\Domain\Copilot\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiCompatibleCopilot
{
    public function completeJson(string $system, array $payload): array
    {
        $config = config('prospectai-copilot.ai');
        if (empty($config['api_key'])) {
            throw new RuntimeException('PROSPECTAI_AI_API_KEY is not configured.');
        }

        $base = rtrim((string) $config['base_url'], '/');
        $response = Http::acceptJson()
            ->withToken($config['api_key'])
            ->timeout((int) $config['timeout'])
            ->post($base.'/chat/completions', [
                'model' => $config['model'],
                'temperature' => (float) $config['temperature'],
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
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
