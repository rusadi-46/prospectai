<?php

use App\Http\Controllers\Copilot\CampaignCopilotController;
use App\Http\Controllers\Webhooks\InboundReplyWebhookController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::post('/api/webhooks/prospectai/inbound', InboundReplyWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware(['throttle:30,1'])
    ->name('prospectai.webhooks.inbound');

Route::middleware(['web', 'auth'])->group(function () {
    Route::post('/campaigns/{campaign}/messages/{message}/generate-ai-draft', [CampaignCopilotController::class, 'generateDraft'])
        ->name('campaigns.messages.generate-ai-draft');
    Route::get('/campaigns/{campaign}/analytics', [CampaignCopilotController::class, 'analytics'])
        ->name('campaigns.analytics');
});
