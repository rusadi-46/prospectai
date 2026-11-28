<?php

namespace App\Http\Controllers\Workflow;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Domain\Workflow\Services\WorkflowRunner;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkflowApprovalController extends Controller
{
    public function index(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.review');
        $rows = DB::table('prospectai_workflow_approvals as a')
            ->join('prospectai_workflow_step_runs as sr', 'sr.id', '=', 'a.workflow_step_run_id')
            ->join('prospectai_workflow_runs as r', 'r.id', '=', 'a.workflow_run_id')
            ->join('prospectai_workflows as w', 'w.id', '=', 'r.workflow_id')
            ->where('a.workspace_key', $workspace)
            ->where('a.status', 'pending')
            ->orderBy('a.created_at')
            ->get(['a.id', 'a.status', 'a.created_at', 'w.name as workflow_name', 'sr.output_payload', 'sr.guardrail_findings']);

        return response()->json(['data' => $rows]);
    }

    public function decide(Request $request, int $approval, PermissionGate $gate, WorkflowRunner $runner)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.approve');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $runId = DB::transaction(function () use ($approval, $workspace, $request, $data) {
            $item = DB::table('prospectai_workflow_approvals')->where('id', $approval)
                ->where('workspace_key', $workspace)->lockForUpdate()->first();
            abort_unless($item && $item->status === 'pending', 404);

            DB::table('prospectai_workflow_approvals')->where('id', $approval)->update([
                'status' => $data['decision'],
                'reviewed_by' => $request->user()->id,
                'review_note' => $data['note'] ?? null,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('prospectai_workflow_step_runs')->where('id', $item->workflow_step_run_id)->update([
                'status' => $data['decision'],
                'updated_at' => now(),
            ]);

            if ($data['decision'] === 'rejected') {
                DB::table('prospectai_workflow_runs')->where('id', $item->workflow_run_id)->update([
                    'status' => 'rejected',
                    'finished_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return (int) $item->workflow_run_id;
        });

        // Generate the next step only after the approval transaction commits.
        // Each next step is still placed in the human approval inbox.
        $continuation = $data['decision'] === 'approved'
            ? $runner->continueAfterApproval($runId, $workspace, (int) $request->user()->id)
            : ['run_id' => $runId, 'status' => 'rejected'];

        return response()->json([
            'status' => $data['decision'],
            'continuation' => $continuation,
        ]);
    }
}
