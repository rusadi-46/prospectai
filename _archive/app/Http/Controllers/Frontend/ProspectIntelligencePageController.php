<?php

namespace App\Http\Controllers\Frontend;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProspectIntelligencePageController extends Controller
{
    public function __invoke(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.view');

        $leads = DB::table('lead_intelligence_scores as s')
            ->join('leads as l', 'l.id', '=', 's.lead_id')
            ->where('s.workspace_key', $workspace)
            ->orderByDesc('s.score')->limit(200)
            ->get(['l.id', 'l.name', 'l.website_url', 's.score', 's.priority_band',
                's.recommended_action', 's.evidence', 's.scored_at']);

        return Inertia::render('ProspectAI/Intelligence', ['leads' => $leads]);
    }
}
