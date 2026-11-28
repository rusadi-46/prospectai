<?php

use App\Http\Controllers\Intelligence\AiSkillController;
use App\Http\Controllers\Intelligence\LeadIntelligenceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/intelligence/leads', [LeadIntelligenceController::class, 'index'])
        ->name('intelligence.leads');
    Route::post('/intelligence/leads/{lead}/refresh', [LeadIntelligenceController::class, 'refresh'])
        ->name('intelligence.leads.refresh');
    Route::get('/intelligence/funnel', [LeadIntelligenceController::class, 'funnel'])
        ->name('intelligence.funnel');

    Route::get('/ai/skills', [AiSkillController::class, 'index'])->name('ai.skills.index');
    Route::post('/ai/skills/{skill}/run', [AiSkillController::class, 'run'])
        // Phase 7 owns /ai/skills/humanize/run; without this constraint {skill} would shadow it.
        ->where('skill', '^(?!humanize$)[A-Za-z0-9_-]+$')
        ->middleware('throttle:10,1')
        ->name('ai.skills.run');
});
