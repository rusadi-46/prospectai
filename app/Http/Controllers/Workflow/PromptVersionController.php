<?php

namespace App\Http\Controllers\Workflow;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PromptVersionController extends Controller
{
    public function index(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.view');

        return response()->json(['data' => DB::table('prospectai_prompt_versions')
            ->where('workspace_key', $workspace)->orderBy('prompt_key')->orderByDesc('version')->get()]);
    }

    public function store(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'prompt.manage');
        $data = $request->validate([
            'prompt_key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9._-]+$/'],
            'system_prompt' => ['required', 'string', 'max:12000'],
            'metadata' => ['nullable', 'array'],
        ]);
        $version = ((int) DB::table('prospectai_prompt_versions')->where('workspace_key', $workspace)
            ->where('prompt_key', $data['prompt_key'])->max('version')) + 1;
        $id = DB::table('prospectai_prompt_versions')->insertGetId([
            'workspace_key' => $workspace,
            'prompt_key' => $data['prompt_key'],
            'version' => $version,
            'system_prompt' => $data['system_prompt'],
            'metadata' => json_encode($data['metadata'] ?? []),
            'is_active' => false,
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['id' => $id, 'version' => $version, 'is_active' => false], 201);
    }

    public function activate(Request $request, int $prompt, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'prompt.manage');
        DB::transaction(function () use ($prompt, $workspace) {
            $item = DB::table('prospectai_prompt_versions')->where('id', $prompt)
                ->where('workspace_key', $workspace)->lockForUpdate()->first();
            abort_unless($item, 404);
            DB::table('prospectai_prompt_versions')->where('workspace_key', $workspace)
                ->where('prompt_key', $item->prompt_key)->update(['is_active' => false, 'updated_at' => now()]);
            DB::table('prospectai_prompt_versions')->where('id', $prompt)->update(['is_active' => true, 'updated_at' => now()]);
        });

        return response()->json(['status' => 'active']);
    }
}
