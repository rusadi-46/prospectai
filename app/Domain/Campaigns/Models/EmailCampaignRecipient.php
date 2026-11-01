<?php

namespace App\Domain\Campaigns\Models;

use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailCampaignRecipient extends Model
{
    protected $guarded = [];

    protected $casts = ['last_sent_at' => 'datetime', 'replied_at' => 'datetime', 'opted_out_at' => 'datetime'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EmailCampaign::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(EmailCampaignReply::class, 'recipient_id');
    }
}
