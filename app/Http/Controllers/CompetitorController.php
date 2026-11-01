<?php

namespace App\Http\Controllers;

use App\Domain\Intelligence\Jobs\BenchmarkLeadCompetitorsJob;
use App\Domain\Intelligence\Models\CompetitorAiInsight;
use App\Domain\Intelligence\Models\CompetitorSite;
use App\Domain\Intelligence\Services\CompetitorBenchmarkService;
use App\Domain\Leads\Models\Lead;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CompetitorController extends Controller
{
    private function workspace(Request $request): string
    {
        return app(SalesWorkspace::class)->key($request);
    }

    private function assertLeadWorkspace(Lead $lead, string $workspace): void
    {
        abort_unless(($lead->workspace_key ?? 'internal') === $workspace, 404);
    }

    public function index(Request $request, Lead $lead, CompetitorBenchmarkService $benchmark)
    {
        $this->assertLeadWorkspace($lead, $this->workspace($request));
        $sites = CompetitorSite::where('lead_id', $lead->id)->where('workspace_key', $this->workspace($request))->with(['snapshots' => fn ($q) => $q->latest()->limit(1)])->latest()->get();
        $insights = CompetitorAiInsight::where('lead_id', $lead->id)->latest()->limit(5)->get();

        return Inertia::render('Intelligence/Competitors', [
            'lead' => $lead->only(['id', 'business_name', 'website_url', 'workspace_key']),
            'competitors' => $sites,
            'benchmark' => $benchmark->build($lead),
            'insights' => $insights,
        ]);
    }

    public function store(Request $request, Lead $lead)
    {
        $this->assertLeadWorkspace($lead, $this->workspace($request));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'website_url' => ['required', 'url', 'regex:/^https?:\/\//i', 'max:2048'],
        ]);
        $host = strtolower((string) parse_url($data['website_url'], PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);
        $leadHost = strtolower(preg_replace('/^www\./', '', (string) parse_url($lead->website_url ?? '', PHP_URL_HOST)));
        if ($leadHost !== '' && $host === $leadHost) {
            throw ValidationException::withMessages(['website_url' => 'Competitor domain must differ from the lead website.']);
        }
        $exists = CompetitorSite::where('lead_id', $lead->id)->where('workspace_key', $this->workspace($request))->where('domain', $host)->exists();
        if ($exists) {
            throw ValidationException::withMessages(['website_url' => 'This competitor domain is already registered for this lead.']);
        }
        CompetitorSite::create([
            'lead_id' => $lead->id, 'workspace_key' => $this->workspace($request),
            'name' => $data['name'], 'website_url' => $data['website_url'], 'domain' => $host, 'status' => 'active',
        ]);

        return back()->with('success', 'Competitor added. Queue a benchmark to collect public website signals.');
    }

    public function benchmark(Request $request, Lead $lead)
    {
        $this->assertLeadWorkspace($lead, $this->workspace($request));
        abort_unless(CompetitorSite::where('lead_id', $lead->id)->where('status', 'active')->exists(), 422, 'Add at least one active competitor first.');
        BenchmarkLeadCompetitorsJob::dispatch($lead->id);

        return back()->with('success', 'Competitor benchmarking and contextual AI analysis queued.');
    }

    public function destroy(Request $request, Lead $lead, CompetitorSite $competitor)
    {
        $this->assertLeadWorkspace($lead, $this->workspace($request));
        abort_unless($competitor->lead_id === $lead->id && ($competitor->workspace_key ?? 'internal') === $this->workspace($request), 404);
        $competitor->delete();

        return back()->with('success', 'Competitor removed.');
    }
}
