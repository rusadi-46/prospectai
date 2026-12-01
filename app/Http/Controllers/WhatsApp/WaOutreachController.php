<?php

namespace App\Http\Controllers\WhatsApp;

use App\Domain\Leads\Models\Lead;
use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Models\WaSuppression;
use App\Domain\WhatsApp\Services\WaImages;
use App\Domain\WhatsApp\Services\WaNumber;
use App\Domain\WhatsApp\Services\WaOutreach;
use App\Domain\WhatsApp\Services\WaSettings;
use App\Domain\WhatsApp\Services\WaTemplates;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class WaOutreachController extends Controller
{
    /** Jumlah baris maksimum per kelompok (siap kirim / tidak bisa dikirim) di halaman kirim. */
    private const ROWS = 200;

    private const SCAN_CHUNK = 200;

    public function __construct(private WaOutreach $outreach, private WaTemplates $templates, private WaSettings $settings, private WaImages $images) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'template_key' => ['nullable', Rule::in($this->templates->keys())],
            'text' => 'nullable|string|max:'.WaTemplates::MAX_LENGTH,
            'search' => 'nullable|string|max:120',
            'band' => 'nullable|in:high,medium,low,not_qualified',
        ]);
        $key = $filters['template_key'] ?? WaTemplates::DEFAULT;
        $text = trim((string) ($filters['text'] ?? '')) ?: $this->templates->text($key);

        $ready = collect();
        $blocked = collect();
        $query = Lead::query()
            ->where(fn ($q) => $q->whereNotNull('phone')->orWhereNotNull('source_metadata'))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->whereRaw('lower(business_name) like ?', ['%'.mb_strtolower($s).'%']))
            ->when($filters['band'] ?? null, fn ($q, $b) => $q->where('score_band', $b))
            ->orderByDesc('lead_score')->orderByDesc('id');

        // Dipindai bertahap sampai cukup banyak yang siap kirim, supaya lead yang sudah dihubungi tidak menutupi sisanya.
        $query->chunk(self::SCAN_CHUNK, function (Collection $leads) use (&$ready, &$blocked, $key, $text, $request) {
            [$open, $closed] = $this->outreach->preview($leads, $key, $text, $request->user())->partition(fn ($r) => $r['blocked'] === null);
            $ready = $ready->concat($open)->take(self::ROWS);
            $blocked = $blocked->concat($closed)->take(self::ROWS);

            return $ready->count() < self::ROWS;
        });

        return Inertia::render('WhatsApp/Index', [
            'rows' => $ready->concat($blocked)->map(fn ($r) => [
                'lead_id' => $r['lead']->id,
                'name' => $r['lead']->business_name,
                'city' => $r['lead']->city,
                'score' => $r['lead']->lead_score,
                'band' => $r['lead']->score_band,
                'phone' => $r['phone'],
                'source' => $r['source'],
                'message' => $r['message'],
                'blocked' => $r['blocked'],
                'last' => $r['last']?->only('id', 'status', 'error', 'updated_at'),
            ])->values(),
            'templates' => array_map(fn (array $t) => $t + ['image' => $this->images->url($this->images->path($t['key']))], $this->templates->all()),
            'placeholders' => WaTemplates::PLACEHOLDERS,
            'filters' => ['template_key' => $key, 'text' => $text, 'search' => $filters['search'] ?? '', 'band' => $filters['band'] ?? ''],
            'mode' => $this->settings->activeMode(),
            'bulkLimit' => $this->outreach->bulkLimit(),
            'imageReady' => $this->settings->imageReady($this->settings->activeMode()),
            'cooldownDays' => $this->settings->all()['cooldown_days'],
        ]);
    }

    /** Satu pesan. Mode manual mengembalikan tautan wa.me untuk dibuka browser. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lead_id' => ['required', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'message' => 'required|string|max:2000',
            'template_key' => ['nullable', Rule::in($this->templates->keys())],
        ]);

        if (preg_match('/\{[a-z_]+\}/', $data['message'])) {
            throw ValidationException::withMessages(['message' => 'Pesan masih memuat placeholder yang belum terisi.']);
        }

        try {
            $message = $this->outreach->sendOne(Lead::findOrFail((int) $data['lead_id']), $data['message'], $data['template_key'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $message->id,
            'driver' => $message->driver,
            'url' => $message->driver === 'manual' ? 'https://wa.me/'.$message->phone.'?text='.rawurlencode($message->message) : null,
        ], 201);
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lead_ids' => 'required|array|min:1|max:200',
            'lead_ids.*' => 'integer|distinct',
            'template_key' => ['required', Rule::in($this->templates->keys())],
            'text' => 'required|string|max:'.WaTemplates::MAX_LENGTH,
        ]);
        $this->assertPlaceholders($data['text']);

        try {
            $result = $this->outreach->sendBulk(array_values(array_map('intval', $data['lead_ids'])), $data['template_key'], trim($data['text']), $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($result['queued'] === 0) {
            return back()->with('error', 'Tidak ada pesan yang diantrekan: semua lead terpilih tidak lolos aturan pengiriman.');
        }

        return back()->with('success', "{$result['queued']} pesan masuk antrean.".($result['skipped'] > 0 ? " {$result['skipped']} dilewati." : ''));
    }

    public function status(Request $request, WaMessage $waMessage): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(WaMessage::CONFIRMABLE)]]);
        if (! in_array($waMessage->status, WaMessage::CONFIRMABLE_FROM, true)) {
            return back()->with('error', 'Pesan yang masih di antrean atau sudah dibatalkan tidak bisa dikonfirmasi.');
        }
        $this->outreach->record($waMessage, $data['status'], null, $request->user()->id);

        return back()->with('success', 'Status pesan diperbarui.');
    }

    public function retry(WaMessage $waMessage): RedirectResponse
    {
        try {
            $this->outreach->retry($waMessage);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pesan dimasukkan lagi ke antrean.');
    }

    public function cancelQueued(): RedirectResponse
    {
        $count = $this->outreach->cancelQueued();

        return back()->with('success', "{$count} pesan di antrean dibatalkan.");
    }

    public function history(Request $request): Response
    {
        $status = in_array($request->query('status'), WaMessage::STATUSES, true) ? $request->query('status') : null;

        return Inertia::render('WhatsApp/History', [
            'messages' => WaMessage::with('lead:id,business_name,deleted_at')
                ->when($status, fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(30)->withQueryString()
                ->through(fn (WaMessage $m) => $m->toArray() + ['image' => $this->images->url($m->media_path)]),
            'status' => $status,
            'counts' => WaMessage::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'suppressions' => WaSuppression::latest('id')->limit(100)->get(['id', 'phone', 'created_at']),
            'mode' => $this->settings->activeMode(),
        ]);
    }

    public function suppress(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => 'required|string|max:30']);
        // Nomor dari riwayat sudah internasional; isian tangan (08…) dinormalisasi dulu.
        $digits = (string) preg_replace('/\D+/', '', $data['phone']);
        $phone = WaNumber::mobile($digits) ?? (preg_match('/^[1-9]\d{8,14}$/', $digits) ? $digits : null);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp tidak valid.']);
        }
        $this->outreach->suppress($phone, $request->user()->id);

        return back()->with('success', 'Nomor masuk daftar jangan hubungi.');
    }

    public function unsuppress(WaSuppression $suppression): RedirectResponse
    {
        $suppression->delete();

        return back()->with('success', 'Nomor dikeluarkan dari daftar jangan hubungi.');
    }

    public function saveTemplate(Request $request, string $key): RedirectResponse
    {
        abort_unless(in_array($key, $this->templates->keys(), true), 404);
        $data = $request->validate(['text' => 'required|string|min:10|max:'.WaTemplates::MAX_LENGTH]);
        $this->assertPlaceholders($data['text']);
        $this->templates->save($key, trim($data['text']));

        return redirect()->route('whatsapp.index', ['template_key' => $key])->with('success', 'Template disimpan.');
    }

    public function resetTemplate(string $key): RedirectResponse
    {
        abort_unless(in_array($key, $this->templates->keys(), true), 404);
        $this->templates->reset($key);

        return redirect()->route('whatsapp.index', ['template_key' => $key])->with('success', 'Template dikembalikan ke bawaan.');
    }

    private function assertPlaceholders(string $text): void
    {
        if ($unknown = $this->templates->unknownPlaceholders($text)) {
            throw ValidationException::withMessages(['text' => 'Placeholder tidak dikenal: {'.implode('}, {', $unknown).'}']);
        }
    }
}
