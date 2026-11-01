<?php

namespace App\Domain\Campaigns\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailCampaign extends Model
{
    protected $guarded = [];

    protected $casts = ['started_at' => 'datetime', 'paused_at' => 'datetime'];

    public function steps(): HasMany
    {
        return $this->hasMany(EmailCampaignStep::class, 'campaign_id')->orderBy('step_number');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(EmailCampaignRecipient::class, 'campaign_id');
    }
}
