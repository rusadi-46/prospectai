<?php

namespace App\Http\Controllers;

use App\Domain\AI\Services\AiGate;
use App\Domain\AI\Services\BusinessAnalysisManager;
use App\Domain\CRM\Models\CrmActivity;
use App\Domain\Leads\Models\Lead;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Sales\Models\SalesTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class ProspectDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $openDeals = Schema::hasTable('sales_deals') ? DB::table('sales_deals')->whereNotIn('stage', ['won', 'lost']) : null;
        $won = Schema::hasTable('sales_deals') ? DB::table('sales_deals')->where('stage', 'won') : null;

        return Inertia::render('ProspectAI/Overview', [
            // What needs doing today, and what clients just did: the two things that turn prospects into clients.
            'followUps' => SalesTask::with('lead:id,business_name,phone')->where('status', 'open')
                ->where('due_at', '<=', now()->endOfDay())->orderBy('due_at')->limit(8)
                ->get(['id', 'lead_id', 'type', 'title', 'description', 'due_at']),
            'clientActivity' => CrmActivity::query()
                ->whereIn('type', ['proposal_viewed', 'proposal_accept', 'proposal_call', 'proposal_question', 'proposal_decline', 'inbound_audit'])
                ->join('leads', 'leads.id', '=', 'crm_activities.lead_id')->latest('crm_activities.occurred_at')->limit(6)
                ->get(['crm_activities.id', 'crm_activities.lead_id', 'crm_activities.type', 'crm_activities.title', 'crm_activities.description', 'crm_activities.occurred_at', 'leads.business_name']),
            'metrics' => [
                'leads' => Lead::count(),
                'newThisWeek' => Lead::where('created_at', '>=', now()->subDays(7))->count(),
                'hot' => Lead::whereIn('score_band', ['high', 'medium'])->whereNotIn('status', ['won', 'lost'])->count(),
                'withContact' => Lead::where(fn ($q) => $q->whereNotNull('email')->orWhereNotNull('phone'))->count(),
                'proposals' => Proposal::count(),
                'pendingApproval' => OutreachMessage::where('status', 'draft')->count(),
                'sent' => OutreachMessage::where('status', 'sent')->count(),
                'openValue' => $openDeals ? (float) $openDeals->sum('deal_value') : 0,
                'wonValue' => $won ? (float) $won->sum('deal_value') : 0,
            ],
            'goal' => [
                'target' => 10,
                'minimum' => 5,
                'found' => Lead::whereNotNull('website_url')->count(),
                'audited' => Lead::whereHas('audits')->count(),
                'contactable' => Lead::whereNotNull('website_url')
                    ->where(fn ($q) => $q->whereNotNull('email')->orWhereNotNull('phone'))->count(),
            ],
            'topProspects' => Lead::whereNotIn('status', ['won', 'lost', 'contacted', 'replied', 'meeting', 'negotiation'])
                ->orderByDesc('lead_score')->limit(6)
                ->get(['id', 'business_name', 'category', 'city', 'website_url', 'phone', 'lead_score', 'score_band', 'status']),
            'pipeline' => Lead::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'readiness' => [
                ['key' => 'places', 'label' => 'Google Business (opsional)', 'ok' => filled(config('prospectai.google_places.key')), 'hint' => 'Opsional. Isi PROSPECTAI_GOOGLE_PLACES_KEY untuk mode Google Business; mode Otomatis dan Tempel URL tidak membutuhkannya.'],
                $this->aiReadiness(),
                ['key' => 'queue', 'label' => 'Queue worker', 'ok' => config('queue.default') !== 'sync', 'hint' => 'Jalankan php artisan queue:work agar crawl & audit berjalan.'],
                ['key' => 'services', 'label' => 'Katalog layanan & harga', 'ok' => Schema::hasTable('service_catalog') && DB::table('service_catalog')->where('is_active', true)->exists(), 'hint' => 'Atur harga layanan Anda di Sales → Services.'],
                ['key' => 'mail', 'label' => 'Email pengirim (SMTP)', 'ok' => config('mail.default') !== 'log', 'hint' => 'Masih mode log: email tidak benar-benar terkirim.'],
            ],
        ]);
    }

    /** Ready = backend reachable AND switched on in Settings; the hint names the active mode so it can be checked at a glance. */
    private function aiReadiness(): array
    {
        $ai = app(BusinessAnalysisManager::class)->describe();
        $mode = $ai['provider'] === 'claude'
            ? 'Claude '.($ai['transport'] === 'cli' ? "CLI · {$ai['model']} · profil {$ai['profile']}" : "API · {$ai['model']}")
            : "{$ai['provider']} · {$ai['model']}";
        $status = app(AiGate::class)->status();

        [$ok, $hint] = match (true) {
            ! $ai['available'] => [false, $ai['transport'] === 'cli'
                ? "{$mode}: CLI tidak ditemukan. Jalankan php artisan prospectai:claude-check."
                : "{$mode}: API key belum diisi."],
            ! $status['enabled'] => [false, "{$mode} siap, tetapi AI masih dimatikan di Integrasi. Tanpa AI, proposal dibuat dari template audit."],
            $status['blocked_reason'] !== null => [false, "{$mode}: {$status['blocked_reason']}"],
            default => [true, "{$mode} · sisa ".number_format($status['remaining'], 0, ',', '.').' token sebelum batas.'],
        };

        return ['key' => 'ai', 'label' => 'AI (analisis & proposal)', 'ok' => $ok, 'hint' => $hint];
    }
}
