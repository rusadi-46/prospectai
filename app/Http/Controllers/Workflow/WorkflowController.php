<?php

namespace App\Http\Controllers\Workflow;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Domain\Workflow\Services\WorkflowRunner;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkflowController extends Controller
{
    public function index(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.view');

        return response()->json(['data' => DB::table('prospectai_workflows')
            ->where('workspace_key', $workspace)->latest()->get()]);
    }

    public function store(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'steps' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.skill_key' => ['required', 'string', Rule::in(array_keys(config('prospectai-skills.skills')))],
            'steps.*.provider_candidates' => ['nullable', 'array', 'max:3'],
            'steps.*.provider_candidates.*' => ['string', Rule::in(['openai-compatible'])],
        ]);

        $id = DB::transaction(function () use ($data, $workspace, $request) {
            $id = DB::table('prospectai_workflows')->insertGetId([
                'workspace_key' => $workspace,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'status' => 'draft',
                'created_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach ($data['steps'] as $position => $step) {
                DB::table('prospectai_workflow_steps')->insert([
                    'workflow_id' => $id,
                    'position' => $position + 1,
                    'skill_key' => $step['skill_key'],
                    'provider_candidates' => json_encode($step['provider_candidates'] ?? ['openai-compatible']),
                    'requires_approval' => true,
                    'enabled' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $id;
        });

        return response()->json(['id' => $id, 'status' => 'draft'], 201);
    }

    public function show(Request $request, int $workflow, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.view');
        $item = DB::table('prospectai_workflows')->where('id', $workflow)->where('workspace_key', $workspace)->first();
        abort_unless($item, 404);
        $item->steps = DB::table('prospectai_workflow_steps')->where('workflow_id', $workflow)->orderBy('position')->get();

        return response()->json($item);
    }

    public function update(Request $request, int $workflow, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.manage');
        $item = DB::table('prospectai_workflows')->where('id', $workflow)->where('workspace_key', $workspace)->first();
        abort_unless($item, 404);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'paused'])],
        ]);
        DB::table('prospectai_workflows')->where('id', $workflow)->update($data + ['updated_at' => now()]);

        return response()->json(['status' => 'updated']);
    }

    public function run(Request $request, int $workflow, PermissionGate $gate, WorkflowRunner $runner)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.execute');
        $data = $request->validate(['input' => ['required', 'array']]);

        return response()->json($runner->run($workflow, $workspace, $request->user()->id, $data['input']), 202);
    }
}
