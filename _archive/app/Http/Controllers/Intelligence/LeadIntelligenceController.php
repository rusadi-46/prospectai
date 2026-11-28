<?php

namespace App\Http\Controllers\Intelligence;

use App\Domain\Intelligence\Services\LeadIntelligenceScorer;
use App\Domain\Sales\Services\SalesWorkspace;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeadIntelligenceController extends Controller
{
    public function index(Request $request)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $leads = DB::table('lead_intelligence_scores as scores')
            ->join('leads', 'leads.id', '=', 'scores.lead_id')
            ->where('scores.workspace_key', $workspace)
            ->orderByDesc('scores.score')
            ->limit(100)
            ->get([
                'leads.id', 'leads.business_name as name', 'leads.website_url',
                'scores.score', 'scores.priority_band', 'scores.recommended_action',
                'scores.evidence', 'scores.scored_at',
            ]);

        return response()->json(['data' => $leads]);
    }

    public function refresh(int $lead, LeadIntelligenceScorer $scorer)
    {
        return response()->json($scorer->score($lead, app(SalesWorkspace::class)->key()));
    }

    public function funnel()
    {
        $workspace = app(SalesWorkspace::class)->key();
        $count = fn ($table, $query = null) => DB::table($table)
            ->when($query, fn ($q) => $query($q))
            ->count();

        $metrics = [
            'leads' => $count('leads', fn ($q) => $q->where('workspace_key', $workspace)),
            'deals' => $count('sales_deals', fn ($q) => $q->where('workspace_key', $workspace)),
            'won' => $count('sales_deals', fn ($q) => $q->where('workspace_key', $workspace)->where('stage', 'won')),
            'lost' => $count('sales_deals', fn ($q) => $q->where('workspace_key', $workspace)->where('stage', 'lost')),
            'open_tasks' => $count('sales_tasks', fn ($q) => $q->where('workspace_key', $workspace)->where('status', 'open')),
        ];

        $metrics['deal_conversion_rate'] = $metrics['leads'] > 0
            ? round(($metrics['won'] / $metrics['leads']) * 100, 2) : 0;

        return response()->json($metrics);
    }
}
