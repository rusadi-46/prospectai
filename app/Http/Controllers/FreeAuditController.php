<?php

namespace App\Http\Controllers;

use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\Crawling\Services\ReachabilityExtractor;
use App\Domain\CRM\Models\CrmActivity;
use App\Domain\Discovery\Services\ClaudeBusinessFinder;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Services\ProspectFitScorer;
use App\Domain\Proposals\Services\CompanyProfile;
use App\Domain\Proposals\Services\ProposalTemplateBuilder;
use App\Support\Security\PublicUrlGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inbound lead capture: a visitor enters their website and contact, the site is crawled and audited like any lead,
 * and they get a plain-language summary. The sales team sees a new lead with contact details already filled in.
 * Abuse limits: honeypot, minimum fill time, 3 requests/hour per IP, a global daily ceiling, and the crawler's own
 * public-address guard (no internal hosts, robots.txt, page/size/time limits).
 */
class FreeAuditController extends Controller
{
    private const TTL_DAYS = 30;

    public function form(CompanyProfile $company)
    {
        abort_unless(config('prospectai.free_audit.enabled'), 404);

        return response()->view('public.free-audit', [
            'mode' => 'form', 'company' => $company->get(), 'started' => Crypt::encryptString((string) now()->timestamp),
        ])->header('X-Robots-Tag', 'noindex');
    }

    public function submit(Request $request, AutoCrawlPlanner $planner, ProspectFitScorer $scorer)
    {
        abort_unless(config('prospectai.free_audit.enabled'), 404);
        $data = $request->validate([
            'website' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:160'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'consent' => ['accepted'],
            'company_site' => ['prohibited'],   // honeypot
            'started' => ['required', 'string'],
        ], ['consent.accepted' => 'Centang persetujuan agar kami boleh memeriksa website dan menghubungi Anda.']);

        // Bots submit instantly; people need a few seconds to fill four fields.
        try {
            $started = (int) Crypt::decryptString($data['started']);
        } catch (\Throwable) {
            $started = 0;
        }
        if ($started === 0 || now()->timestamp - $started < 4) {
            throw ValidationException::withMessages(['website' => 'Coba kirim lagi dalam beberapa detik.']);
        }

        $site = ClaudeBusinessFinder::normalize($data['website'], $data['name']);
        if (! $site) {
            throw ValidationException::withMessages(['website' => 'Masukkan alamat website bisnis Anda, mis. tokoanda.co.id.']);
        }
        try {
            app(PublicUrlGuard::class)->validate($site['url']);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['website' => 'Website ini tidak bisa kami periksa. Pastikan alamatnya benar dan bisa dibuka publik.']);
        }

        $whatsapp = filled($data['whatsapp'] ?? null) ? ReachabilityExtractor::normalize($data['whatsapp']) : null;
        $token = Str::random(32);
        $lead = Lead::where('domain', $site['domain'])->first();
        $inbound = ['name' => $data['name'], 'email' => strtolower($data['email']), 'whatsapp' => $whatsapp, 'requested_at' => now()->toIso8601String()];
        if (! $lead) {
            $lead = Lead::create([
                'business_name' => $site['name'] !== $site['domain'] ? $site['name'] : $site['domain'],
                'slug' => Str::slug($site['domain']).'-'.Str::lower(Str::random(5)),
                'website_url' => $site['url'], 'domain' => $site['domain'], 'source' => 'inbound_audit', 'status' => 'new',
                'country' => config('prospectai.default_country'), 'email' => $inbound['email'],
                'phone' => $whatsapp ? '+'.$whatsapp : null,
                'source_metadata' => ['inbound' => $inbound, 'crawl_engine' => config('prospectai.crawler.engine', 'builtin')],
            ]);
        } else {
            $meta = $lead->source_metadata ?? [];
            $meta['inbound'] = $inbound;
            $lead->update(array_filter([
                'source_metadata' => $meta, 'email' => $lead->email ?: $inbound['email'], 'phone' => $lead->phone ?: ($whatsapp ? '+'.$whatsapp : null),
            ]));
        }
        $lead->contacts()->firstOrCreate(['email' => $inbound['email']], [
            'name' => $data['name'], 'contact_type' => 'named', 'verification_status' => 'unverified', 'source_url' => route('free-audit.form'), 'is_primary' => false,
        ]);
        CrmActivity::create([
            'lead_id' => $lead->id, 'type' => 'inbound_audit', 'title' => 'Permintaan audit gratis dari website',
            'description' => trim("{$data['name']} · {$inbound['email']}".($whatsapp ? " · WA +{$whatsapp}" : '')), 'occurred_at' => now(),
        ]);
        $scorer->score($lead);

        // Inbound requests do not use up the internal daily audit allowance; a recent audit is reused.
        $fresh = $lead->audits()->where('created_at', '>=', now()->subDays(7))->exists();
        if (! $fresh) {
            $planner->queue($lead, 0, false);
        }
        Cache::put('free-audit:'.$token, $lead->id, now()->addDays(self::TTL_DAYS));

        return redirect()->route('free-audit.result', $token);
    }

    public function result(string $token, CompanyProfile $company, ProposalTemplateBuilder $builder)
    {
        abort_unless(ctype_alnum($token) && strlen($token) === 32, 404);
        $lead = Lead::find(Cache::get('free-audit:'.$token));
        abort_unless($lead, 404);

        $audit = $lead->audits()->latest()->first();
        $problems = [];
        if ($audit) {
            // Same plain-language wording as the proposal; prices and internal notes are not shown here.
            $problems = array_slice($builder->build($lead, 'id')['content']['problems'] ?? [], 0, 4);
        }

        return response()->view('public.free-audit', [
            'mode' => 'result', 'company' => $company->get(), 'lead' => $lead, 'audit' => $audit, 'problems' => $problems,
        ])->header('X-Robots-Tag', 'noindex');
    }
}
