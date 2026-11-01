<?php

use App\Http\Controllers\CrmController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\OutreachController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\ProspectDashboardController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/overview', ProspectDashboardController::class)->name('overview');
    Route::resource('leads', LeadController::class)->only(['index', 'store', 'show']);
    Route::post('/leads/crawl-pending', [LeadController::class, 'crawlPending'])->name('leads.crawl-pending');
    Route::post('/leads/{lead}/crawl', [LeadController::class, 'crawl'])->name('leads.crawl');
    Route::post('/leads/{lead}/rescore', [LeadController::class, 'rescore'])->name('leads.rescore');
    Route::patch('/leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
    Route::get('/discovery', [DiscoveryController::class, 'index'])->name('discovery.index');
    Route::post('/discovery/search', [DiscoveryController::class, 'search'])->name('discovery.search');
    Route::put('/discovery/settings', [DiscoveryController::class, 'updateSettings'])->name('discovery.settings');
    Route::put('/discovery/auto-crawl/settings', [DiscoveryController::class, 'updateAutoCrawl'])->name('discovery.auto.settings');
    Route::post('/discovery/auto-crawl/run', [DiscoveryController::class, 'runAutoCrawl'])->name('discovery.auto.run');
    Route::get('/proposals', [ProposalController::class, 'index'])->name('proposals.index');
    Route::post('/leads/{lead}/proposals/generate', [ProposalController::class, 'generate'])->name('proposals.generate');
    Route::get('/proposals/{proposal}', [ProposalController::class, 'show'])->name('proposals.show');
    Route::post('/proposals/{proposal}/approve', [ProposalController::class, 'approve'])->name('proposals.approve');
    Route::get('/outreach', [OutreachController::class, 'index'])->name('outreach.index');
    Route::post('/leads/{lead}/proposals/{proposal}/email-draft', [OutreachController::class, 'draft'])->name('outreach.draft');
    Route::post('/outreach/{message}/approve', [OutreachController::class, 'approve'])->name('outreach.approve');
    Route::post('/outreach/{message}/send', [OutreachController::class, 'send'])->name('outreach.send');
    Route::get('/crm', [CrmController::class, 'index'])->name('crm.index');
    Route::get('/settings/prospectai', [SettingsController::class, 'index'])->name('settings.prospectai');
    Route::put('/settings/prospectai/ai', [SettingsController::class, 'updateAi'])->name('settings.prospectai.ai');
});

// Phase routes (internal workspace). Order follows phase dependency.
foreach (['phase2', 'phase2b', 'phase3', 'phase4', 'phase5', 'phase6', 'phase7', 'phase8', 'phase9'] as $phase) {
    require_once __DIR__.'/'.$phase.'.php';
}
