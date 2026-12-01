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

    /** Hasil yang membuktikan nomor terdaftar atau tidak; status lain tidak mengubah kesimpulan sebelumnya. */
    public const CONCLUSIVE = ['sent', 'no_wa'];

    public const INVALID_REASON = 'Nomor tidak valid: tidak terdaftar di WhatsApp';

    protected $table = 'wa_messages';

    protected $guarded = [];

    protected $casts = ['scheduled_at' => 'datetime', 'claimed_at' => 'datetime', 'sent_at' => 'datetime'];

    /**
     * Nomor yang hasil pasti terakhirnya "tidak terdaftar". Mengonfirmasi "terkirim" di Riwayat membatalkan vonis.
     *
     * @param  list<string>  $phones
     * @return list<string>
     */
    public static function invalidPhones(array $phones): array
    {
        return self::whereIn('phone', $phones)->whereIn('status', self::CONCLUSIVE)->orderByDesc('id')
            ->get(['phone', 'status'])->unique('phone')->where('status', 'no_wa')->pluck('phone')->values()->all();
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }
}
