<?php

namespace App\Domain\WhatsApp\Jobs;

use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Models\WaSuppression;
use App\Domain\WhatsApp\Services\WaGateway;
use App\Domain\WhatsApp\Services\WaOutreach;
use App\Domain\WhatsApp\Services\WaSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Mengirim satu pesan lewat gateway. Tidak diulang otomatis agar pesan tidak terkirim ganda. */
class SendWaMessageJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $messageId) {}

    public function handle(WaSettings $settings, WaGateway $gateway, WaOutreach $outreach): void
    {
        // Klaim atomik: job ganda atau pesan yang sudah dibatalkan tidak diproses.
        $claimed = WaMessage::whereKey($this->messageId)->where('driver', 'gateway')->where('status', 'queued')
            ->update(['status' => 'sending', 'claimed_at' => now()]);
        if (! $claimed) {
            return;
        }
        $message = WaMessage::findOrFail($this->messageId);

        if ($settings->activeMode() !== 'gateway') {
            $outreach->record($message, 'cancelled', 'Mode gateway dimatikan sebelum pesan dikirim.');

            return;
        }
        if (WaSuppression::where('phone', $message->phone)->exists()) {
            $outreach->record($message, 'cancelled', 'Nomor masuk daftar jangan hubungi.');

            return;
        }

        $result = $gateway->send($message->phone, $message->message, $message->media_path);
        $message->update(['http_status' => $result['http_status'], 'response' => $result['response']]);
        $outreach->record($message, $result['status'], $result['error']);
    }

    public function failed(?Throwable $e): void
    {
        WaMessage::whereKey($this->messageId)->where('status', 'sending')->update([
            'status' => 'unverified',
            'error' => 'Job pengiriman berhenti di tengah jalan. Periksa di WhatsApp sebelum kirim ulang.',
        ]);
    }
}
