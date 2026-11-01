<?php

namespace App\Http\Controllers;

use App\Domain\AI\Services\AiGate;
use App\Domain\AI\Services\AiSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingsController extends Controller
{
    public function index(AiSettings $ai, AiGate $gate)
    {
        return Inertia::render('ProspectAI/Settings', [
            'defaultProvider' => config('prospectai.ai.default_provider'),
            'integrations' => [
                'google_places' => filled(config('prospectai.google_places.key')),
                'claude' => filled(config('prospectai.claude.key')),
                'openai' => filled(config('prospectai.openai.key')),
                'opencode' => filled(config('prospectai.opencode.key')),
                'mail' => config('mail.default') !== 'log',
            ],
            'ai' => ['settings' => $ai->all(), 'usage' => $gate->status()],
        ]);
    }

    public function updateAi(Request $request, AiSettings $ai)
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'monthly_token_cap' => 'required|integer|min:0|max:50000000',
            'max_output_tokens' => 'required|integer|min:100|max:4000',
            'max_input_chars' => 'required|integer|min:1000|max:30000',
            'cache_days' => 'required|integer|min:1|max:365',
        ]);
        $ai->save($data);

        return back()->with('success', 'Pengaturan AI disimpan.');
    }
}
