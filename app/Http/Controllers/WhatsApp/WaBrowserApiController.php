<?php

namespace App\Http\Controllers\WhatsApp;

use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Models\WaSuppression;
use App\Domain\WhatsApp\Services\WaImages;
use App\Domain\WhatsApp\Services\WaOutreach;
use App\Domain\WhatsApp\Services\WaSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * API untuk ekstensi browser. Tanpa sesi login: autentikasi memakai header X-WA-Token. Server yang mengatur
 * kecepatan; ekstensi hanya mengambil satu pesan lalu melaporkan hasilnya.
 */
class WaBrowserApiController extends Controller
{
    /** Pesan yang diambil tapi tidak dilaporkan dalam rentang ini tidak diulang otomatis (agar tidak terkirim ganda). */
    private const CLAIM_TTL_MINUTES = 3;

    private const FAILURE_STREAK = 3;

    private const FAILURE_PAUSE_MINUTES = 30;

    private const STALE_ERROR = 'Ekstensi tidak melaporkan hasil kirim. Periksa di WhatsApp sebelum mengirim ulang.';

    public function __construct(private WaSettings $settings, private WaOutreach $outreach, private WaImages $images) {}

    public function next(Request $request): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        if ($this->settings->activeMode() !== 'browser') {
            return $this->idle('disabled', 60);
        }

        // Dua tab atau komputer yang bertanya bersamaan tidak boleh melewati jeda.
        return Cache::lock('wa:claim', 10)->block(5, fn () => $this->claim());
    }

    public function result(Request $request): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        $data = $request->validate([
            'id' => 'required|integer',
            'status' => 'required|in:sent,failed,no_wa,unknown',
            'error' => 'nullable|string|max:400',
        ]);

        $message = WaMessage::where('driver', 'browser')->whereKey($data['id'])->first();
        if (! $message) {
            return response()->json(['ok' => false, 'error' => 'Pesan tidak ditemukan.'], 404);
        }

        // Laporan ganda tidak mengubah hasil; laporan terlambat setelah klaim basi masih diterima.
        $awaiting = $message->status === 'sending' || ($message->status === 'unverified' && $message->error === self::STALE_ERROR);
        if ($message->claimed_at && $awaiting) {
            [$status, $error] = match ($data['status']) {
                'sent' => ['sent', null],
                'no_wa' => ['no_wa', 'Nomor tidak terdaftar di WhatsApp.'],
                'unknown' => ['unverified', 'Hasil kirim tidak terverifikasi: '.($data['error'] ?? 'periksa di WhatsApp.')],
                default => ['failed', $data['error'] ?? 'Gagal mengirim lewat WhatsApp Web.'],
            };
            $this->outreach->record($message, $status, $error);
        }

        return response()->json(['ok' => true, 'next_in' => max(5, $this->secondsUntilNext($message))]);
    }

    private function claim(): JsonResponse
    {
        $config = $this->settings->all();
        WaMessage::where('driver', 'browser')->where('status', 'sending')
            ->where('claimed_at', '<', now()->subMinutes(self::CLAIM_TTL_MINUTES))
            ->update(['status' => 'unverified', 'error' => self::STALE_ERROR]);

        $queued = WaMessage::where('driver', 'browser')->where('status', 'queued')->count();
        if ($queued === 0) {
            return $this->idle('empty', 30, ['queued' => 0]);
        }

        $sentToday = WaMessage::where('driver', 'browser')->where('claimed_at', '>=', now()->startOfDay())->count();
        if ($sentToday >= $config['daily_cap']) {
            return $this->idle('cap', max(60, (int) now()->diffInSeconds(now()->addDay()->startOfDay())), ['queued' => $queued]);
        }

        // Berhenti sementara bila beberapa pesan terakhir semuanya bermasalah.
        $recent = WaMessage::where('driver', 'browser')->whereNotNull('claimed_at')->whereIn('status', ['sent', 'failed', 'unverified', 'no_wa'])
            ->orderByDesc('claimed_at')->limit(self::FAILURE_STREAK)->get();
        if ($recent->count() === self::FAILURE_STREAK && $recent->every(fn (WaMessage $m) => in_array($m->status, ['failed', 'unverified'], true))) {
            $until = $recent->first()?->claimed_at?->addMinutes(self::FAILURE_PAUSE_MINUTES);
            if ($until && $until->isFuture()) {
                return $this->idle('paused', max(30, $until->getTimestamp() - now()->getTimestamp()), ['queued' => $queued]);
            }
        }

        $last = WaMessage::where('driver', 'browser')->whereNotNull('claimed_at')->orderByDesc('claimed_at')->first();
        if ($last && ($wait = $this->secondsUntilNext($last)) > 0) {
            return $this->idle('gap', $wait, ['queued' => $queued]);
        }

        $suppressed = WaSuppression::query()->select('phone');
        WaMessage::where('driver', 'browser')->where('status', 'queued')->whereIn('phone', $suppressed)
            ->update(['status' => 'cancelled', 'error' => 'Nomor masuk daftar jangan hubungi.']);

        $job = WaMessage::where('driver', 'browser')->where('status', 'queued')->orderBy('id')->first();
        // Pembaruan bersyarat: pesan yang baru saja dibatalkan tidak ikut terambil.
        if (! $job || ! WaMessage::whereKey($job->id)->where('status', 'queued')->update(['status' => 'sending', 'claimed_at' => now()])) {
            return $this->idle('empty', 30, ['queued' => 0]);
        }

        return response()->json([
            'ok' => true, 'reason' => null, 'retry_in' => 0, 'queued' => max(0, $queued - 1),
            'job' => [
                'id' => $job->id, 'phone' => $job->phone, 'message' => $job->message,
                // Path relatif: ekstensi menggabungkannya dengan alamat ProspectAI miliknya.
                'image_path' => $job->media_path === null ? null : $this->images->signedPath($job->media_path),
            ],
        ]);
    }

    /** Jeda antar pesan: berbeda tiap pesan tetapi tetap (diturunkan dari id), di antara batas bawah dan atas. */
    private function secondsUntilNext(WaMessage $last): int
    {
        if (! $last->claimed_at) {
            return 0;
        }
        $config = $this->settings->all();
        $span = max(0, $config['gap_max'] - $config['gap_min']);
        $gap = $config['gap_min'] + ($last->id * 37) % ($span + 1);

        return max(0, $last->claimed_at->getTimestamp() + $gap - now()->getTimestamp());
    }

    /** @param array<string,mixed> $extra */
    private function idle(string $reason, int $retryIn, array $extra = []): JsonResponse
    {
        return response()->json(['ok' => true, 'job' => null, 'reason' => $reason, 'retry_in' => $retryIn] + $extra);
    }

    private function deny(Request $request): ?JsonResponse
    {
        $expected = $this->settings->browserToken();
        $given = (string) $request->header('X-WA-Token');

        if ($expected === null || ! hash_equals($expected, $given)) {
            return response()->json(['ok' => false, 'error' => 'Token ekstensi tidak valid. Unduh ulang ekstensi dari Pengaturan WhatsApp.'], 401);
        }

        return null;
    }
}
