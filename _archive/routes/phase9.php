<?php

use App\Http\Controllers\Frontend\ProspectApprovalPageController;
use App\Http\Controllers\Frontend\ProspectDashboardController;
use App\Http\Controllers\Frontend\ProspectGovernancePageController;
use App\Http\Controllers\Frontend\ProspectIntelligencePageController;
use App\Http\Controllers\Frontend\ProspectPromptPageController;
use App\Http\Controllers\Frontend\ProspectWorkflowPageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('app')->group(function () {
    Route::get('/', [ProspectDashboardController::class, 'index'])->name('prospectai.dashboard');
    Route::get('/intelligence', ProspectIntelligencePageController::class)->name('prospectai.intelligence');
    Route::get('/workflows', [ProspectWorkflowPageController::class, 'index'])->name('prospectai.workflows');
    Route::get('/approvals', ProspectApprovalPageController::class)->name('prospectai.approvals');
    Route::get('/governance', [ProspectGovernancePageController::class, 'index'])->name('prospectai.governance');
    Route::get('/prompts', ProspectPromptPageController::class)->name('prospectai.prompts');
});
