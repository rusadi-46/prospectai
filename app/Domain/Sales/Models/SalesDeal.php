<?php

namespace App\Domain\Sales\Models;

use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesDeal extends Model
{
    protected $guarded = [];

    protected $casts = ['expected_close_date' => 'date', 'metadata' => 'array'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(SalesTask::class, 'deal_id');
    }
}
