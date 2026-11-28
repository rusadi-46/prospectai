<?php

use App\Http\Controllers\SalesPipelineController;
use App\Http\Controllers\SalesProposalController;
use App\Http\Controllers\ServiceCatalogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('sales')->name('sales.')->group(function () {
    Route::get('/pipeline', [SalesPipelineController::class, 'index'])->name('pipeline');
    Route::post('/deals', [SalesPipelineController::class, 'store'])->name('deals.store');
    Route::patch('/deals/{deal}', [SalesPipelineController::class, 'update'])->name('deals.update');
    Route::patch('/deals/{deal}/stage', [SalesPipelineController::class, 'move'])->name('deals.move');
    Route::delete('/deals/{deal}', [SalesPipelineController::class, 'destroy'])->name('deals.destroy');

    Route::get('/services', [ServiceCatalogController::class, 'index'])->name('services.index');
    Route::post('/services', [ServiceCatalogController::class, 'store'])->name('services.store');
    Route::patch('/services/{service}', [ServiceCatalogController::class, 'update'])->name('services.update');
    Route::delete('/services/{service}', [ServiceCatalogController::class, 'destroy'])->name('services.destroy');

    Route::get('/proposals/create', [SalesProposalController::class, 'create'])->name('proposals.create');
    Route::post('/proposals', [SalesProposalController::class, 'store'])->name('proposals.store');
    Route::get('/proposals/{proposal}/print', [SalesProposalController::class, 'print'])->name('proposals.print');
    Route::post('/proposals/{proposal}/status', [SalesProposalController::class, 'status'])->name('proposals.status');

    Route::post('/leads/{lead}/activities', [SalesPipelineController::class, 'activity'])->name('leads.activities.store');
    Route::post('/leads/{lead}/tasks', [SalesPipelineController::class, 'task'])->name('leads.tasks.store');
});
