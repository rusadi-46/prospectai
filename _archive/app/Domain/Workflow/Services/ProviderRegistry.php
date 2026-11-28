<?php

namespace App\Domain\Workflow\Services;

use App\Domain\Guardrails\Services\AiSkillRunner;
use RuntimeException;

class ProviderRegistry
{
    public function __construct(private AiSkillRunner $phase6) {}

    public function run(string $provider, string $skillKey, array $input, string $workspaceKey, ?int $userId): array
    {
        return match ($provider) {
            'openai-compatible' => $this->phase6->run($skillKey, $input, $workspaceKey, $userId),
            default => throw new RuntimeException('Provider is not registered: '.$provider),
        };
    }

    public function available(): array
    {
        return ['openai-compatible'];
    }
}
