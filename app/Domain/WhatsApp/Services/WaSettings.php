<?php

namespace App\Domain\WhatsApp\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Pengaturan WhatsApp di prospectai_settings ({"value": …}). Token disimpan terenkripsi. */
class WaSettings
{
    public const MODES = [
        'manual' => 'Manual (buka tautan WhatsApp, Anda yang menekan kirim)',
        'gateway' => 'Gateway pihak ketiga (HTTP API, mis. Fonnte atau WAHA)',
        'browser' => 'Otomatis lewat browser (ekstensi Chrome/Firefox yang membuka WhatsApp Web)',
    ];

    public const BROWSERS = ['chrome' => 'Google Chrome / Edge / Brave', 'firefox' => 'Mozilla Firefox'];

    public const DEFAULT_BODY = '{"phone": "{phone}", "message": "{message}"}';

    /** Fonnte dan WAHA bukan jalur resmi WhatsApp, sehingga nomor pengirim berisiko diblokir. */
    public const PRESETS = [
        'generic' => ['label' => 'Generik (phone + message)', 'url' => '', 'auth_header' => 'Authorization', 'body_type' => 'json', 'body' => self::DEFAULT_BODY, 'image_url' => '', 'image_body' => '', 'success_contains' => ''],
        'fonnte' => [
            'label' => 'Fonnte (tidak resmi, token tanpa "Bearer")', 'url' => 'https://api.fonnte.com/send', 'auth_header' => 'Authorization',
            // Fonnte memakai countryCode=62 secara bawaan dan mengganti angka 0 di depan, jadi kirim nomor lokal (08…).
            'body_type' => 'form', 'body' => "target={phone_local}\nmessage={message}", 'success_contains' => '"status":true',
            'image_url' => '', 'image_body' => "target={phone_local}\nmessage={message}\nurl={image_url}",
        ],
        'waha' => [
            'label' => 'WAHA (self-hosted, tidak resmi)', 'url' => 'http://ALAMAT-SERVER-WAHA:3000/api/sendText', 'auth_header' => 'X-Api-Key',
            'body_type' => 'json', 'body' => '{"session": "default", "chatId": "{phone}@c.us", "text": "{message}"}', 'success_contains' => '',
            'image_url' => 'http://ALAMAT-SERVER-WAHA:3000/api/sendImage',
            'image_body' => '{"session": "default", "chatId": "{phone}@c.us", "file": {"mimetype": "{image_mime}", "url": "{image_url}"}, "caption": "{message}"}',
        ],
    ];

    private const CONFIG_KEY = 'wa.config';

    private const GATEWAY_TOKEN = 'wa.gateway_token';

    private const BROWSER_TOKEN = 'wa.browser_token';

    /** @return array{mode:string,cooldown_days:int,daily_cap:int,gap_min:int,gap_max:int,url:string,auth_header:string,body_type:string,body:string,image_url:string,image_body:string,success_contains:string,timeout:int} */
    public function all(): array
    {
        $stored = (array) $this->read(self::CONFIG_KEY);

        return [
            'mode' => isset(self::MODES[$stored['mode'] ?? '']) ? (string) $stored['mode'] : 'manual',
            'cooldown_days' => (int) ($stored['cooldown_days'] ?? 14),
            'daily_cap' => (int) ($stored['daily_cap'] ?? 30),
            'gap_min' => (int) ($stored['gap_min'] ?? 60),
            'gap_max' => (int) ($stored['gap_max'] ?? 150),
            'url' => (string) ($stored['url'] ?? ''),
            'auth_header' => (string) ($stored['auth_header'] ?? 'Authorization'),
            'body_type' => (string) ($stored['body_type'] ?? 'json'),
            'body' => (string) ($stored['body'] ?? self::DEFAULT_BODY),
            'image_url' => (string) ($stored['image_url'] ?? ''),
            'image_body' => (string) ($stored['image_body'] ?? ''),
            'success_contains' => (string) ($stored['success_contains'] ?? ''),
            'timeout' => (int) ($stored['timeout'] ?? 15),
        ];
    }

    /** @param array<string,mixed> $values hanya kunci yang dikenal yang disimpan */
    public function save(array $values): void
    {
        $this->write(self::CONFIG_KEY, array_intersect_key($values, $this->all()) + $this->all());
    }

    /** Mode yang benar-benar bisa dipakai: gateway tanpa URL atau browser tanpa token dianggap manual. */
    public function activeMode(): string
    {
        $c = $this->all();

        return match (true) {
            $c['mode'] === 'gateway' && $c['url'] !== '' => 'gateway',
            $c['mode'] === 'browser' && $this->browserToken() !== null => 'browser',
            default => 'manual',
        };
    }

    /** Gateway butuh body khusus gambar; ekstensi browser selalu bisa; tautan manual tidak bisa. */
    public function imageReady(string $mode): bool
    {
        return match ($mode) {
            'browser' => true,
            'gateway' => $this->all()['image_body'] !== '',
            default => false,
        };
    }

    public function gatewayToken(): ?string
    {
        return $this->secret(self::GATEWAY_TOKEN);
    }

    public function setGatewayToken(?string $plain): void
    {
        $this->write(self::GATEWAY_TOKEN, $plain === null || $plain === '' ? null : Crypt::encryptString($plain));
    }

    public function browserToken(): ?string
    {
        return $this->secret(self::BROWSER_TOKEN);
    }

    /** Token baru untuk ekstensi; token lama langsung tidak berlaku. */
    public function regenerateBrowserToken(): void
    {
        $this->write(self::BROWSER_TOKEN, Crypt::encryptString(Str::random(48)));
    }

    private function secret(string $key): ?string
    {
        $stored = $this->read($key);

        // APP_KEY yang diganti membuat dekripsi gagal; biarkan terlihat sebagai error, bukan dianggap kosong.
        return is_string($stored) && $stored !== '' ? Crypt::decryptString($stored) : null;
    }

    private function read(string $key): mixed
    {
        $raw = DB::table('prospectai_settings')->where('key', $key)->value('value');

        return is_string($raw) ? (json_decode($raw, true)['value'] ?? null) : null;
    }

    private function write(string $key, mixed $value): void
    {
        DB::table('prospectai_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode(['value' => $value], JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]
        );
    }
}
