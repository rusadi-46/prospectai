<?php

namespace App\Domain\WhatsApp\Services;

use App\Domain\WhatsApp\Models\WaMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/** Gambar lampiran per template. Disimpan privat; browser, gateway, dan ekstensi mengunduh lewat tautan bertanda tangan. */
class WaImages
{
    public const MAX_KB = 2048;

    private const DISK = 'local';

    private const DIR = 'wa-images';

    private const KEY = 'wa.image.';

    private const LINK_HOURS = 24;

    public function path(string $templateKey): ?string
    {
        $raw = DB::table('prospectai_settings')->where('key', self::KEY.$templateKey)->value('value');
        $path = is_string($raw) ? (json_decode($raw, true)['value'] ?? null) : null;

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function store(string $templateKey, UploadedFile $file): void
    {
        // Nama acak dari store(); ekstensinya ditentukan dari isi berkas, bukan nama asli.
        $path = $file->store(self::DIR, self::DISK);
        if ($path === false) {
            throw new RuntimeException('Gambar gagal disimpan.');
        }
        $old = $this->path($templateKey);
        DB::table('prospectai_settings')->updateOrInsert(
            ['key' => self::KEY.$templateKey],
            ['value' => json_encode(['value' => $path]), 'created_at' => now(), 'updated_at' => now()]
        );
        $this->discard($old);
    }

    public function remove(string $templateKey): void
    {
        $old = $this->path($templateKey);
        DB::table('prospectai_settings')->where('key', self::KEY.$templateKey)->delete();
        $this->discard($old);
    }

    public function exists(string $path): bool
    {
        return Storage::disk(self::DISK)->exists($path);
    }

    public function filePath(string $name): string
    {
        return self::DIR.'/'.$name;
    }

    public function disk(): string
    {
        return self::DISK;
    }

    public function mime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    /** Tautan relatif bertanda tangan (tidak bergantung pada skema/host di balik proxy), berlaku 24 jam. */
    public function signedPath(string $path): string
    {
        return URL::temporarySignedRoute('api.wa-media', now()->addHours(self::LINK_HOURS), ['file' => basename($path)], false);
    }

    /** Tautan lengkap; di queue worker host-nya berasal dari APP_URL. */
    public function url(?string $path): ?string
    {
        return $path === null ? null : url($this->signedPath($path));
    }

    /** Berkas lama dihapus hanya bila tidak dipakai pesan mana pun (antrean maupun riwayat). */
    private function discard(?string $path): void
    {
        if ($path === null) {
            return;
        }
        // Kunci yang sama dengan antrean kirim, agar pesan baru tidak sempat merujuk berkas yang sedang dihapus.
        Cache::lock(WaOutreach::LOCK, 60)->block(10, function () use ($path) {
            if (! WaMessage::where('media_path', $path)->exists()) {
                Storage::disk(self::DISK)->delete($path);
            }
        });
    }
}
