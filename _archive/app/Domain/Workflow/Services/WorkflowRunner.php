<?php

namespace App\Domain\Workflow\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class WorkflowRunner
{
    public function __construct(private ProviderRegistry $providers) {}

    public function run(int $workflowId, string $workspaceKey, int $userId, array $input): array
    {
        $runId = DB::transaction(function () use ($workflowId, $workspaceKey, $userId, $input) {
            $workflow = DB::table('prospectai_workflows')
                ->where('id', $workflowId)
                ->where('workspace_key', $workspaceKey)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $workflow) {
                throw new RuntimeException('Active workflow not found.');
            }

            if (! DB::table('prospectai_workflow_steps')->where('workflow_id', $workflowId)->where('enabled', true)->exists()) {
                throw new RuntimeException('Workflow has no enabled steps.');
            }

            return DB::table('prospectai_workflow_runs')->insertGetId([
                'workflow_id' => $workflow->id,
                'workspace_key' => $workspaceKey,
                'started_by' => $userId,
                'status' => 'running',
                'input_payload' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        // AI/network calls happen after the DB transaction has committed.
        return $this->executeNextStep($runId, $workspaceKey, $userId, 0);
    }

    /** Continue after an approved step; every generated step still requires review. */
    public function continueAfterApproval(int $runId, string $workspaceKey, int $userId): array
    {
        $run = DB::table('prospectai_workflow_runs')
            ->where('id', $runId)
            ->where('workspace_key', $workspaceKey)
            ->first();

        if (! $run) {
            throw new RuntimeException('Workflow run not found in this workspace.');
        }

        if (in_array($run->status, ['rejected', 'blocked', 'failed', 'completed'], true)) {
            return ['run_id' => $runId, 'status' => $run->status];
        }

        $lastApprovedPosition = DB::table('prospectai_workflow_step_runs as sr')
            ->join('prospectai_workflow_steps as s', 's.id', '=', 'sr.workflow_step_id')
            ->where('sr.workflow_run_id', $runId)
            ->where('sr.status', 'approved')
            ->max('s.position') ?? 0;

        return $this->executeNextStep($runId, $workspaceKey, $userId, (int) $lastApprovedPosition);
    }

    private function executeNextStep(int $runId, string $workspaceKey, int $userId, int $afterPosition): array
    {
        $run = DB::table('prospectai_workflow_runs')
            ->where('id', $runId)
            ->where('workspace_key', $workspaceKey)
            ->first();
        if (! $run) {
            throw new RuntimeException('Workflow run not found in this workspace.');
        }

        $step = DB::table('prospectai_workflow_steps')
            ->where('workflow_id', $run->workflow_id)
            ->where('enabled', true)
            ->where('position', '>', $afterPosition)
            ->orderBy('position')
            ->first();

        if (! $step) {
            DB::table('prospectai_workflow_runs')->where('id', $runId)->update([
                'status' => 'completed', 'finished_at' => now(), 'updated_at' => now(),
            ]);

            return ['run_id' => $runId, 'status' => 'completed'];
        }

        // Atomically claim the step. The unique(run_id, step_id) index prevents duplicate runs.
        $stepRunId = DB::transaction(function () use ($runId, $step) {
            $lockedRun = DB::table('prospectai_workflow_runs')->where('id', $runId)->lockForUpdate()->first();
            if (! $lockedRun) {
                throw new RuntimeException('Workflow run disappeared.');
            }

            $existing = DB::table('prospectai_workflow_step_runs')
                ->where('workflow_run_id', $runId)
                ->where('workflow_step_id', $step->id)
                ->first();
            if ($existing) {
                return ['id' => $existing->id, 'existing' => true, 'status' => $existing->status];
            }

            $id = DB::table('prospectai_workflow_step_runs')->insertGetId([
                'workflow_run_id' => $runId,
                'workflow_step_id' => $step->id,
                'status' => 'running',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['id' => $id, 'existing' => false, 'status' => 'running'];
        });

        if ($stepRunId['existing']) {
            return ['run_id' => $runId, 'status' => $stepRunId['status'], 'step_run_id' => $stepRunId['id']];
        }
        $stepRunId = (int) $stepRunId['id'];

        try {
            $this->assertWithinBudget($workspaceKey);

            $input = json_decode((string) $run->input_payload, true) ?: [];
            $previousOutput = DB::table('prospectai_workflow_step_runs')
                ->where('workflow_run_id', $runId)
                ->where('status', 'approved')
                ->where('id', '<>', $stepRunId)
                ->latest('id')->value('output_payload');
            if ($previousOutput) {
                $input['previous_step_output'] = json_decode($previousOutput, true) ?: [];
            }

            $mapping = json_decode($step->input_mapping ?: '{}', true) ?: [];
            foreach ($mapping as $target => $source) {
                if (is_string($source) && array_key_exists($source, $input)) {
                    $input[$target] = $input[$source];
                }
            }

            $candidates = json_decode($step->provider_candidates ?: '["openai-compatible"]', true) ?: [];
            $candidates = array_values(array_intersect($candidates, $this->providers->available()));
            if (! $candidates) {
                throw new RuntimeException('No allow-listed provider candidate is available.');
            }

            $result = null;
            $selectedProvider = null;
            $lastError = null;
            foreach ($candidates as $provider) {
                try {
                    $result = $this->providers->run($provider, $step->skill_key, $input, $workspaceKey, $userId);
                    $selectedProvider = $provider;
                    break;
                } catch (Throwable $e) {
                    $lastError = $e;
                }
            }

            if (! $result || ($result['status'] ?? '') === 'blocked') {
                $findings = $result['findings'] ?? ($result['guardrail']['findings'] ?? []);
                DB::table('prospectai_workflow_step_runs')->where('id', $stepRunId)->update([
                    'status' => 'blocked',
                    'provider_key' => $selectedProvider,
                    'guardrail_findings' => json_encode($findings),
                    'error_message' => $lastError ? mb_substr($lastError->getMessage(), 0, 4000) : null,
                    'updated_at' => now(),
                ]);
                DB::table('prospectai_workflow_runs')->where('id', $runId)->update([
                    'status' => 'blocked', 'finished_at' => now(), 'updated_at' => now(),
                ]);

                return ['run_id' => $runId, 'status' => 'blocked', 'step_run_id' => $stepRunId];
            }

            DB::transaction(function () use ($runId, $stepRunId, $workspaceKey, $selectedProvider, $result) {
                DB::table('prospectai_workflow_step_runs')->where('id', $stepRunId)->update([
                    'status' => 'awaiting_approval',
                    'provider_key' => $selectedProvider,
                    'output_payload' => json_encode($result['output'] ?? $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'guardrail_findings' => json_encode($result['guardrail']['findings'] ?? []),
                    'updated_at' => now(),
                ]);

                DB::table('prospectai_workflow_approvals')->insert([
                    'workflow_run_id' => $runId,
                    'workflow_step_run_id' => $stepRunId,
                    'workspace_key' => $workspaceKey,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('prospectai_workflow_runs')->where('id', $runId)->update([
                    'status' => 'awaiting_approval', 'finished_at' => null, 'updated_at' => now(),
                ]);
            });

            return ['run_id' => $runId, 'status' => 'awaiting_approval', 'step_run_id' => $stepRunId];
        } catch (Throwable $e) {
            DB::table('prospectai_workflow_step_runs')->where('id', $stepRunId)->update([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 4000),
                'updated_at' => now(),
            ]);
            DB::table('prospectai_workflow_runs')->where('id', $runId)->update([
                'status' => 'failed',
                'error_message' => mb_substr($e->getMessage(), 0, 4000),
                'finished_at' => now(),
                'updated_at' => now(),
            ]);

            return ['run_id' => $runId, 'status' => 'failed', 'step_run_id' => $stepRunId];
        }
    }

    private function assertWithinBudget(string $workspaceKey): void
    {
        $budget = DB::table('prospectai_workspace_budgets')
            ->where('workspace_key', $workspaceKey)
            ->where('enabled', true)
            ->first();

        if (! $budget) {
            return;
        }

        if (! DB::getSchemaBuilder()->hasTable('ai_usage_events')) {
            throw new RuntimeException('Budget is enabled but AI usage tracking is unavailable. Execution is blocked.');
        }

        $spent = (float) DB::table('ai_usage_events')
            ->where('workspace_key', $workspaceKey)
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->sum('estimated_cost');

        if ($spent >= (float) $budget->monthly_limit) {
            throw new RuntimeException('Workspace AI budget has been reached. Execution is blocked.');
        }
    }
}
