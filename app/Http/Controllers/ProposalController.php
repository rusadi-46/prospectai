<?php

namespace App\Http\Controllers;

use App\Domain\AI\Services\AiBudgetExceededException;
use App\Domain\AI\Services\AiDisabledException;
use App\Domain\AI\Services\BusinessAnalysisManager;
use App\Domain\Leads\Models\Lead;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Services\ProposalGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

class ProposalController extends Controller
{
    public function index()
    {
        return Inertia::render('Proposals/Index', ['proposals' => Proposal::with('items', 'lead:id,business_name')->latest()->paginate(15)]);
    }

    public function generate(Lead $lead, BusinessAnalysisManager $manager, ProposalGenerator $generator)
    {
        $note = null;
        try {
            $result = $manager->analyze($lead);
            $analysis = $result['analysis'];
            $provider = $result['provider'];
            if (! $result['cached']) {
                $lead->opportunityAnalyses()->create([
                    'input_hash' => $result['input_hash'], 'provider' => $provider, 'model' => config("prospectai.{$provider}.model"), 'analysis' => $analysis,
                    'business_summary' => $analysis['business_summary'] ?? null,
                    'confidence' => (int) round(((float) ($analysis['confidence'] ?? 0)) * (($analysis['confidence'] ?? 0) <= 1 ? 100 : 1)),
                ]);
            }
        } catch (AiDisabledException|AiBudgetExceededException $e) {
            // Expected and free: AI is off or the monthly cap is reached.
            $analysis = $this->analysisFromAudit($lead);
            $note = 'Proposal dibuat dari hasil audit (tanpa AI, tanpa biaya token). '.$e->getMessage();
        } catch (Throwable $e) {
            // No AI key / provider outage must not block the sales workflow: build the proposal from audit evidence.
            report($e);
            $analysis = $this->analysisFromAudit($lead);
            $note = 'Proposal dibuat dari hasil audit (tanpa AI): '.Str::limit($e->getMessage(), 120);
        }

        $proposal = $generator->generate($lead, $analysis);

        return redirect()->route('proposals.show', $proposal)->with('success', $note ?? 'Proposal draft dibuat. Tinjau sebelum disetujui.');
    }

    /** Deterministic analysis from stored evidence only; nothing is invented. */
    private function analysisFromAudit(Lead $lead): array
    {
        $audit = DB::table('website_audits')->where('lead_id', $lead->id)->latest('id')->first();
        $issues = $audit ? DB::table('audit_findings')->where('website_audit_id', $audit->id)
            ->orderByRaw("case severity when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")->limit(8)->get(['title', 'severity', 'recommendation'])
            ->map(fn ($f) => "[{$f->severity}] {$f->title}".($f->recommendation ? " — {$f->recommendation}" : ''))->all() : [];
        $recs = DB::table('opportunity_recommendations')->where('lead_id', $lead->id)->where('status', 'suggested')
            ->orderByDesc('opportunity_score')->limit(6)->get(['title', 'reason', 'service_key']);

        $summary = $lead->website_url
            ? ($audit ? "Ringkasan berdasarkan audit otomatis website {$lead->website_url} (skor {$audit->overall_score}/100)." : "Website {$lead->website_url} belum diaudit; ringkasan ini terbatas.")
            : "{$lead->business_name} belum memiliki website pada profil publik yang ditemukan.";

        return [
            'business_summary' => $summary,
            'identified_issues' => $issues ?: ($lead->website_url ? [] : ['Belum ada website pada profil Google Business.']),
            'opportunities' => $recs->map(fn ($r) => $r->title.($r->reason ? ": {$r->reason}" : ''))->all(),
            'recommended_services' => $recs->pluck('service_key')->unique()->values()->all() ?: ($lead->website_url ? [] : ['website_development', 'local_seo']),
        ];
    }

    public function show(Proposal $proposal)
    {
        return Inertia::render('Proposals/Show', ['proposal' => $proposal->load('items', 'lead.contacts')]);
    }

    public function approve(Request $request, Proposal $proposal)
    {
        $proposal->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);

        return back()->with('success', 'Proposal disetujui.');
    }
}
