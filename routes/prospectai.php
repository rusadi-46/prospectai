<?php

/*
 * All ProspectAI routes in one place, grouped by the steps of the flow:
 * find businesses → audit their websites → score → proposal → contact → close.
 * (Previously split over routes/phase2…phase9.php; the unused phases are in _archive/.)
 */

use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CompetitorController;
use App\Http\Controllers\Copilot\CampaignCopilotController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\FreeAuditController;
use App\Http\Controllers\JobMonitorController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\OutreachController;
use App\Http\Controllers\ProposalController;
use App\Http\Controllers\ProspectDashboardController;
use App\Http\Controllers\PublicProposalController;
use App\Http\Controllers\SalesPipelineController;
use App\Http\Controllers\SalesProposalController;
use App\Http\Controllers\ServiceCatalogController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\Webhooks\InboundReplyWebhookController;
use App\Http\Controllers\WhatsApp\WaBrowserApiController;
use App\Http\Controllers\WhatsApp\WaImageController;
use App\Http\Controllers\WhatsApp\WaOutreachController;
use App\Http\Controllers\WhatsApp\WaSettingsController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/overview', ProspectDashboardController::class)->name('overview');

    // 1. Find businesses: Claude (auto), pasted URLs, or Google Places.
    Route::get('/discovery', [DiscoveryController::class, 'index'])->name('discovery.index');
    Route::post('/discovery/search', [DiscoveryController::class, 'search'])->middleware('throttle:discovery')->name('discovery.search');
    Route::put('/discovery/settings', [DiscoveryController::class, 'updateSettings'])->name('discovery.settings');
    Route::put('/discovery/auto-crawl/settings', [DiscoveryController::class, 'updateAutoCrawl'])->name('discovery.auto.settings');
    Route::post('/discovery/auto-crawl/run', [DiscoveryController::class, 'runAutoCrawl'])->middleware('throttle:crawl')->name('discovery.auto.run');

    // 2. Leads: crawl & audit, score, status, competitor benchmark.
    Route::resource('leads', LeadController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::post('/leads/crawl-pending', [LeadController::class, 'crawlPending'])->middleware('throttle:crawl')->name('leads.crawl-pending');
    Route::post('/leads/{lead}/crawl', [LeadController::class, 'crawl'])->middleware('throttle:crawl')->name('leads.crawl');
    Route::post('/leads/{lead}/rescore', [LeadController::class, 'rescore'])->name('leads.rescore');
    Route::patch('/leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
    Route::get('/leads/{lead}/competitors', [CompetitorController::class, 'index'])->name('leads.competitors.index');
    Route::post('/leads/{lead}/competitors', [CompetitorController::class, 'store'])->name('leads.competitors.store');
    Route::post('/leads/{lead}/competitors/benchmark', [CompetitorController::class, 'benchmark'])->name('leads.competitors.benchmark');
    Route::delete('/leads/{lead}/competitors/{competitor}', [CompetitorController::class, 'destroy'])->name('leads.competitors.destroy');

    // 3. Proposals: AI letter or template from the audit, manual builder, or an uploaded file.
    Route::get('/proposals', [ProposalController::class, 'index'])->name('proposals.index');
    Route::post('/leads/{lead}/proposals/generate', [ProposalController::class, 'generate'])->name('proposals.generate');
    Route::post('/proposals/upload', [ProposalController::class, 'storeUpload'])->middleware('throttle:upload')->name('proposals.upload');
    Route::get('/proposals/{proposal}', [ProposalController::class, 'show'])->name('proposals.show');
    Route::get('/proposals/{proposal}/edit', [ProposalController::class, 'edit'])->name('proposals.edit');
    Route::put('/proposals/{proposal}', [ProposalController::class, 'update'])->name('proposals.update');
    Route::delete('/proposals/{proposal}', [ProposalController::class, 'destroy'])->name('proposals.destroy');
    Route::post('/proposals/{proposal}/template', [ProposalController::class, 'applyTemplate'])->name('proposals.template');
    Route::post('/proposals/{proposal}/ai-rewrite', [ProposalController::class, 'aiRewrite'])->middleware('throttle:10,1')->name('proposals.ai-rewrite');
    Route::post('/proposals/{proposal}/ai-review', [ProposalController::class, 'aiReview'])->middleware('throttle:10,1')->name('proposals.ai-review');
    Route::post('/proposals/{proposal}/share', [ProposalController::class, 'share'])->name('proposals.share');
    Route::post('/proposals/{proposal}/approve', [ProposalController::class, 'approve'])->name('proposals.approve');
    Route::post('/proposals/{proposal}/reopen', [ProposalController::class, 'reopen'])->name('proposals.reopen');
    Route::post('/proposals/{proposal}/attachment', [ProposalController::class, 'attachment'])->middleware('throttle:upload')->name('proposals.attachment');
    Route::delete('/proposals/{proposal}/attachment', [ProposalController::class, 'removeAttachment'])->name('proposals.attachment.remove');
    Route::get('/proposals/{proposal}/download', [ProposalController::class, 'download'])->name('proposals.download');

    // 4. Contact: one email per proposal (Outreach) or a sequence to many leads (Campaigns).
    Route::get('/outreach', [OutreachController::class, 'index'])->name('outreach.index');
    Route::post('/leads/{lead}/proposals/{proposal}/email-draft', [OutreachController::class, 'draft'])->name('outreach.draft');
    Route::put('/outreach/{message}', [OutreachController::class, 'update'])->name('outreach.update');
    Route::delete('/outreach/{message}', [OutreachController::class, 'destroy'])->name('outreach.destroy');
    Route::post('/outreach/{message}/approve', [OutreachController::class, 'approve'])->name('outreach.approve');
    Route::post('/outreach/{message}/unapprove', [OutreachController::class, 'unapprove'])->name('outreach.unapprove');
    Route::post('/outreach/{message}/send', [OutreachController::class, 'send'])->name('outreach.send');

    Route::prefix('campaigns')->name('campaigns.')->group(function () {
        Route::get('/', [CampaignController::class, 'index'])->name('index');
        Route::post('/', [CampaignController::class, 'store'])->name('store');
        Route::get('/{campaign}', [CampaignController::class, 'show'])->name('show');
        Route::get('/{campaign}/analytics', [CampaignCopilotController::class, 'analytics'])->name('analytics');
        Route::post('/{campaign}/recipients', [CampaignController::class, 'addRecipients'])->name('recipients.store');
        Route::post('/{campaign}/messages/{message}/approve', [CampaignController::class, 'approve'])->name('messages.approve');
        Route::post('/{campaign}/messages/{message}/reject', [CampaignController::class, 'reject'])->name('messages.reject');
        Route::post('/{campaign}/messages/{message}/generate-ai-draft', [CampaignCopilotController::class, 'generateDraft'])->name('messages.generate-ai-draft');
        Route::post('/{campaign}/recipients/{recipient}/next-draft', [CampaignController::class, 'nextDraft'])->name('recipients.next-draft');
        Route::post('/{campaign}/replies', [CampaignController::class, 'logReply'])->name('replies.store');
        Route::post('/{campaign}/pause', [CampaignController::class, 'pause'])->name('pause');
        Route::post('/{campaign}/resume', [CampaignController::class, 'resume'])->name('resume');
        Route::delete('/{campaign}', [CampaignController::class, 'destroy'])->name('destroy');
    });

    // WhatsApp outreach: one lead or many, with templates, history, and the do-not-contact list.
    Route::prefix('whatsapp')->name('whatsapp.')->group(function () {
        Route::get('/', [WaOutreachController::class, 'index'])->name('index');
        Route::post('/messages', [WaOutreachController::class, 'store'])->middleware('throttle:whatsapp')->name('messages.store');
        Route::post('/bulk', [WaOutreachController::class, 'bulk'])->middleware('throttle:whatsapp')->name('bulk');
        Route::patch('/messages/{waMessage}', [WaOutreachController::class, 'status'])->name('messages.status');
        Route::post('/messages/{waMessage}/retry', [WaOutreachController::class, 'retry'])->middleware('throttle:whatsapp')->name('messages.retry');
        Route::delete('/queue', [WaOutreachController::class, 'cancelQueued'])->name('queue.cancel');
        Route::get('/history', [WaOutreachController::class, 'history'])->name('history');
        Route::post('/suppressions', [WaOutreachController::class, 'suppress'])->name('suppressions.store');
        Route::delete('/suppressions/{suppression}', [WaOutreachController::class, 'unsuppress'])->name('suppressions.destroy');
        Route::put('/templates/{key}', [WaOutreachController::class, 'saveTemplate'])->name('templates.update');
        Route::delete('/templates/{key}', [WaOutreachController::class, 'resetTemplate'])->name('templates.reset');
        Route::post('/templates/{key}/image', [WaImageController::class, 'store'])->middleware('throttle:upload')->name('templates.image.store');
        Route::delete('/templates/{key}/image', [WaImageController::class, 'destroy'])->name('templates.image.destroy');
        Route::get('/settings', [WaSettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [WaSettingsController::class, 'update'])->name('settings.update');
        Route::post('/settings/test', [WaSettingsController::class, 'test'])->middleware('throttle:whatsapp')->name('settings.test');
        Route::post('/settings/browser-token', [WaSettingsController::class, 'regenerateToken'])->name('settings.token');
        Route::get('/extension/{browser}', [WaSettingsController::class, 'extension'])->name('extension');
    });

    // 5. Close: deal pipeline, price catalogue, proposal print view and status.
    Route::prefix('sales')->name('sales.')->group(function () {
        Route::get('/pipeline', [SalesPipelineController::class, 'index'])->name('pipeline');
        Route::post('/deals', [SalesPipelineController::class, 'store'])->name('deals.store');
        Route::patch('/deals/{deal}', [SalesPipelineController::class, 'update'])->name('deals.update');
        Route::patch('/deals/{deal}/stage', [SalesPipelineController::class, 'move'])->name('deals.move');
        Route::delete('/deals/{deal}', [SalesPipelineController::class, 'destroy'])->name('deals.destroy');

        Route::get('/services', [ServiceCatalogController::class, 'index'])->name('services.index');
        Route::post('/services', [ServiceCatalogController::class, 'store'])->name('services.store');
        Route::patch('/services/{service}', [ServiceCatalogController::class, 'update'])->name('services.update');
        Route::delete('/services/{service}', [ServiceCatalogController::class, 'destroy'])->name('services.destroy');

        Route::get('/proposals/{proposal}/print', [SalesProposalController::class, 'print'])->name('proposals.print');
        Route::post('/proposals/{proposal}/status', [SalesProposalController::class, 'status'])->name('proposals.status');

        Route::post('/leads/{lead}/activities', [SalesPipelineController::class, 'activity'])->name('leads.activities.store');
        Route::post('/leads/{lead}/tasks', [SalesPipelineController::class, 'task'])->name('leads.tasks.store');
        Route::patch('/tasks/{task}/done', [SalesPipelineController::class, 'completeTask'])->name('tasks.done');
    });

    // System
    Route::get('/queue', [JobMonitorController::class, 'index'])->name('queue.index');
    Route::post('/queue/failed/retry-all', [JobMonitorController::class, 'retryAll'])->middleware('throttle:crawl')->name('queue.retry-all');
    Route::post('/queue/failed/{uuid}/retry', [JobMonitorController::class, 'retry'])->middleware('throttle:crawl')->name('queue.retry');
    Route::delete('/queue/failed/{uuid}', [JobMonitorController::class, 'forget'])->name('queue.forget');
    Route::get('/settings/prospectai', [SettingsController::class, 'index'])->name('settings.prospectai');
    Route::put('/settings/prospectai/ai', [SettingsController::class, 'updateAi'])->name('settings.prospectai.ai');
    Route::put('/settings/prospectai/company', [SettingsController::class, 'updateCompany'])->name('settings.prospectai.company');
});

// Public, no login: the client's online proposal, and the free website audit form that turns visitors into leads.
Route::get('/p/{token}', [PublicProposalController::class, 'show'])->middleware('throttle:60,1')->name('proposals.public');
Route::post('/p/{token}/respond', [PublicProposalController::class, 'respond'])->middleware('throttle:6,1')->name('proposals.public.respond');
Route::get('/audit-gratis', [FreeAuditController::class, 'form'])->name('free-audit.form');
Route::post('/audit-gratis', [FreeAuditController::class, 'submit'])->middleware('throttle:free-audit')->name('free-audit.submit');
Route::get('/audit-gratis/{token}', [FreeAuditController::class, 'result'])->middleware('throttle:60,1')->name('free-audit.result');

// Inbound reply webhook for Campaigns (signed with PROSPECTAI_INBOUND_WEBHOOK_SECRET; no session, no CSRF).
Route::post('/api/webhooks/prospectai/inbound', InboundReplyWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware(['throttle:30,1'])
    ->name('prospectai.webhooks.inbound');

// WhatsApp browser extension (authenticated by the X-WA-Token header; no session, cookies, or CSRF).
Route::prefix('api/wa-browser')->name('api.wa-browser.')->withoutMiddleware(['web'])->middleware('throttle:60,1')->group(function () {
    Route::get('/next', [WaBrowserApiController::class, 'next'])->name('next');
    Route::post('/result', [WaBrowserApiController::class, 'result'])->name('result');
});

// WhatsApp template images: no login (gateways and the extension download them), signed expiring links only.
Route::get('/api/wa-media/{file}', [WaImageController::class, 'show'])
    ->where('file', '[A-Za-z0-9]{40}\.(jpg|jpeg|png|webp)')
    ->withoutMiddleware(['web'])
    ->middleware(['signed:relative', 'throttle:120,1'])
    ->name('api.wa-media');
