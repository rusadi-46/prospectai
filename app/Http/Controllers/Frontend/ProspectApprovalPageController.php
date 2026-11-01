<?php

namespace App\Http\Controllers\Frontend;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProspectApprovalPageController extends Controller
{
    public function __invoke(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.review');

        $items = DB::table('prospectai_workflow_approvals as a')
            ->join('prospectai_workflow_step_runs as sr', 'sr.id', '=', 'a.workflow_step_run_id')
            ->join('prospectai_workflow_runs as r', 'r.id', '=', 'a.workflow_run_id')
            ->join('prospectai_workflows as w', 'w.id', '=', 'r.workflow_id')
            ->where('a.workspace_key', $workspace)->where('a.status', 'pending')
            ->orderBy('a.created_at')
            ->get(['a.id', 'a.status', 'a.created_at', 'w.name as workflow_name',
                'sr.output_payload', 'sr.guardrail_findings']);

        return Inertia::render('ProspectAI/Approvals', [
            'items' => $items,
            'canApprove' => $gate->allows($request->user()?->id, $workspace, 'workflow.approve'),
        ]);
    }
}
