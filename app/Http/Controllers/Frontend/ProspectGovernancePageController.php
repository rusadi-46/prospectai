<?php

namespace App\Http\Controllers\Frontend;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProspectGovernancePageController extends Controller
{
    public function index(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.view');

        $events = DB::table('ai_guardrail_events')->where('workspace_key', $workspace)
            ->latest('id')->limit(20)->get([
                'id', 'skill_key', 'decision', 'finding_codes', 'provider_model', 'created_at',
            ]);
        $budget = DB::table('prospectai_workspace_budgets')->where('workspace_key', $workspace)->first();
        $spent = DB::table('ai_usage_events')->where('workspace_key', $workspace)
            ->whereYear('created_at', now()->year)->whereMonth('created_at', now()->month)->sum('estimated_cost');

        return Inertia::render('ProspectAI/Governance', [
            'events' => $events,
            'budget' => $budget,
            'spent' => (float) $spent,
            'canManageBudget' => $gate->allows($request->user()?->id, $workspace, 'budget.manage'),
        ]);
    }
}
