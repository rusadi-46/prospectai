<?php

namespace App\Http\Controllers;

use App\Domain\Auditing\Models\WebsiteAudit;
use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\Intelligence\Models\LeadTechnologyProfile;
use App\Domain\Intelligence\Models\LighthouseReport;
use App\Domain\Intelligence\Models\OpportunityRecommendation;
use App\Domain\Leads\Models\Lead;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IntelligenceController extends Controller
{
    public function index(Request $request)
    {
        $workspace = app(SalesWorkspace::class)->key($request);
        $leads = Lead::query()
            ->where('workspace_key', $workspace)
            ->whereNotNull('website_url')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $ids = $leads->getCollection()->pluck('id');
        $profiles = LeadTechnologyProfile::whereIn('lead_id', $ids)->get()->keyBy('lead_id');
        $recommendations = OpportunityRecommendation::whereIn('lead_id', $ids)
            ->where('status', 'suggested')->orderByDesc('opportunity_score')->get()->groupBy('lead_id');
        $reports = LighthouseReport::whereIn('lead_id', $ids)->latest()->get()->groupBy('lead_id');
        $audits = WebsiteAudit::whereIn('lead_id', $ids)->latest()->get()->groupBy('lead_id');

        $leads->getCollection()->transform(function ($lead) use ($profiles, $recommendations, $reports, $audits) {
            $lead->setAttribute('technology_profile', $profiles->get($lead->id));
            $lead->setAttribute('opportunity_recommendations', $recommendations->get($lead->id, collect())->values());
            $lead->setAttribute('lighthouse_report', $reports->get($lead->id, collect())->first());
            $lead->setAttribute('latest_audit', $audits->get($lead->id, collect())->first());

            return $lead;
        });

        return Inertia::render('Intelligence/Index', [
            'leads' => $leads,
            'stats' => [
                'profiles' => LeadTechnologyProfile::where('workspace_key', $workspace)->count(),
                'recommendations' => OpportunityRecommendation::where('workspace_key', $workspace)->where('status', 'suggested')->count(),
                'lighthouse_completed' => LighthouseReport::where('workspace_key', $workspace)->where('status', 'completed')->count(),
            ],
        ]);
    }

    public function run(Request $request, Lead $lead, AutoCrawlPlanner $planner)
    {
        $workspace = app(SalesWorkspace::class)->key($request);
        abort_unless(($lead->workspace_key ?? 'internal') === $workspace, 404);
        abort_unless($lead->website_url, 422, 'Lead does not have a website URL.');
        $planner->queue($lead);

        return back()->with('success', 'Crawl and intelligence pipeline queued.');
    }
}
