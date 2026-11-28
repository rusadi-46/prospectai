<?php

namespace App\Http\Controllers;

use App\Domain\Leads\Models\Lead;
use App\Domain\Sales\Models\SalesDeal;
use App\Domain\Sales\Models\SalesTask;
use App\Domain\Sales\Services\DealForecastService;
use App\Domain\Sales\Services\SalesWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SalesPipelineController extends Controller
{
    public function index(Request $request, SalesWorkspace $workspace, DealForecastService $forecast)
    {
        $key = $workspace->key($request);
        $deals = SalesDeal::with('lead:id,business_name,website_url,city,lead_score')
            ->where('workspace_key', $key)->latest()->get();

        $stages = config('prospectai-sales.stages');
        $board = collect($stages)->map(fn ($label, $stage) => [
            'key' => $stage,
            'label' => $label,
            'deals' => $deals->where('stage', $stage)->values(),
        ])->values();

        return Inertia::render('Sales/Pipeline', [
            'stages' => $board,
            'forecast' => $forecast->summarize($deals),
            'availableLeads' => Lead::where('workspace_key', $key)
                ->whereDoesntHave('proposals', fn ($q) => $q->where('status', 'accepted'))
                ->orderBy('business_name')->limit(200)->get(['id', 'business_name', 'website_url']),
            'currency' => config('prospectai-sales.default_currency', 'IDR'),
        ]);
    }

    public function store(Request $request, SalesWorkspace $workspace)
    {
        $key = $workspace->key($request);
        $data = $request->validate([
            'lead_id' => ['required', 'integer', Rule::exists('leads', 'id')->where('workspace_key', $key)],
            'title' => ['nullable', 'string', 'max:180'],
            'deal_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'expected_close_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $lead = Lead::where('workspace_key', $key)->findOrFail($data['lead_id']);
        $deal = SalesDeal::firstOrCreate(
            ['lead_id' => $lead->id, 'workspace_key' => $key],
            [
                'title' => $data['title'] ?? 'Opportunity — '.$lead->business_name,
                'stage' => 'qualified',
                'deal_value' => $data['deal_value'] ?? 0,
                'currency' => config('prospectai-sales.default_currency', 'IDR'),
                'probability' => 10,
                'expected_close_date' => $data['expected_close_date'] ?? null,
                'owner_id' => $request->user()->id,
            ]
        );

        return back()->with('success', $deal->wasRecentlyCreated ? 'Deal added to pipeline.' : 'This lead already has a deal.');
    }

    public function update(Request $request, SalesWorkspace $workspace, SalesDeal $deal)
    {
        abort_unless($deal->workspace_key === $workspace->key($request), 404);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'deal_value' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999999'],
            'probability' => ['sometimes', 'required', 'integer', 'between:0,100'],
            'expected_close_date' => ['nullable', 'date'],
            'lost_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $deal->update($data);

        return back()->with('success', 'Deal updated.');
    }

    public function destroy(Request $request, SalesWorkspace $workspace, SalesDeal $deal)
    {
        abort_unless($deal->workspace_key === $workspace->key($request), 404);
        $deal->delete(); // related tasks keep working: their deal_id is nulled by the foreign key

        return back()->with('success', 'Deal dihapus.');
    }

    public function move(Request $request, SalesWorkspace $workspace, SalesDeal $deal)
    {
        abort_unless($deal->workspace_key === $workspace->key($request), 404);
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(config('prospectai-sales.stages')))],
            'lost_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $probability = config('prospectai-sales.probability_by_stage.'.$data['stage'], 0);
        $deal->update([
            'stage' => $data['stage'],
            'probability' => $probability,
            'lost_reason' => $data['stage'] === 'lost' ? ($data['lost_reason'] ?? $deal->lost_reason) : null,
        ]);

        DB::table('crm_activities')->insert([
            'lead_id' => $deal->lead_id,
            'user_id' => $request->user()->id,
            'type' => 'deal_stage_changed',
            'title' => 'Deal moved to '.config('prospectai-sales.stages.'.$data['stage']),
            'description' => 'Pipeline stage updated to '.$data['stage'].'.',
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Pipeline stage updated.');
    }

    public function activity(Request $request, SalesWorkspace $workspace, Lead $lead)
    {
        abort_unless(($lead->workspace_key ?? 'internal') === $workspace->key($request), 404);
        $data = $request->validate([
            'type' => ['required', Rule::in(['call', 'meeting', 'email_note', 'note', 'follow_up'])],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'occurred_at' => ['nullable', 'date'],
        ]);

        $lead->activities()->create([
            ...$data,
            'user_id' => $request->user()->id,
            'occurred_at' => $data['occurred_at'] ?? now(),
        ]);

        return back()->with('success', 'Sales activity logged.');
    }

    public function task(Request $request, SalesWorkspace $workspace, Lead $lead)
    {
        abort_unless(($lead->workspace_key ?? 'internal') === $workspace->key($request), 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:3000'],
            'due_at' => ['nullable', 'date'],
            'type' => ['nullable', Rule::in(['follow_up', 'call', 'meeting', 'task'])],
        ]);

        SalesTask::create([
            'lead_id' => $lead->id,
            'workspace_key' => $workspace->key($request),
            'assigned_to' => $request->user()->id,
            'type' => $data['type'] ?? 'follow_up',
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'due_at' => $data['due_at'] ?? null,
        ]);

        return back()->with('success', 'Follow-up task created.');
    }

    /** Tick off a follow-up (Overview "Follow-up hari ini"). */
    public function completeTask(Request $request, SalesWorkspace $workspace, SalesTask $task)
    {
        abort_unless(($task->workspace_key ?? 'internal') === $workspace->key($request), 404);
        $task->update(['status' => 'done', 'completed_at' => now()]);

        return back()->with('success', 'Follow-up ditandai selesai.');
    }
}
