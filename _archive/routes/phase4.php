<?php

use App\Http\Controllers\CampaignController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('campaigns')->name('campaigns.')->group(function () {
    Route::get('/', [CampaignController::class, 'index'])->name('index');
    Route::post('/', [CampaignController::class, 'store'])->name('store');
    Route::get('/{campaign}', [CampaignController::class, 'show'])->name('show');
    Route::post('/{campaign}/recipients', [CampaignController::class, 'addRecipients'])->name('recipients.store');
    Route::post('/{campaign}/messages/{message}/approve', [CampaignController::class, 'approve'])->name('messages.approve');
    Route::post('/{campaign}/messages/{message}/reject', [CampaignController::class, 'reject'])->name('messages.reject');
    Route::post('/{campaign}/recipients/{recipient}/next-draft', [CampaignController::class, 'nextDraft'])->name('recipients.next-draft');
    Route::post('/{campaign}/replies', [CampaignController::class, 'logReply'])->name('replies.store');
    Route::post('/{campaign}/pause', [CampaignController::class, 'pause'])->name('pause');
    Route::post('/{campaign}/resume', [CampaignController::class, 'resume'])->name('resume');
    Route::delete('/{campaign}', [CampaignController::class, 'destroy'])->name('destroy');
});
