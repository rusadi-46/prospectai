<?php

namespace App\Http\Controllers\Humanize;

use App\Domain\Humanize\Services\HumanizeDraftService;
use App\Domain\Sales\Services\SalesWorkspace;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use RuntimeException;

class HumanizeController extends Controller
{
    public function __invoke(Request $request, HumanizeDraftService $service)
    {
        $input = $request->validate([
            'text' => ['required', 'string', 'max:12000'],
            'language' => ['nullable', 'string', 'max:20'],
            'audience' => ['nullable', 'string', 'max:200'],
            'goal' => ['nullable', 'string', 'max:300'],
            'voice_notes' => ['nullable', 'string', 'max:500'],
            'evidence' => ['nullable', 'array', 'max:30'],
            'evidence.*.id' => ['required_with:evidence', 'string', 'max:100'],
            'evidence.*.fact' => ['required_with:evidence', 'string', 'max:1000'],
        ]);

        try {
            return response()->json($service->humanize(
                $input,
                app(SalesWorkspace::class)->key(),
                $request->user()?->id
            ));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
