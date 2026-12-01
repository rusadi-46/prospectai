<?php

namespace App\Domain\WhatsApp\Services;

use RuntimeException;
use ZipArchive;

/**
 * Merakit zip ekstensi browser dari folder wa-browser-extension/: manifest sesuai browser, ditambah config.json
 * berisi alamat aplikasi dan token, sehingga pengguna tidak perlu mengisi apa pun.
 */
class WaExtensionPackage
{
    private const FILES = ['background.js', 'content.js'];

    /** @return string path zip sementara; pemanggil menghapusnya setelah diunduh */
    public function build(string $browser, string $baseUrl, string $token): string
    {
        if (! isset(WaSettings::BROWSERS[$browser])) {
            throw new RuntimeException('Browser target tidak dikenal.');
        }
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip belum aktif di server.');
        }

        $dir = base_path('wa-browser-extension');
        $manifest = file_get_contents("{$dir}/manifest.{$browser}.json");
        if ($manifest === false) {
            throw new RuntimeException("Templat manifest {$browser} tidak ditemukan.");
        }

        // Izin host cukup skema + host ("https://domain/*" berlaku untuk port apa pun).
        $parts = parse_url($baseUrl) ?: [];
        $origin = (($parts['scheme'] ?? '') === 'http' ? 'http' : 'https').'://'.($parts['host'] ?? 'localhost');

        $path = (string) tempnam(sys_get_temp_dir(), 'waext');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat berkas zip.');
        }
        $zip->addFromString('manifest.json', str_replace('__API_ORIGIN__', $origin, $manifest));
        $zip->addFromString('config.json', (string) json_encode(['baseUrl' => rtrim($baseUrl, '/'), 'token' => $token], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        foreach (self::FILES as $file) {
            $zip->addFile("{$dir}/{$file}", $file);
        }
        $zip->close();

        return $path;
    }
}
