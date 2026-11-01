<?php

use App\Http\Controllers\IntelligenceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('/intelligence', [IntelligenceController::class, 'index'])->name('intelligence.index');
    Route::post('/leads/{lead}/intelligence/run', [IntelligenceController::class, 'run'])->name('leads.intelligence.run');
});
