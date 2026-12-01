<?php

namespace App\Domain\WhatsApp\Services;

use App\Support\Security\PublicUrlGuard;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Kirim satu pesan lewat HTTP API penyedia pilihan pengguna. */
class WaGateway
{
    public function __construct(private WaSettings $settings, private PublicUrlGuard $guard, private WaImages $images) {}

    /**
     * Opsi cURL untuk URL gateway yang diizinkan. Bawaan hanya alamat publik (port 80/443).
     * PROSPECTAI_WA_ALLOW_PRIVATE_GATEWAY=true membuka jaringan lokal (WAHA self-hosted); link-local tetap ditolak.
     *
     * @return array<int,mixed>
     */
    public function check(string $url): array
    {
        if (! config('prospectai.whatsapp.allow_private_gateway')) {
            return $this->guard->validate($url)['curl'];
        }

        $parts = parse_url($url) ?: [];
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        if (! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('URL gateway harus http/https tanpa kredensial.');
        }
        foreach (filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []) as $ip) {
            if (str_starts_with($ip, '169.254.') || $ip === '0.0.0.0' || str_starts_with(strtolower($ip), 'fe80:') || strtolower($ip) === 'fd00:ec2::254') {
                throw new RuntimeException('Alamat link-local atau metadata tidak diizinkan.');
            }
        }

        return [];
    }

    /** @return array{status:string,error:?string,http_status:?int,response:?string} status: sent | failed | unverified */
    public function send(string $phone, string $message, ?string $mediaPath = null): array
    {
        $c = $this->settings->all();
        $vars = [
            '{phone}' => $phone,
            '{phone_local}' => str_starts_with($phone, '62') ? '0'.substr($phone, 2) : $phone,
            '{message}' => $message,
        ];

        // Pesan bergambar memakai URL dan body tersendiri karena tiap penyedia punya endpoint berbeda.
        [$url, $template] = [$c['url'], $c['body']];
        if ($mediaPath !== null) {
            if ($c['image_body'] === '') {
                return $this->result('failed', 'Gateway belum diatur untuk kirim gambar.');
            }
            if (! $this->images->exists($mediaPath)) {
                return $this->result('failed', 'Berkas gambar tidak ditemukan.');
            }
            [$url, $template] = [$c['image_url'] ?: $c['url'], $c['image_body']];
            $vars += ['{image_url}' => (string) $this->images->url($mediaPath), '{image_mime}' => $this->images->mime($mediaPath)];
        }

        try {
            $curl = $this->check($url);
        } catch (RuntimeException $e) {
            return $this->result('failed', 'URL gateway ditolak: '.$e->getMessage());
        }

        // Redirect dimatikan: tujuan baru tidak melewati pemeriksaan alamat.
        $request = Http::timeout($c['timeout'])->acceptJson()->withOptions(['allow_redirects' => false] + ($curl === [] ? [] : ['curl' => $curl]));
        $token = $this->settings->gatewayToken();
        if ($c['auth_header'] !== '' && $token !== null) {
            $request = $request->withHeaders([$c['auth_header'] => $token]);
        }

        if ($c['body_type'] === 'form') {
            $payload = [];
            foreach (preg_split('/\R/', $template) ?: [] as $line) {
                if (str_contains($line, '=')) {
                    [$key, $value] = explode('=', $line, 2);
                    $payload[trim($key)] = strtr($value, $vars);
                }
            }
            $request = $request->asForm();
        } else {
            $payload = $this->json($template, $vars);
            if ($payload === null) {
                return $this->result('failed', 'Templat body bukan JSON yang valid setelah placeholder diisi.');
            }
            $request = $request->asJson();
        }

        try {
            $response = $request->post($url, $payload);
        } catch (ConnectionException $e) {
            // Permintaan bisa saja sudah diterima gateway, jadi jangan dianggap pasti gagal.
            return $this->result('unverified', 'Tidak ada jawaban dari gateway: '.$e->getMessage());
        }

        $body = mb_substr($response->body(), 0, 500);
        $ok = $response->successful() && ($c['success_contains'] === '' || str_contains($response->body(), $c['success_contains']));

        return $this->result(
            $ok ? 'sent' : 'failed',
            $ok ? null : 'Gateway menolak: HTTP '.$response->status().($response->successful() ? ' (respons tidak memuat kata kunci sukses)' : ''),
            $response->status(),
            $body,
        );
    }

    /**
     * @param  array<string,string>  $vars
     * @return array<mixed>|null
     */
    public function json(string $template, array $vars): ?array
    {
        $escaped = array_map(fn (string $v) => substr((string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1), $vars);
        $decoded = json_decode(strtr($template, $escaped), true);

        return is_array($decoded) ? $decoded : null;
    }

    /** @return array{status:string,error:?string,http_status:?int,response:?string} */
    private function result(string $status, ?string $error, ?int $http = null, ?string $response = null): array
    {
        return ['status' => $status, 'error' => $error, 'http_status' => $http, 'response' => $response];
    }
}
