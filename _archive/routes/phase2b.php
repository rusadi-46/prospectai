<?php

use App\Http\Controllers\CompetitorController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('/leads/{lead}/competitors', [CompetitorController::class, 'index'])->name('leads.competitors.index');
    Route::post('/leads/{lead}/competitors', [CompetitorController::class, 'store'])->name('leads.competitors.store');
    Route::post('/leads/{lead}/competitors/benchmark', [CompetitorController::class, 'benchmark'])->name('leads.competitors.benchmark');
    Route::delete('/leads/{lead}/competitors/{competitor}', [CompetitorController::class, 'destroy'])->name('leads.competitors.destroy');
});
