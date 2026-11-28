<?php

namespace App\Domain\Proposals\Models;

use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Proposal extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'content' => 'array',
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'accepted_at' => 'datetime',
        'rejected_at' => 'datetime',
        'valid_until' => 'date',
        'shared_at' => 'datetime',
        'first_viewed_at' => 'datetime',
        'last_viewed_at' => 'datetime',
        'client_responded_at' => 'datetime',
    ];

    // share_token is only shown on the internal proposal page (as the full link), never in lists.
    protected $hidden = ['attachment_path', 'share_token'];

    protected $appends = ['has_attachment'];

    public function getHasAttachmentAttribute(): bool
    {
        return ! empty($this->attachment_path);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProposalItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ProposalEvent::class);
    }

    public function shareUrl(): ?string
    {
        return $this->share_token ? route('proposals.public', $this->share_token) : null;
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
