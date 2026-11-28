<?php

namespace App\Http\Controllers\Frontend;

use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProspectWorkflowPageController extends Controller
{
    public function index(Request $request, PermissionGate $gate)
    {
        $workspace = app(SalesWorkspace::class)->key();
        $gate->authorize($request->user()?->id, $workspace, 'workflow.view');
        $workflows = DB::table('prospectai_workflows')->where('workspace_key', $workspace)->latest()->get();
        $skills = collect(config('prospectai-skills.skills'))->map(fn ($skill, $key) => [
            'key' => $key, 'label' => $skill['label'], 'purpose' => $skill['purpose'],
        ])->values();

        return Inertia::render('ProspectAI/Workflows', [
            'workflows' => $workflows,
            'skills' => $skills,
            'canManage' => $gate->allows($request->user()?->id, $workspace, 'workflow.manage'),
            'canExecute' => $gate->allows($request->user()?->id, $workspace, 'workflow.execute'),
        ]);
    }
}
