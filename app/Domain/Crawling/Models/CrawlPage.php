<?php

namespace App\Domain\Crawling\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrawlPage extends Model
{
    protected $guarded = [];

    protected $casts = [
        'headings' => 'array', 'links' => 'array', 'images' => 'array',
        'structured_data' => 'array', 'technology_signals' => 'array',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(CrawlRun::class, 'crawl_run_id');
    }
}
