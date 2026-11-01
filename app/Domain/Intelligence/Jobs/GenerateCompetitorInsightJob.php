<?php

namespace App\Domain\Intelligence\Jobs;

use App\Domain\Intelligence\Models\CompetitorAiInsight;
use App\Domain\Intelligence\Services\CompetitorBenchmarkService;
use App\Domain\Intelligence\Services\ContextualCompetitorAiService;
use App\Domain\Leads\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class GenerateCompetitorInsightJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 150;

    public int $tries = 1;

    public function __construct(public int $leadId)
    {
        $this->onQueue(config('prospectai-competitors.queue', 'intelligence'));
    }

    public function handle(CompetitorBenchmarkService $benchmarkService, ContextualCompetitorAiService $ai): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead) {
            return;
        }
        $workspace = $lead->workspace_key ?? 'internal';
        $benchmark = $benchmarkService->build($lead);
        $record = CompetitorAiInsight::create([
            'lead_id' => $lead->id, 'workspace_key' => $workspace,
            'provider' => config('prospectai.ai.default_provider', 'claude'),
            'status' => 'processing', 'benchmark_summary' => $benchmark,
        ]);
        try {
            if (! config('prospectai-competitors.ai_enabled', true)) {
                $record->update(['status' => 'completed', 'recommendations' => $benchmark['target_gaps'] ?? [], 'completed_at' => now()]);

                return;
            }
            $result = $ai->analyze($lead, $benchmark);
            $analysis = $result['analysis'];
            $record->update([
                'provider' => $result['provider'], 'ai_analysis' => $analysis,
                'recommendations' => $analysis['prioritized_actions'] ?? $analysis['opportunities'] ?? [],
                'confidence' => is_numeric($analysis['confidence'] ?? null) ? max(0, min(100, (int) $analysis['confidence'])) : null,
                'status' => 'completed', 'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $record->update(['status' => 'failed', 'error_message' => Str::limit($e->getMessage(), 1500), 'completed_at' => now()]);
            throw $e;
        }
    }
}
