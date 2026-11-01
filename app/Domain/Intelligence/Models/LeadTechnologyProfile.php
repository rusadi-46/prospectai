<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadTechnologyProfile extends Model
{
    protected $guarded = [];

    protected $casts = [
        'cms' => 'array', 'frameworks' => 'array', 'analytics' => 'array',
        'hosting_signals' => 'array', 'marketing_tools' => 'array', 'evidence' => 'array',
        'detected_at' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
