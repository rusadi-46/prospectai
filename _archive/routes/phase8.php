<?php

use App\Http\Controllers\Workflow\PromptVersionController;
use App\Http\Controllers\Workflow\WorkflowApprovalController;
use App\Http\Controllers\Workflow\WorkflowController;
use App\Http\Controllers\Workflow\WorkspaceBudgetController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/workflows', [WorkflowController::class, 'index']);
    Route::post('/workflows', [WorkflowController::class, 'store']);
    Route::get('/workflows/{workflow}', [WorkflowController::class, 'show']);
    Route::put('/workflows/{workflow}', [WorkflowController::class, 'update']);
    Route::post('/workflows/{workflow}/run', [WorkflowController::class, 'run'])->middleware('throttle:10,1');

    Route::get('/workflow-approvals', [WorkflowApprovalController::class, 'index']);
    Route::post('/workflow-approvals/{approval}/decision', [WorkflowApprovalController::class, 'decide']);

    Route::get('/ai-prompts', [PromptVersionController::class, 'index']);
    Route::post('/ai-prompts', [PromptVersionController::class, 'store']);
    Route::post('/ai-prompts/{prompt}/activate', [PromptVersionController::class, 'activate']);

    Route::get('/governance/budget', [WorkspaceBudgetController::class, 'show']);
    Route::put('/governance/budget', [WorkspaceBudgetController::class, 'update']);
});
