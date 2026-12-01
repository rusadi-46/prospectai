<?php

namespace App\Domain\WhatsApp\Models;

use App\Domain\Leads\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaMessage extends Model
{
    /** opened = tautan manual sudah dibuka; unverified = pengiriman otomatis tanpa hasil pasti. Keduanya menunggu konfirmasi. */
    public const STATUSES = ['queued', 'sending', 'opened', 'unverified', 'sent', 'failed', 'no_wa', 'cancelled'];

    /** Masih di antrean: nomor ini tidak boleh dikirimi lagi, berapa pun umur pesannya. */
    public const PENDING = ['queued', 'sending'];

    /** Dianggap sudah menghubungi selama masa jeda. */
    public const CONTACTED = ['opened', 'unverified', 'sent'];

    /** Status yang boleh ditetapkan pengguna, dan status asal yang boleh diubahnya. */
    public const CONFIRMABLE = ['sent', 'failed', 'no_wa'];

    public const CONFIRMABLE_FROM = ['opened', 'unverified', 'sent', 'failed', 'no_wa'];

    protected $table = 'wa_messages';

    protected $guarded = [];

    protected $casts = ['scheduled_at' => 'datetime', 'claimed_at' => 'datetime', 'sent_at' => 'datetime'];

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }
}
