<?php

namespace App\Domain\WhatsApp\Services;

use App\Domain\CRM\Models\CrmActivity;
use App\Domain\Leads\Models\Lead;
use App\Domain\WhatsApp\Jobs\SendWaMessageJob;
use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Models\WaSuppression;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Aturan siapa yang boleh dikirimi, antrean pengiriman, dan pencatatan hasil. Semua jalur (satuan, massal,
 * kirim ulang) lewat sini supaya daftar "jangan hubungi", masa jeda, dan batas harian selalu berlaku.
 */
class WaOutreach
{
    /** Status lead yang tidak boleh menerima kiriman massal untuk template tertentu. */
    private const CLOSED = ['won', 'lost'];

    private const IN_CONVERSATION = ['replied', 'meeting', 'negotiation', 'won', 'lost'];

    private const NEW_CONTACT_TEMPLATES = ['perkenalan', 'tanpa_website', 'audit'];

    public const LOCK = 'wa:enqueue';

    public function __construct(private WaSettings $settings, private WaTemplates $templates, private WaImages $images) {}

    /**
     * Pratinjau per lead untuk satu template: pesan jadi, atau alasan mengapa tidak bisa dikirim.
     * Lead tanpa nomor WhatsApp dilewati.
     *
     * @param  Collection<int,Lead>  $leads
     * @return Collection<int,array{lead:Lead,phone:string,source:string,message:?string,blocked:?string,last:?WaMessage}>
     */
    public function preview(Collection $leads, string $templateKey, string $text, User $sender): Collection
    {
        $numbers = $leads->mapWithKeys(fn (Lead $l) => [$l->id => WaNumber::forLead($l)])->filter();
        $history = $this->history(array_values($numbers->pluck('number')->all()));
        $suppressed = WaSuppression::whereIn('phone', $numbers->pluck('number'))->pluck('phone')->flip();

        return $leads->filter(fn (Lead $l) => $numbers->has($l->id))->map(function (Lead $lead) use ($numbers, $history, $suppressed, $templateKey, $text, $sender) {
            ['number' => $phone, 'source' => $source] = $numbers[$lead->id];
            $past = $history->get($phone) ?? new EloquentCollection;
            $blocked = $this->hardBlock($phone, $past, $suppressed->has($phone)) ?? $this->templateBlock($lead, $templateKey, $past);
            $message = null;
            if ($blocked === null) {
                $rendered = $this->templates->render($text, $lead, $sender->name);
                if ($rendered['missing'] === []) {
                    $message = $rendered['message'];
                } else {
                    $blocked = 'Data belum ada: '.implode(', ', $rendered['missing']);
                }
            }

            return ['lead' => $lead, 'phone' => $phone, 'source' => $source, 'message' => $message, 'blocked' => $blocked, 'last' => $past->first()];
        })->values();
    }

    /** Alasan nomor ini tidak boleh dikirimi sama sekali, atau null. */
    public function blockReason(string $phone): ?string
    {
        return $this->hardBlock($phone, $this->history([$phone])->get($phone) ?? new EloquentCollection, WaSuppression::where('phone', $phone)->exists());
    }

    /**
     * Template yang isinya benar untuk lead ini; dipakai dialog satuan agar tidak menawarkan klaim yang keliru.
     *
     * @return list<string>
     */
    public function applicableTemplates(Lead $lead, string $phone): array
    {
        $everSent = WaMessage::where('phone', $phone)->whereNotNull('sent_at')->exists();

        return array_values(array_filter($this->templates->keys(), fn (string $key) => match ($key) {
            'tanpa_website' => ! $lead->website_url,
            'follow_up' => $everSent,
            default => true,
        }));
    }

    /** Satu lead dengan pesan yang sudah disunting pengguna. */
    public function sendOne(Lead $lead, string $message, ?string $templateKey, User $user): WaMessage
    {
        return $this->locked(function () use ($lead, $message, $templateKey, $user) {
            $target = WaNumber::forLead($lead) ?? throw new RuntimeException('Lead ini tidak punya nomor WhatsApp yang valid.');
            if ($reason = $this->blockReason($target['number'])) {
                throw new RuntimeException($reason);
            }
            $mode = $this->settings->activeMode();
            if ($mode === 'gateway' && $this->gatewayQuota() < 1) {
                throw new RuntimeException('Batas pesan harian gateway sudah tercapai.');
            }

            return $this->create($lead, $target['number'], $message, $templateKey, $this->mediaFor($templateKey, $mode), $mode, $user);
        });
    }

    /**
     * Kirim massal: hanya mode otomatis, hanya lead yang lolos semua aturan, satu pesan per nomor.
     *
     * @param  list<int>  $leadIds
     * @return array{queued:int,skipped:int}
     */
    public function sendBulk(array $leadIds, string $templateKey, string $text, User $user): array
    {
        return $this->locked(function () use ($leadIds, $templateKey, $text, $user) {
            $mode = $this->settings->activeMode();
            if ($mode === 'manual') {
                throw new RuntimeException('Kirim massal butuh mode Gateway atau Ekstensi browser. Atur di Pengaturan WhatsApp.');
            }
            $limit = $this->bulkLimit();
            if ($limit < 1) {
                throw new RuntimeException('Batas pesan harian gateway sudah tercapai.');
            }

            $media = $this->mediaFor($templateKey, $mode);
            $leads = Lead::whereIn('id', $leadIds)->orderByDesc('lead_score')->orderBy('id')->get();
            $ready = $this->preview($leads, $templateKey, $text, $user)
                ->whereNull('blocked')->unique('phone')->take($limit)->values();
            foreach ($ready as $row) {
                $this->create($row['lead'], $row['phone'], (string) $row['message'], $templateKey, $media, $mode, $user);
            }

            return ['queued' => $ready->count(), 'skipped' => count($leadIds) - $ready->count()];
        });
    }

    /** Jumlah maksimum penerima per sekali kirim massal pada mode aktif. */
    public function bulkLimit(): int
    {
        return match ($this->settings->activeMode()) {
            'browser' => 200, // hanya masuk antrean; jeda dan batas harian dijaga saat ekstensi mengambil
            // Antrean sync membuat request web menunggu semua terkirim, tanpa jeda.
            'gateway' => min(config('queue.default') === 'sync' ? 15 : 200, $this->gatewayQuota()),
            default => 0,
        };
    }

    public function retry(WaMessage $message): WaMessage
    {
        return $this->locked(function () use ($message) {
            $message->refresh();
            if (! in_array($message->status, ['failed', 'unverified'], true)) {
                throw new RuntimeException('Hanya pesan gagal atau belum terverifikasi yang bisa dikirim ulang.');
            }
            $mode = $this->settings->activeMode();
            if ($mode === 'manual') {
                throw new RuntimeException('Kirim ulang otomatis butuh mode Gateway atau Ekstensi browser.');
            }
            if (WaSuppression::where('phone', $message->phone)->exists()) {
                throw new RuntimeException('Nomor ini ada di daftar jangan hubungi.');
            }
            if (WaMessage::invalidPhones([$message->phone]) !== []) {
                throw new RuntimeException(WaMessage::INVALID_REASON);
            }
            $others = WaMessage::where('phone', $message->phone)->whereKeyNot($message->id)->whereIn('status', WaMessage::PENDING)->exists();
            if ($others) {
                throw new RuntimeException('Masih ada pesan untuk nomor ini di antrean.');
            }
            if ($mode === 'gateway' && $this->gatewayQuota() < 1) {
                throw new RuntimeException('Batas pesan harian gateway sudah tercapai.');
            }
            if ($message->media_path !== null) {
                $this->assertImageSendable($message->media_path, $mode);
            }
            $message->update([
                'driver' => $mode, 'status' => 'queued', 'error' => null, 'http_status' => null, 'response' => null,
                'claimed_at' => null, 'scheduled_at' => $mode === 'gateway' ? $this->nextSlot() : null,
            ]);
            $this->dispatch($message);

            return $message;
        });
    }

    /** Catat hasil pengiriman; saat pertama kali terkirim, lead ditandai "dihubungi". */
    public function record(WaMessage $message, string $status, ?string $error = null, ?int $userId = null): void
    {
        $firstSent = $status === 'sent' && $message->sent_at === null;
        $message->update([
            'status' => $status,
            'error' => $error === null ? null : mb_substr($error, 0, 500),
            'sent_at' => $status === 'sent' ? ($message->sent_at ?? now()) : null,
        ]);

        $lead = $firstSent ? $message->lead : null;
        if (! $lead) {
            return;
        }
        CrmActivity::create([
            'lead_id' => $lead->id, 'user_id' => $userId ?? $message->created_by, 'type' => 'whatsapp_sent',
            'title' => 'WhatsApp terkirim', 'description' => mb_substr($message->message, 0, 500), 'occurred_at' => now(),
        ]);
        if (in_array($lead->status, ['new', 'audited', 'qualified', 'proposal_ready'], true)) {
            $lead->update(['status' => 'contacted']);
        }
    }

    public function suppress(string $phone, int $userId): void
    {
        WaSuppression::firstOrCreate(['phone' => $phone], ['created_by' => $userId]);
        WaMessage::where('phone', $phone)->where('status', 'queued')
            ->update(['status' => 'cancelled', 'error' => 'Nomor masuk daftar jangan hubungi.']);
    }

    public function cancelQueued(): int
    {
        return WaMessage::where('status', 'queued')->update(['status' => 'cancelled', 'error' => 'Antrean dibatalkan.']);
    }

    /** Sisa kuota gateway hari ini (pesan yang dijadwalkan hari ini ikut dihitung). */
    private function gatewayQuota(): int
    {
        $used = WaMessage::where('driver', 'gateway')->where('status', '!=', 'cancelled')
            ->where('scheduled_at', '>=', now()->startOfDay())->count();

        return max(0, $this->settings->all()['daily_cap'] - $used);
    }

    /** Jadwal gateway berikutnya: berjarak acak dari pesan terakhir yang sudah dijadwalkan. */
    private function nextSlot(): CarbonInterface
    {
        $c = $this->settings->all();
        $last = WaMessage::where('driver', 'gateway')->whereNotNull('scheduled_at')->where('status', '!=', 'cancelled')
            ->orderByDesc('scheduled_at')->first();
        $earliest = $last?->scheduled_at?->addSeconds(random_int($c['gap_min'], max($c['gap_min'], $c['gap_max'])));

        return $earliest && $earliest->isFuture() ? $earliest : now();
    }

    /**
     * Gambar template yang ikut dikirim. Mode manual tidak membawa gambar (tautan wa.me hanya teks),
     * dan pesan bergambar tidak pernah diam-diam dikirim sebagai teks saja.
     */
    private function mediaFor(?string $templateKey, string $mode): ?string
    {
        $path = $templateKey === null || $mode === 'manual' ? null : $this->images->path($templateKey);
        if ($path !== null) {
            $this->assertImageSendable($path, $mode);
        }

        return $path;
    }

    private function assertImageSendable(string $path, string $mode): void
    {
        if (! $this->settings->imageReady($mode)) {
            throw new RuntimeException('Template ini punya gambar, tetapi gateway belum diatur untuk gambar. Isi "Body pesan bergambar" di Pengaturan WhatsApp.');
        }
        if (! $this->images->exists($path)) {
            throw new RuntimeException('Berkas gambar tidak ditemukan. Unggah ulang gambar template.');
        }
    }

    private function create(Lead $lead, string $phone, string $message, ?string $templateKey, ?string $media, string $mode, User $user): WaMessage
    {
        $row = WaMessage::create([
            'lead_id' => $lead->id, 'phone' => $phone, 'message' => $message, 'media_path' => $media, 'template_key' => $templateKey,
            'driver' => $mode, 'status' => $mode === 'manual' ? 'opened' : 'queued', 'created_by' => $user->id,
            'scheduled_at' => $mode === 'gateway' ? $this->nextSlot() : null,
        ]);
        $this->dispatch($row);

        return $row;
    }

    private function dispatch(WaMessage $message): void
    {
        if ($message->driver === 'gateway') {
            SendWaMessageJob::dispatch($message->id)->delay($message->scheduled_at);
        }
    }

    /**
     * @param  list<string>  $phones
     * @return Collection<array-key,EloquentCollection<int,WaMessage>> riwayat per nomor, terbaru dulu
     */
    private function history(array $phones): Collection
    {
        return WaMessage::whereIn('phone', $phones)->orderByDesc('id')->get()->groupBy('phone')->toBase();
    }

    /** @param Collection<int,WaMessage> $past */
    private function hardBlock(string $phone, Collection $past, bool $suppressed): ?string
    {
        if ($suppressed) {
            return 'Ada di daftar jangan hubungi';
        }
        if ($past->contains(fn (WaMessage $m) => in_array($m->status, WaMessage::PENDING, true))) {
            return 'Masih ada pesan di antrean';
        }
        $since = now()->subDays($this->settings->all()['cooldown_days']);
        $recent = $past->first(fn (WaMessage $m) => in_array($m->status, WaMessage::CONTACTED, true) && ($m->sent_at ?? $m->updated_at)->greaterThan($since));
        if ($recent) {
            return $recent->status === 'sent' ? 'Sudah dihubungi, masih dalam masa jeda' : 'Menunggu konfirmasi hasil kirim';
        }
        if ($past->first(fn (WaMessage $m) => in_array($m->status, WaMessage::CONCLUSIVE, true))?->status === 'no_wa') {
            return WaMessage::INVALID_REASON;
        }

        return null;
    }

    /** @param Collection<int,WaMessage> $past */
    private function templateBlock(Lead $lead, string $templateKey, Collection $past): ?string
    {
        $excluded = $templateKey === 'proposal' ? self::CLOSED : self::IN_CONVERSATION;
        if (in_array($lead->status, $excluded, true)) {
            return 'Status lead sudah lanjut atau ditutup';
        }
        $everSent = $past->contains(fn (WaMessage $m) => $m->sent_at !== null);

        return match (true) {
            $templateKey === 'follow_up' && ! $everSent => 'Belum pernah dikirimi pesan',
            $everSent && in_array($templateKey, self::NEW_CONTACT_TEMPLATES, true) => 'Sudah pernah dikirimi; gunakan Follow-up',
            $templateKey === 'tanpa_website' && (bool) $lead->website_url => 'Lead ini sudah punya website',
            default => null,
        };
    }

    /**
     * Satu proses pada satu waktu, supaya klik ganda tidak membuat pesan dobel.
     *
     * @template T
     *
     * @param  callable():T  $work
     * @return T
     */
    private function locked(callable $work): mixed
    {
        return Cache::lock(self::LOCK, 60)->block(10, $work);
    }
}
