<?php

namespace App\Http\Controllers;

use App\Domain\AI\Services\BusinessAnalysisManager;
use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\CRM\Models\CrmActivity;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Services\ProspectFitScorer;
use App\Domain\WhatsApp\Models\WaMessage;
use App\Domain\WhatsApp\Services\WaImages;
use App\Domain\WhatsApp\Services\WaNumber;
use App\Domain\WhatsApp\Services\WaOutreach;
use App\Domain\WhatsApp\Services\WaSettings;
use App\Domain\WhatsApp\Services\WaTemplates;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class LeadController extends Controller
{
    private const STATUSES = ['new', 'audited', 'qualified', 'proposal_ready', 'contacted', 'replied', 'meeting', 'negotiation', 'won', 'lost'];

    public function index(Request $request, AutoCrawlPlanner $planner)
    {
        $sort = in_array($request->sort, ['score', 'newest', 'name'], true) ? $request->sort : 'score';
        $leads = Lead::query()
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('business_name', 'ilike', "%{$s}%")->orWhere('category', 'ilike', "%{$s}%")->orWhere('address', 'ilike', "%{$s}%")))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->band, fn ($q, $s) => $q->where('score_band', $s))
            ->when($request->website === 'none', fn ($q) => $q->whereNull('website_url'))
            ->when($request->website === 'has', fn ($q) => $q->whereNotNull('website_url'))
            ->when($sort === 'score', fn ($q) => $q->orderByDesc('lead_score')->orderByDesc('id'))
            ->when($sort === 'newest', fn ($q) => $q->latest())
            ->when($sort === 'name', fn ($q) => $q->orderBy('business_name'))
            ->paginate(15, ['id', 'business_name', 'category', 'city', 'address', 'website_url', 'phone', 'email', 'business_rating', 'lead_score', 'score_band', 'status', 'last_crawled_at', 'source_metadata'])
            ->withQueryString();
        $numbers = $leads->getCollection()->mapWithKeys(fn (Lead $l) => [$l->id => WaNumber::forLead($l)['number'] ?? null]);
        $invalid = array_flip(WaMessage::invalidPhones($numbers->filter()->values()->all()));
        $leads->through(fn (Lead $l) => $l->toArray() + ['wa_invalid' => isset($invalid[(string) $numbers[$l->id]])]);

        return Inertia::render('Leads/Index', [
            'leads' => $leads,
            'filters' => $request->only('search', 'status', 'band', 'website', 'sort'),
            'statuses' => self::STATUSES,
            'totals' => ['all' => Lead::count(), 'uncrawled' => $planner->status()['next_batch']],
        ]);
    }

    public function store(Request $request, ProspectFitScorer $scorer)
    {
        $data = $request->validate([
            'business_name' => 'required|string|max:255', 'website_url' => 'nullable|url|max:2048',
            'category' => 'nullable|string|max:120', 'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:60', 'city' => 'nullable|string|max:120',
            'country' => 'nullable|string|max:120', 'address' => 'nullable|string|max:1000',
        ]);
        $domain = ! empty($data['website_url']) ? strtolower(preg_replace('/^www\./', '', (string) parse_url($data['website_url'], PHP_URL_HOST))) : null;
        $lead = Lead::create($data + ['slug' => Str::slug($data['business_name']).'-'.Str::lower(Str::random(5)), 'domain' => $domain, 'source' => 'manual']);
        CrmActivity::create(['lead_id' => $lead->id, 'user_id' => $request->user()->id, 'type' => 'created', 'title' => 'Lead dibuat', 'occurred_at' => now()]);
        $scorer->score($lead);

        return redirect()->route('leads.show', $lead)->with('success', 'Lead ditambahkan.');
    }

    public function update(Request $request, Lead $lead, ProspectFitScorer $scorer)
    {
        $data = $request->validate([
            'business_name' => 'required|string|max:255', 'website_url' => 'nullable|url|max:2048',
            'category' => 'nullable|string|max:120', 'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:60', 'city' => 'nullable|string|max:120',
            'country' => 'nullable|string|max:120', 'address' => 'nullable|string|max:1000',
            'crawl_engine' => 'nullable|in:'.implode(',', config('prospectai.crawler.engines')),
        ]);
        $engine = $data['crawl_engine'] ?? null;
        unset($data['crawl_engine']);
        $data['domain'] = ! empty($data['website_url']) ? strtolower(preg_replace('/^www\./', '', (string) parse_url($data['website_url'], PHP_URL_HOST))) : null;
        if ($data['domain'] && Lead::where('domain', $data['domain'])->whereKeyNot($lead->id)->exists()) {
            return back()->withErrors(['website_url' => 'Website ini sudah dipakai lead lain.']);
        }
        if ($engine) {
            $meta = $lead->source_metadata ?? [];
            $meta['crawl_engine'] = $engine;
            $data['source_metadata'] = $meta;
        }
        $websiteChanged = ($data['website_url'] ?? null) !== $lead->website_url;
        $lead->update($data + ($websiteChanged ? ['last_crawled_at' => null] : []));
        CrmActivity::create(['lead_id' => $lead->id, 'user_id' => $request->user()->id, 'type' => 'updated', 'title' => 'Data lead diubah', 'occurred_at' => now()]);
        $scorer->score($lead->fresh());

        return back()->with('success', 'Lead diperbarui.');
    }

    /** Soft delete: the row stays in the database and can be restored; it disappears from every list. */
    public function destroy(Lead $lead)
    {
        if ($lead->proposals()->whereIn('status', ['sent', 'accepted'])->exists()) {
            return back()->with('error', 'Lead ini punya proposal yang sudah terkirim/diterima, jadi tidak bisa dihapus.');
        }
        $lead->delete();

        return redirect()->route('leads.index')->with('success', 'Lead dihapus.');
    }

    public function show(Request $request, Lead $lead)
    {
        $lead->load(['contacts', 'audits.findings', 'proposals', 'activities' => fn ($q) => $q->latest('occurred_at')->limit(20)]);

        return Inertia::render('Leads/Show', [
            'lead' => $lead,
            'recommendations' => DB::table('opportunity_recommendations')->where('lead_id', $lead->id)->where('status', 'suggested')->orderByDesc('opportunity_score')->limit(6)->get(['id', 'title', 'reason', 'priority', 'opportunity_score', 'service_key']),
            'statuses' => self::STATUSES,
            // So the "Buat proposal" button can say up front whether Claude writes the letter or the template is used.
            'proposalAi' => app(BusinessAnalysisManager::class)->readiness(),
            'whatsapp' => $this->whatsapp($lead, $request->user()),
        ]);
    }

    /**
     * Nomor, penghalang, dan pesan jadi per template untuk dialog kirim WhatsApp; null bila lead tidak punya nomor.
     *
     * @return array{phone:string,mode:string,blocked:?string,invalid:bool,templates:list<array{key:string,label:string,image:?string,message:string,missing:list<string>}>}|null
     */
    private function whatsapp(Lead $lead, User $user): ?array
    {
        $target = WaNumber::forLead($lead);
        if (! $target) {
            return null;
        }
        $templates = app(WaTemplates::class);
        $outreach = app(WaOutreach::class);
        $images = app(WaImages::class);
        $applicable = $outreach->applicableTemplates($lead, $target['number']);

        return [
            'phone' => $target['number'],
            'mode' => app(WaSettings::class)->activeMode(),
            'blocked' => $outreach->blockReason($target['number']),
            'invalid' => WaMessage::invalidPhones([$target['number']]) !== [],
            'templates' => array_map(
                fn (array $t) => ['key' => $t['key'], 'label' => $t['label'], 'image' => $images->url($images->path($t['key']))] + $templates->render($t['text'], $lead, $user->name),
                array_values(array_filter($templates->all(), fn (array $t) => in_array($t['key'], $applicable, true))),
            ),
        ];
    }

    public function crawl(Lead $lead, AutoCrawlPlanner $planner)
    {
        if (! $lead->website_url) {
            return back()->withErrors(['crawl' => 'Lead ini tidak punya website untuk di-crawl.']);
        }
        $planner->queue($lead);

        return back()->with('success', 'Crawl website dijadwalkan. Hasil audit muncul setelah worker selesai.');
    }

    /** Audit the highest-potential un-audited leads now, within the per-run and per-day caps. Own leads only; no external action. */
    public function crawlPending(AutoCrawlPlanner $planner)
    {
        $n = $planner->run();

        return back()->with($n ? 'success' : 'error', $n ? "{$n} website teratas dijadwalkan untuk audit." : 'Tidak ada yang dijadwalkan: batas harian tercapai atau tidak ada website yang memenuhi syarat.');
    }

    public function updateStatus(Request $request, Lead $lead)
    {
        $data = $request->validate(['status' => 'required|in:'.implode(',', self::STATUSES)]);
        $lead->update($data);
        CrmActivity::create(['lead_id' => $lead->id, 'user_id' => $request->user()->id, 'type' => 'status_changed', 'title' => 'Status diubah ke '.$data['status'], 'occurred_at' => now()]);

        return back()->with('success', 'Status lead diperbarui.');
    }

    public function rescore(Lead $lead, ProspectFitScorer $scorer)
    {
        $scorer->score($lead);

        return back()->with('success', 'Skor diperbarui.');
    }
}
