<?php

namespace App\Domain\Outreach\Models;

use App\Domain\Campaigns\Models\EmailCampaign;
use App\Domain\Campaigns\Models\EmailCampaignRecipient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutreachMessage extends Model
{
    protected $guarded = [];

    protected $casts = [
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'sending_at' => 'datetime',
        'rejected_at' => 'datetime',
        'provider_metadata' => 'array',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class, 'campaign_id');
    }

    public function campaignRecipient(): BelongsTo
    {
        return $this->belongsTo(EmailCampaignRecipient::class, 'campaign_recipient_id');
    }
}
