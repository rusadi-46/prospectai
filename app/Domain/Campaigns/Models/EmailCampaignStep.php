<?php

namespace App\Domain\Campaigns\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailCampaignStep extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class);
    }
}
