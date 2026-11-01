<?php

namespace App\Domain\Governance\Services;

use Illuminate\Support\Facades\DB;

class AiUsageRecorder
{
    public function record(
        string $workspaceKey,
        ?int $userId,
        string $skillKey,
        ?string $model,
        int $inputTokens,
        int $outputTokens,
        ?string $requestId = null
    ): void {
        $inputRate = config('prospectai-phase7.cost_per_1k.input');
        $outputRate = config('prospectai-phase7.cost_per_1k.output');

        $cost = is_numeric($inputRate) && is_numeric($outputRate)
            ? (($inputTokens / 1000) * (float) $inputRate) + (($outputTokens / 1000) * (float) $outputRate)
            : null;

        DB::table('ai_usage_events')->insert([
            'workspace_key' => $workspaceKey,
            'user_id' => $userId,
            'skill_key' => $skillKey,
            'provider' => 'openai-compatible',
            'model' => $model,
            'input_tokens' => max(0, $inputTokens),
            'output_tokens' => max(0, $outputTokens),
            'estimated_cost' => $cost,
            'request_id' => $requestId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
