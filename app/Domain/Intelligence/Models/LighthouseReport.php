<?php

namespace App\Domain\Intelligence\Models;

use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LighthouseReport extends Model
{
    protected $guarded = [];

    protected $casts = ['scores' => 'array', 'metrics' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
