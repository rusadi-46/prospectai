<?php

namespace App\Http\Controllers\Frontend;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProspectPromptPageController extends Controller
{
    public function __invoke(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.view');
        $prompts = DB::table('prospectai_prompt_versions')->where('workspace_key', $workspace)
            ->orderBy('prompt_key')->orderByDesc('version')->get();

        return Inertia::render('ProspectAI/Prompts', [
            'prompts' => $prompts,
            'canManage' => $gate->allows($request->user()?->id, $workspace, 'prompt.manage'),
        ]);
    }
}
