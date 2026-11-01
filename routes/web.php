<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // The ProspectAI overview is the home screen; keep the named route for Fortify/starter redirects.
    Route::get('dashboard', fn () => redirect()->route('overview'))->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/prospectai.php';
