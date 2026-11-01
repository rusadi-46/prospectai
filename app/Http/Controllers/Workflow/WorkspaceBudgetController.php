<?php

namespace App\Http\Controllers\Workflow;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspaceBudgetController extends Controller
{
    public function show(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'budget.manage');
        $budget = DB::table('prospectai_workspace_budgets')->where('workspace_key', $workspace)->first();
        $spent = DB::table('ai_usage_events')->where('workspace_key', $workspace)
            ->whereYear('created_at', now()->year)->whereMonth('created_at', now()->month)->sum('estimated_cost');

        return response()->json(['budget' => $budget, 'month_to_date_estimated_cost' => $spent]);
    }

    public function update(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'budget.manage');
        $data = $request->validate([
            'monthly_limit' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'currency' => ['required', 'in:USD'],
            'enabled' => ['required', 'boolean'],
        ]);
        DB::table('prospectai_workspace_budgets')->updateOrInsert(
            ['workspace_key' => $workspace],
            $data + ['updated_at' => now(), 'created_at' => now()]
        );

        return response()->json(['status' => 'updated']);
    }
}
