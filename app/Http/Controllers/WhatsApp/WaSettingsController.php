<?php

namespace App\Http\Controllers\WhatsApp;

use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Services\WaExtensionPackage;
use App\Domain\WhatsApp\Services\WaGateway;
use App\Domain\WhatsApp\Services\WaNumber;
use App\Domain\WhatsApp\Services\WaSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WaSettingsController extends Controller
{
    public function __construct(private WaSettings $settings, private WaGateway $gateway) {}

    public function index(): Response
    {
        // Token tidak pernah dikirim ke halaman; hanya penanda sudah ada atau belum.
        return Inertia::render('WhatsApp/Settings', [
            'config' => $this->settings->all(),
            'hasGatewayToken' => $this->settings->gatewayToken() !== null,
            'hasBrowserToken' => $this->settings->browserToken() !== null,
            'modes' => WaSettings::MODES,
            'presets' => WaSettings::PRESETS,
            'browsers' => WaSettings::BROWSERS,
            'queueSync' => config('queue.default') === 'sync',
            'browserStats' => [
                'queued' => WaMessage::where('driver', 'browser')->where('status', 'queued')->count(),
                'today' => WaMessage::where('driver', 'browser')->where('claimed_at', '>=', now()->startOfDay())->count(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(array_keys(WaSettings::MODES))],
            'cooldown_days' => 'required|integer|min:1|max:365',
            'daily_cap' => 'required|integer|min:1|max:500',
            'gap_min' => 'required|integer|min:20|max:900',
            'gap_max' => 'required|integer|gte:gap_min|max:1800',
            'url' => ['nullable', 'required_if:mode,gateway', 'url', 'max:500'],
            'auth_header' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-_]*$/'],
            'token' => 'nullable|string|max:1000',
            'clear_token' => 'boolean',
            'body_type' => 'required|in:json,form',
            'body' => 'required|string|max:2000',
            'image_url' => ['nullable', 'url', 'max:500'],
            'image_body' => 'nullable|string|max:2000',
            'success_contains' => 'nullable|string|max:100',
            'timeout' => 'required|integer|min:3|max:60',
        ]);
        $url = (string) ($data['url'] ?? '');
        $imageUrl = (string) ($data['image_url'] ?? '');
        $imageBody = (string) ($data['image_body'] ?? '');

        foreach (['url' => $url, 'image_url' => $imageUrl] as $field => $address) {
            if ($address === '') {
                continue;
            }
            try {
                $this->gateway->check($address);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages([$field => 'Alamat gateway ditolak: '.$e->getMessage()]);
            }
        }
        $this->assertBody('body', $data['body'], $data['body_type'], ['{message}']);
        if ($imageBody !== '') {
            $this->assertBody('image_body', $imageBody, $data['body_type'], ['{message}', '{image_url}']);
        }

        // Token lama tidak boleh ikut terkirim ke host gateway yang baru.
        $hosts = fn (string ...$urls) => array_filter(array_map(fn (string $u) => (string) parse_url($u, PHP_URL_HOST), $urls));
        $current = $this->settings->all();
        $hostChanged = array_diff($hosts($url, $imageUrl), $hosts($current['url'], $current['image_url'])) !== [];
        $tokenDropped = $hostChanged && blank($data['token'] ?? null) && $this->settings->gatewayToken() !== null;
        if (filled($data['token'] ?? null)) {
            $this->settings->setGatewayToken($data['token']);
        } elseif ($hostChanged || $request->boolean('clear_token')) {
            $this->settings->setGatewayToken(null);
        }

        $this->settings->save([
            'url' => $url,
            'auth_header' => (string) ($data['auth_header'] ?? ''),
            'success_contains' => (string) ($data['success_contains'] ?? ''),
            'image_url' => $imageUrl,
            'image_body' => $imageBody,
        ] + array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, array_intersect_key($data, array_flip(['mode', 'cooldown_days', 'daily_cap', 'gap_min', 'gap_max', 'body_type', 'body', 'timeout']))));

        if ($data['mode'] === 'browser' && $this->settings->browserToken() === null) {
            $this->settings->regenerateBrowserToken();
        }

        return back()->with('success', $tokenDropped
            ? 'Pengaturan WhatsApp disimpan. Token lama dihapus karena host gateway berubah.'
            : 'Pengaturan WhatsApp disimpan.');
    }

    /** @param list<string> $required placeholder yang wajib ada */
    private function assertBody(string $field, string $body, string $type, array $required): void
    {
        $sample = [
            '{phone}' => '628123456789', '{phone_local}' => '08123456789', '{message}' => 'Halo',
            '{image_url}' => 'https://contoh.test/a.jpg', '{image_mime}' => 'image/jpeg',
        ];
        if ($type === 'json' && $this->gateway->json($body, $sample) === null) {
            throw ValidationException::withMessages([$field => 'Templat body bukan JSON yang valid. Placeholder harus berada di dalam tanda kutip.']);
        }
        if ($type === 'form' && ! preg_match('/^[^=\s]+=.+$/m', $body)) {
            throw ValidationException::withMessages([$field => 'Untuk tipe form, isi satu pasangan per baris: nama=nilai.']);
        }
        foreach ($required as $placeholder) {
            if (! str_contains($body, $placeholder)) {
                throw ValidationException::withMessages([$field => "Templat body harus memuat {$placeholder}."]);
            }
        }
    }

    /** Pesan uji ke nomor sendiri untuk memastikan gateway atau ekstensi tersambung. */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => 'required|string|max:30']);
        $phone = WaNumber::mobile($data['phone']) ?? throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp tidak valid.']);
        $mode = $this->settings->activeMode();
        if ($mode === 'manual') {
            return back()->with('error', 'Simpan mode Gateway atau Ekstensi browser dulu.');
        }

        $message = 'Tes pengiriman dari ProspectAI. Jika pesan ini sampai, WhatsApp sudah terhubung.';
        $row = ['phone' => $phone, 'message' => $message, 'driver' => $mode, 'template_key' => 'test', 'created_by' => $request->user()->id];
        if ($mode === 'browser') {
            WaMessage::create($row + ['status' => 'queued']);

            return back()->with('success', 'Pesan uji masuk antrean ekstensi. Pastikan WhatsApp Web terbuka dan ekstensi aktif.');
        }

        $result = $this->gateway->send($phone, $message);
        WaMessage::create($row + $result + ['scheduled_at' => now(), 'sent_at' => $result['status'] === 'sent' ? now() : null]);

        return $result['status'] === 'sent'
            ? back()->with('success', 'Pesan uji terkirim.')
            : back()->with('error', 'Pesan uji gagal: '.$result['error']);
    }

    public function regenerateToken(): RedirectResponse
    {
        $this->settings->regenerateBrowserToken();

        return back()->with('success', 'Token ekstensi dibuat ulang. Unduh dan pasang ulang ekstensi.');
    }

    public function extension(string $browser, WaExtensionPackage $package): BinaryFileResponse|RedirectResponse
    {
        abort_unless(isset(WaSettings::BROWSERS[$browser]), 404);
        $token = $this->settings->browserToken();
        if ($token === null) {
            return back()->with('error', 'Simpan mode "Otomatis lewat browser" dulu agar token ekstensi dibuat.');
        }

        try {
            $path = $package->build($browser, url('/'), $token);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()->download($path, "prospectai-wa-{$browser}.zip", ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }
}
