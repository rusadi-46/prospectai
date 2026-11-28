<?php

namespace App\Http\Controllers;

use App\Domain\AI\Services\AiBudgetExceededException;
use App\Domain\AI\Services\AiDisabledException;
use App\Domain\AI\Services\BusinessAnalysisManager;
use App\Domain\AI\Services\ClaudeClient;
use App\Domain\Leads\Models\Lead;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Services\ProposalAiWriter;
use App\Domain\Proposals\Services\ProposalCopy;
use App\Domain\Proposals\Services\ProposalGenerator;
use App\Domain\Proposals\Services\ProposalSharing;
use App\Domain\Sales\Services\ProposalPricingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Throwable;

class ProposalController extends Controller
{
    private const UPLOAD_MAX_KB = 10240;

    /** Files a user may attach as "their own" proposal. Checked by content (finfo), not just by extension. */
    private function uploadRule(): array
    {
        return ['required', 'file', 'max:'.$this->uploadLimitKb(), 'mimes:pdf,doc,docx,ppt,pptx,odt'];
    }

    /** The real ceiling: our 10 MB policy, or what PHP itself accepts, whichever is smaller. */
    private function uploadLimitKb(): int
    {
        $bytes = fn (string $v) => (int) (match (strtolower(substr(trim($v), -1))) {
            'g' => (int) $v * 1024 ** 3, 'm' => (int) $v * 1024 ** 2, 'k' => (int) $v * 1024, default => (int) $v,
        });
        $php = min($bytes((string) ini_get('upload_max_filesize')) ?: PHP_INT_MAX, $bytes((string) ini_get('post_max_size')) ?: PHP_INT_MAX);

        return (int) max(1, min(self::UPLOAD_MAX_KB, intdiv($php, 1024)));
    }

    public function index()
    {
        return Inertia::render('Proposals/Index', [
            'proposals' => Proposal::with('items', 'lead:id,business_name')->latest()->paginate(15),
            'leads' => Lead::orderBy('business_name')->limit(500)->get(['id', 'business_name']),
            'uploadLimitMb' => round($this->uploadLimitKb() / 1024, 1),
        ]);
    }

    public function generate(Request $request, Lead $lead, BusinessAnalysisManager $manager, ProposalGenerator $generator)
    {
        $opts = $request->validate(['mode' => ['nullable', Rule::in(['auto', 'template'])], 'locale' => ['nullable', Rule::in(ProposalCopy::LOCALES)]]);
        $locale = $opts['locale'] ?? 'id';
        $templateOnly = ($opts['mode'] ?? 'auto') === 'template';

        // One open draft per lead. Opening it is the right action; a second one would only be a duplicate.
        if ($existing = $this->openDraft($lead)) {
            return redirect()->route('proposals.show', $existing)
                ->with('success', 'Lead ini sudah punya draf proposal. Edit draf tersebut, atau setujui dulu sebelum membuat yang baru.');
        }

        // Stops a double-click / parallel request while the first one is still analysing (AI calls can take seconds).
        $lock = Cache::lock('proposal-generate:'.$lead->id, 180);   // a full letter through the CLI can take a minute
        if (! $lock->get()) {
            return back()->with('error', 'Proposal untuk lead ini sedang dibuat. Tunggu sebentar.');
        }

        try {
            $note = null;
            if ($templateOnly) {
                try {
                    $proposal = $generator->fromTemplate($lead, $locale, $request->user()?->name);
                } catch (UniqueConstraintViolationException) {
                    return redirect()->route('proposals.show', $this->openDraft($lead))->with('success', 'Draf proposal untuk lead ini sudah ada.');
                }

                // "Tulis manual": the letter is pre-filled from the audit findings, then edited by hand.
                return redirect()->route('proposals.edit', $proposal)->with('success', 'Draf surat terisi dari temuan audit (tanpa AI). Sesuaikan isinya, simpan, lalu setujui.');
            }
            $ai = $manager->describe();
            try {
                try {
                    if ($ai['provider'] === 'claude') {
                        // One AI call: Claude writes the letter; prices, scope and timeline come from the template.
                        $proposal = $generator->fromAi($lead, $locale, $request->user()?->name);
                        $note = "Proposal penawaran ditulis oleh Claude ({$ai['model']}). Baca sekali, sesuaikan bila perlu, lalu setujui.";
                    } else {
                        // Other providers keep the analysis-based draft.
                        $proposal = $generator->generate($lead, $manager->analyzeAndStore($lead)['analysis']);
                    }
                } catch (AiDisabledException|AiBudgetExceededException $e) {
                    // Expected and free: AI is off or a token cap is reached.
                    $proposal = $generator->fromTemplate($lead, $locale, $request->user()?->name);
                    $note = 'Proposal dibuat dari template hasil audit (tanpa AI, tanpa biaya token). '.$e->getMessage();
                } catch (UniqueConstraintViolationException $e) {
                    throw $e;
                } catch (Throwable $e) {
                    // CLI/provider trouble must not block the sales workflow: build the proposal from audit evidence.
                    report($e);
                    $proposal = $generator->fromTemplate($lead, $locale, $request->user()?->name);
                    $note = 'AI gagal, jadi proposal dibuat dari template hasil audit: '.Str::limit($e->getMessage(), 120);
                }
            } catch (UniqueConstraintViolationException) {
                // Lost a race against another request: the database index guarantees a single open draft.
                return redirect()->route('proposals.show', $this->openDraft($lead))->with('success', 'Draf proposal untuk lead ini sudah ada.');
            }

            return redirect()->route('proposals.show', $proposal)->with('success', $note ?? 'Proposal draft dibuat. Tinjau sebelum disetujui.');
        } finally {
            $lock->release();
        }
    }

    private function openDraft(Lead $lead): ?Proposal
    {
        return Proposal::where('lead_id', $lead->id)->where('status', 'draft')->latest('id')->first();
    }

    public function show(Proposal $proposal)
    {
        return Inertia::render('Proposals/Show', [
            'proposal' => $proposal->load('items', 'lead.contacts'),
            'canDelete' => $this->deletable($proposal),
            'uploadLimitMb' => round($this->uploadLimitKb() / 1024, 1),
            // Online link + what the client did with it.
            'sharing' => [
                'url' => $proposal->shareUrl(),
                'can_share' => in_array($proposal->status, ['approved', 'sent', 'accepted', 'rejected'], true),
                'views' => (int) $proposal->view_count,
                'unique_visitors' => $proposal->events()->where('type', 'viewed')->distinct('visitor_hash')->count('visitor_hash'),
                'first_viewed_at' => $proposal->first_viewed_at?->toIso8601String(),
                'last_viewed_at' => $proposal->last_viewed_at?->toIso8601String(),
                'response' => $proposal->client_response,
                'responded_at' => $proposal->client_responded_at?->toIso8601String(),
                'events' => $proposal->events()->where('type', '!=', 'viewed')->latest('id')->limit(10)
                    ->get(['type', 'name', 'message', 'created_at']),
            ],
        ]);
    }

    /** Create the client link (approved proposals). Counts as "sent" and schedules the H+3 / H+7 follow-ups. */
    public function share(Request $request, Proposal $proposal, ProposalSharing $sharing)
    {
        abort_unless(in_array($proposal->status, ['approved', 'sent', 'accepted', 'rejected'], true), 409, 'Setujui proposal dulu sebelum membagikan link.');
        $sharing->share($proposal, $request->user()?->id);

        return back()->with('success', 'Link proposal siap dibagikan. Follow-up hari ke-3 dan ke-7 sudah dijadwalkan.');
    }

    public function edit(Proposal $proposal)
    {
        abort_unless($proposal->status === 'draft', 409, 'Hanya proposal berstatus draf yang bisa diedit.');

        return Inertia::render('Proposals/Edit', [
            'proposal' => $proposal->load('items', 'lead:id,business_name'),
            'ai' => app(BusinessAnalysisManager::class)->readiness(),
        ]);
    }

    public function update(Request $request, Proposal $proposal, ProposalPricingService $pricing)
    {
        abort_unless($proposal->status === 'draft', 409, 'Hanya proposal berstatus draf yang bisa diedit.');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'valid_until' => ['nullable', 'date'],
            'executive_summary' => ['nullable', 'string', 'max:8000'],
            'current_assessment' => ['nullable', 'array', 'max:50'],
            'current_assessment.*' => ['string', 'max:1000'],
            'opportunities' => ['nullable', 'array', 'max:50'],
            'opportunities.*' => ['string', 'max:1000'],
            'investment_note' => ['nullable', 'string', 'max:2000'],
            'next_steps' => ['nullable', 'array', 'max:20'],
            'next_steps.*' => ['string', 'max:1000'],
            'assumptions' => ['nullable', 'array', 'max:20'],
            'assumptions.*' => ['string', 'max:1000'],
            'locale' => ['nullable', Rule::in(ProposalCopy::LOCALES)],
            // Offer-letter sections (AI proposals); absent for template drafts.
            'opening' => ['nullable', 'string', 'max:2000'],
            'background' => ['nullable', 'string', 'max:4000'],
            'closing' => ['nullable', 'string', 'max:2000'],
            'problems' => ['nullable', 'array', 'max:8'],
            'problems.*.title' => ['required', 'string', 'max:200'],
            'problems.*.explanation' => ['nullable', 'string', 'max:1500'],
            'problems.*.impact' => ['nullable', 'string', 'max:800'],
            'problems.*.severity' => ['nullable', Rule::in(['high', 'medium', 'low'])],
            'solutions' => ['nullable', 'array', 'max:8'],
            'solutions.*.title' => ['required', 'string', 'max:200'],
            'solutions.*.explanation' => ['nullable', 'string', 'max:1500'],
            'solutions.*.result' => ['nullable', 'string', 'max:800'],
            'solutions.*.service_key' => ['nullable', 'string', 'max:60'],
            'solutions.*.points' => ['nullable', 'array', 'max:10'],
            'solutions.*.points.*' => ['string', 'max:200'],
            'phases' => ['nullable', 'array', 'max:12'],
            'phases.*.period' => ['required', 'string', 'max:80'],
            'phases.*.phase' => ['required', 'string', 'max:160'],
            'phases.*.deliverables' => ['nullable', 'string', 'max:600'],
            'scope_of_work' => ['nullable', 'string', 'max:15000'],
            'timeline' => ['nullable', 'string', 'max:180'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.service_name' => ['required', 'string', 'max:180'],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        $items = $data['items'] ?? [];
        $totals = $pricing->calculate($items, (float) ($data['discount_amount'] ?? 0), (float) ($data['tax_rate'] ?? 0));
        $content = $proposal->content ?? [];
        foreach (['executive_summary', 'current_assessment', 'opportunities', 'investment_note', 'next_steps', 'assumptions', 'locale'] as $k) {
            if (array_key_exists($k, $data)) {
                $content[$k] = is_array($data[$k]) ? array_values(array_filter(array_map('trim', $data[$k]), fn ($v) => $v !== '')) : $data[$k];
            }
        }
        foreach (['opening', 'background', 'closing'] as $k) {
            if (array_key_exists($k, $data)) {
                $content[$k] = trim((string) $data[$k]);
            }
        }
        $rows = fn (array $list, array $keys) => array_values(array_map(
            fn ($r) => array_map(fn ($k) => trim((string) ($r[$k] ?? '')), array_combine($keys, $keys)), $list
        ));
        if (array_key_exists('problems', $data)) {
            $content['problems'] = array_map(
                fn ($p, $raw) => $p + ['severity' => in_array($raw['severity'] ?? null, ['high', 'medium', 'low'], true) ? $raw['severity'] : 'medium'],
                $rows($data['problems'] ?? [], ['title', 'explanation', 'impact']), array_values($data['problems'] ?? [])
            );
        }
        if (array_key_exists('solutions', $data)) {
            $content['solutions'] = array_map(
                fn ($sol, $raw) => $sol + ['points' => array_values(array_filter(array_map('trim', $raw['points'] ?? [])))],
                $rows($data['solutions'] ?? [], ['service_key', 'title', 'explanation', 'result']), array_values($data['solutions'] ?? [])
            );
        }
        if (array_key_exists('phases', $data)) {
            $content['phases'] = $rows($data['phases'] ?? [], ['period', 'phase', 'deliverables']);
        }
        // Keep the older keys in step, so lists, exports and the email draft show the edited text.
        if (array_key_exists('problems', $data) || array_key_exists('solutions', $data)) {
            $content['executive_summary'] = $content['background'] ?? ($content['executive_summary'] ?? '');
            $content['current_assessment'] = array_map(fn ($p) => trim($p['title'].' — '.$p['explanation'], ' —'), $content['problems'] ?? []);
            $content['opportunities'] = array_map(fn ($p) => trim($p['title'].' — '.$p['explanation'], ' —'), $content['solutions'] ?? []);
        }

        DB::transaction(function () use ($proposal, $data, $items, $totals, $content) {
            $proposal->update([
                'title' => $data['title'], 'valid_until' => $data['valid_until'] ?? null, 'content' => $content,
                'scope_of_work' => $data['scope_of_work'] ?? null, 'timeline' => $data['timeline'] ?? null, 'notes' => $data['notes'] ?? null,
                ...$totals,
            ]);
            $proposal->items()->delete();
            foreach ($items as $item) {
                $proposal->items()->create([
                    'service_name' => $item['service_name'], 'description' => $item['description'] ?? null,
                    'quantity' => (int) $item['quantity'], 'unit_price' => (float) $item['unit_price'],
                    'subtotal' => round((int) $item['quantity'] * (float) $item['unit_price'], 2),
                ]);
            }
        });

        return redirect()->route('proposals.show', $proposal)->with('success', 'Proposal diperbarui.');
    }

    /** Rebuild a draft from the template in the chosen language. Replaces its text and price lines. */
    public function applyTemplate(Request $request, Proposal $proposal, ProposalGenerator $generator)
    {
        abort_unless($proposal->status === 'draft', 409, 'Hanya proposal berstatus draf yang bisa diubah.');
        $data = $request->validate(['locale' => ['required', Rule::in(ProposalCopy::LOCALES)]]);
        $generator->reapplyTemplate($proposal, $data['locale']);

        return redirect()->route('proposals.edit', $proposal)->with('success', 'Template diterapkan ('.strtoupper($data['locale']).'). Edit sesuai kebutuhan lalu simpan.');
    }

    /** "Tulis ulang dengan AI" on the Edit page: new narrative, same items, prices, scope and timeline. */
    public function aiRewrite(Request $request, Proposal $proposal, ProposalAiWriter $writer)
    {
        abort_unless($proposal->status === 'draft', 409, 'Hanya proposal berstatus draf yang bisa diubah.');
        $data = $request->validate(['instruction' => ['nullable', 'string', 'max:500']]);

        return $this->withAiLock($proposal, function () use ($proposal, $writer, $data) {
            $w = $writer->rewrite($proposal, $data['instruction'] ?? null);
            if ($w['problems'] === [] && $w['solutions'] === [] && $w['opening'] === '') {
                return back()->with('error', 'AI tidak menghasilkan isi yang bisa dipakai. Coba lagi atau ubah instruksinya.');
            }
            $c = $proposal->content ?? [];
            foreach (['opening', 'background', 'problems', 'solutions', 'closing'] as $k) {
                $c[$k] = $w[$k] ?: ($c[$k] ?? ($k === 'problems' || $k === 'solutions' ? [] : ''));
            }
            if ($w['next_steps']) {
                $c['next_steps'] = $w['next_steps'];
            }
            $c['executive_summary'] = $c['background'];
            $c['current_assessment'] = array_map(fn ($p) => $p['title'].' — '.$p['explanation'], $c['problems']);
            $c['opportunities'] = array_map(fn ($p) => $p['title'].' — '.$p['explanation'], $c['solutions']);
            $c['generated_by'] = 'ai';
            $c['ai_model'] = 'claude:'.app(ClaudeClient::class)->model();
            unset($c['ai_review']);   // the review no longer matches the new text
            $proposal->update(['content' => $c]);

            return redirect()->route('proposals.edit', $proposal)->with('success', 'Isi surat ditulis ulang oleh AI. Item harga, lingkup, dan jadwal tidak diubah.');
        });
    }

    /** "Periksa dengan AI": advisory pre-send check, stored on the draft so the Edit page can show it. */
    public function aiReview(Proposal $proposal, ProposalAiWriter $writer)
    {
        abort_unless($proposal->status === 'draft', 409, 'Hanya proposal berstatus draf yang bisa diperiksa.');

        return $this->withAiLock($proposal, function () use ($proposal, $writer) {
            $review = $writer->review($proposal);
            $proposal->update(['content' => array_merge($proposal->content ?? [], ['ai_review' => $review + ['at' => now()->toIso8601String()]])]);

            return redirect()->route('proposals.edit', $proposal)->with('success', $review['issues'] === []
                ? 'AI tidak menemukan masalah. Proposal siap disetujui.'
                : count($review['issues']).' catatan dari AI. Lihat panel "Hasil pemeriksaan AI".');
        });
    }

    /** One AI action per proposal at a time; AI off / cap reached / CLI errors become a friendly message. */
    private function withAiLock(Proposal $proposal, \Closure $action)
    {
        $lock = Cache::lock('proposal-ai:'.$proposal->id, 180);
        if (! $lock->get()) {
            return back()->with('error', 'AI masih memproses proposal ini. Tunggu sebentar.');
        }
        try {
            return $action();
        } catch (AiDisabledException|AiBudgetExceededException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'AI gagal: '.Str::limit($e->getMessage(), 140));
        } finally {
            $lock->release();
        }
    }

    public function approve(Request $request, Proposal $proposal)
    {
        abort_unless($proposal->status === 'draft', 409);
        $proposal->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);

        return back()->with('success', 'Proposal disetujui.');
    }

    /** Take an approved proposal back to draft (e.g. to correct it). Allowed only while the lead has no other open draft. */
    public function reopen(Proposal $proposal)
    {
        abort_unless($proposal->status === 'approved', 409);
        if (Proposal::where('lead_id', $proposal->lead_id)->where('status', 'draft')->exists()) {
            return back()->with('error', 'Lead ini sudah punya draf lain. Selesaikan atau hapus draf itu dulu.');
        }
        $proposal->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);

        return redirect()->route('proposals.edit', $proposal)->with('success', 'Proposal dikembalikan ke draf.');
    }

    private function deletable(Proposal $proposal): bool
    {
        return ! in_array($proposal->status, ['sent', 'accepted'], true)
            && ! DB::table('outreach_messages')->where('proposal_id', $proposal->id)->where('status', 'sent')->exists();
    }

    public function destroy(Proposal $proposal)
    {
        abort_unless($this->deletable($proposal), 409, 'Proposal yang sudah terkirim atau diterima tidak bisa dihapus.');
        DB::transaction(function () use ($proposal) {
            // Pending email drafts for a proposal that no longer exists would be orphans.
            DB::table('outreach_messages')->where('proposal_id', $proposal->id)->whereIn('status', ['draft', 'approved'])->delete();
            $proposal->delete(); // soft delete: recoverable from the database
        });

        return redirect()->route('proposals.index')->with('success', 'Proposal dihapus.');
    }

    // ── Uploaded proposal file ─────────────────────────────────────────

    public function storeUpload(Request $request)
    {
        $data = $request->validate([
            'lead_id' => ['required', 'integer', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:180'],
            'file' => $this->uploadRule(),
        ]);
        $lead = Lead::findOrFail($data['lead_id']);
        if ($existing = $this->openDraft($lead)) {
            return redirect()->route('proposals.show', $existing)
                ->with('error', 'Lead ini sudah punya draf proposal. Lampirkan file ke draf itu, atau setujui dulu.');
        }

        try {
            $proposal = Proposal::create([
                'lead_id' => $lead->id, 'proposal_number' => 'PA-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
                'title' => $data['title'], 'content' => ['generated_by' => 'uploaded_file'], 'total_amount' => 0, 'currency' => 'IDR', 'status' => 'draft',
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'Lead ini sudah punya draf proposal.');
        }
        $this->attach($proposal, $request->file('file'));

        return redirect()->route('proposals.show', $proposal)->with('success', 'Proposal diunggah sebagai draf. Tinjau lalu setujui.');
    }

    public function attachment(Request $request, Proposal $proposal)
    {
        abort_unless($proposal->status === 'draft', 409, 'File hanya bisa diganti saat proposal berstatus draf.');
        $request->validate(['file' => $this->uploadRule()]);
        $this->attach($proposal, $request->file('file'));

        return back()->with('success', 'File proposal diunggah.');
    }

    public function removeAttachment(Proposal $proposal)
    {
        abort_unless($proposal->status === 'draft', 409);
        if ($proposal->attachment_path) {
            Storage::disk('local')->delete($proposal->attachment_path);
        }
        $proposal->update(['attachment_path' => null, 'attachment_name' => null, 'attachment_mime' => null, 'attachment_size' => null]);

        return back()->with('success', 'File proposal dihapus.');
    }

    public function download(Proposal $proposal)
    {
        abort_unless($proposal->attachment_path && Storage::disk('local')->exists($proposal->attachment_path), 404);

        // Always a download, never rendered inline, so an uploaded file can never run as a page in our origin.
        return Storage::disk('local')->download($proposal->attachment_path, $proposal->attachment_name ?: 'proposal', [
            'Content-Disposition' => 'attachment; filename="'.addslashes($proposal->attachment_name ?: 'proposal').'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function attach(Proposal $proposal, $file): void
    {
        $old = $proposal->attachment_path;
        // Stored under a random name on the private disk; the original name is only kept for display/download.
        $path = $file->store('proposals/'.$proposal->id, 'local');
        $proposal->update([
            'attachment_path' => $path,
            'attachment_name' => Str::limit(preg_replace('/[^\w.\- ()]+/u', '_', $file->getClientOriginalName()), 150, ''),
            'attachment_mime' => $file->getMimeType(),
            'attachment_size' => $file->getSize(),
        ]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }
}
