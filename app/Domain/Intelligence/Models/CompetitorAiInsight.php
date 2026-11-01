<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitorAiInsight extends Model
{
    protected $guarded = [];

    protected $casts = [
        'benchmark_summary' => 'array',
        'ai_analysis' => 'array',
        'recommendations' => 'array',
        'completed_at' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
