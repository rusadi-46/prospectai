<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Safe storage mode: expire Google-sourced contact fields daily (needs `php artisan schedule:work` or a cron entry).
Schedule::command('prospectai:purge-google-data')->daily();

// Automatic audit of the highest-potential leads (only does anything when enabled in Discover).
Schedule::command('prospectai:auto-crawl')->hourly()->withoutOverlapping();
