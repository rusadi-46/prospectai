<?php

namespace App\Http\Controllers\Intelligence;

use App\Domain\Guardrails\Services\AiSkillRunner;
use App\Domain\Sales\Services\SalesWorkspace;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use RuntimeException;

class AiSkillController extends Controller
{
    public function index()
    {
        return response()->json([
            'skills' => collect(config('prospectai-skills.skills'))->map(fn ($skill, $key) => [
                'key' => $key,
                'label' => $skill['label'],
                'purpose' => $skill['purpose'],
                'required_inputs' => $skill['required'],
            ])->values(),
            'policy' => [
                'no_autonomous_actions' => true,
                'human_review_required' => true,
                'tools_enabled' => false,
            ],
        ]);
    }

    public function run(Request $request, string $skill, AiSkillRunner $runner)
    {
        $payload = $request->validate(['input' => ['required', 'array']]);

        try {
            $result = $runner->run(
                $skill,
                $payload['input'],
                app(SalesWorkspace::class)->key(),
                $request->user()?->id
            );

            return response()->json($result, ($result['status'] ?? '') === 'blocked' ? 422 : 200);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
