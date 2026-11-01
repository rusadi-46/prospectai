<?php

namespace App\Domain\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitorSnapshot extends Model
{
    protected $guarded = [];

    protected $casts = [
        'signals' => 'array', 'technology_signals' => 'array', 'captured_at' => 'datetime',
    ];

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(CompetitorSite::class, 'competitor_site_id');
    }
}
