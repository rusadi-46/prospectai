<?php

use App\Http\Controllers\Governance\GovernanceController;
use App\Http\Controllers\Humanize\HumanizeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::post('/ai/skills/humanize/run', HumanizeController::class)
        ->middleware('throttle:10,1')
        ->name('ai.skills.humanize');

    Route::get('/governance/overview', [GovernanceController::class, 'overview'])->name('governance.overview');
    Route::get('/governance/events', [GovernanceController::class, 'events'])->name('governance.events');
    Route::get('/governance/usage', [GovernanceController::class, 'usage'])->name('governance.usage');
    Route::post('/governance/red-team/run', [GovernanceController::class, 'redTeam'])
        ->middleware('throttle:5,1')
        ->name('governance.red-team');
});
