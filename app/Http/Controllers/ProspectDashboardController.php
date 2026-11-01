<?php

namespace App\Http\Controllers;

use App\Domain\Leads\Models\Lead;
use App\Domain\Outreach\Models\OutreachMessage;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Sales\Services\SalesWorkspace;
use App\Domain\Workflow\Services\PermissionGate;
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
                ['key' => 'places', 'label' => 'Google Places API key', 'ok' => filled(config('prospectai.google_places.key')), 'hint' => 'Isi PROSPECTAI_GOOGLE_PLACES_KEY untuk mencari bisnis.'],
                ['key' => 'ai', 'label' => 'Provider AI', 'ok' => filled(config('prospectai.claude.key')) || filled(config('prospectai.openai.key')) || filled(config('prospectai.opencode.key')), 'hint' => 'Opsional: tanpa AI, proposal dibuat dari hasil audit.'],
                ['key' => 'queue', 'label' => 'Queue worker', 'ok' => config('queue.default') !== 'sync', 'hint' => 'Jalankan php artisan queue:work agar crawl & audit berjalan.'],
                ['key' => 'services', 'label' => 'Katalog layanan & harga', 'ok' => Schema::hasTable('service_catalog') && DB::table('service_catalog')->where('is_active', true)->exists(), 'hint' => 'Atur harga layanan Anda di Sales → Services.'],
                ['key' => 'access', 'label' => 'Izin Otomasi & AI', 'ok' => app(PermissionGate::class)->allows($request->user()?->id, app(SalesWorkspace::class)->key(), 'workflow.view'), 'hint' => 'Menu Workflows/Approvals/Governance/Prompts butuh izin. Jalankan: php artisan prospectai:grant-permissions email@anda.com'],
                ['key' => 'mail', 'label' => 'Email pengirim (SMTP)', 'ok' => config('mail.default') !== 'log', 'hint' => 'Masih mode log: email tidak benar-benar terkirim.'],
            ],
        ]);
    }
}
