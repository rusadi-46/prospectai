<?php

namespace App\Domain\AI\Jobs;

use App\Domain\AI\Services\AiBudgetExceededException;
use App\Domain\AI\Services\AiDisabledException;
use App\Domain\AI\Services\BusinessAnalysisManager;
use App\Domain\Leads\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

/**
 * Last link of the crawl chain when "AI analysis after audit" was chosen in Discover.
 * Runs only when the post-audit score reaches the threshold picked at search time, so tokens go to real prospects.
 * The result is stored, so generating a proposal later reuses it instead of calling Claude again.
 */
class AnalyzeLeadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public int $tries = 1;   // a retry would spend tokens twice; the proposal button is the manual retry

    public function __construct(public int $leadId)
    {
        $this->onQueue(config('prospectai.queues.intelligence', 'default'));
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('analyze-lead-'.$this->leadId))->dontRelease()->expireAfter(300)];
    }

    /** Pure decision, reused by the crawl job: is this lead flagged and good enough to spend tokens on? */
    public static function wanted(Lead $lead): bool
    {
        $ai = $lead->source_metadata['ai_analysis'] ?? null;

        return is_array($ai) && ($ai['enabled'] ?? false) && (int) $lead->lead_score >= (int) ($ai['min_score'] ?? 0);
    }

    public function handle(BusinessAnalysisManager $manager): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead || ! self::wanted($lead)) {
            return;
        }

        try {
            $result = $manager->analyzeAndStore($lead);
            $this->mark($lead, $result['cached'] ? 'cached' : 'done');
        } catch (AiDisabledException|AiBudgetExceededException $e) {
            $this->mark($lead, 'skipped', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $this->mark($lead, 'failed', mb_substr($e->getMessage(), 0, 200));
        }
    }

    private function mark(Lead $lead, string $status, ?string $note = null): void
    {
        $meta = $lead->fresh()->source_metadata ?? [];
        $meta['ai_analysis'] = array_merge($meta['ai_analysis'] ?? [], array_filter([
            'status' => $status, 'note' => $note, 'at' => now()->toIso8601String(),
        ], fn ($v) => $v !== null));
        $lead->update(['source_metadata' => $meta]);
    }
}
