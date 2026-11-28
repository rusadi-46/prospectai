<?php

namespace App\Http\Controllers\Frontend;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class ProspectDashboardController extends Controller
{
    public function index(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.view');

        $leads = DB::table('leads')->where('workspace_key', $workspace)->count();
        $deals = Schema::hasTable('sales_deals')
            ? DB::table('sales_deals')->where('workspace_key', $workspace)->count() : 0;
        $won = Schema::hasTable('sales_deals')
            ? DB::table('sales_deals')->where('workspace_key', $workspace)->where('stage', 'won')->count() : 0;
        $pendingApprovals = DB::table('prospectai_workflow_approvals')
            ->where('workspace_key', $workspace)->where('status', 'pending')->count();
        $guardrailBlocked = DB::table('ai_guardrail_events')
            ->where('workspace_key', $workspace)->whereDate('created_at', today())->where('decision', 'blocked')->count();
        $usage = Schema::hasTable('ai_usage_events')
            ? DB::table('ai_usage_events')->where('workspace_key', $workspace)
                ->whereYear('created_at', now()->year)->whereMonth('created_at', now()->month)->sum('estimated_cost')
            : 0;

        $recentRuns = DB::table('prospectai_workflow_runs as r')
            ->join('prospectai_workflows as w', 'w.id', '=', 'r.workflow_id')
            ->where('r.workspace_key', $workspace)
            ->latest('r.id')->limit(6)
            ->get(['r.id', 'r.status', 'r.created_at', 'w.name as workflow_name']);

        return Inertia::render('ProspectAI/Dashboard', [
            'metrics' => [
                'leads' => $leads,
                'deals' => $deals,
                'won' => $won,
                'pendingApprovals' => $pendingApprovals,
                'guardrailBlocked' => $guardrailBlocked,
                'estimatedCost' => (float) $usage,
            ],
            'recentRuns' => $recentRuns,
        ]);
    }
}
