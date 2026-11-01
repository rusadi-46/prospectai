<?php

namespace App\Domain\Leads\Services;

use App\Domain\Leads\Models\Lead;
use Illuminate\Support\Facades\DB;

/**
 * Scores how promising a business is as a *prospect for web/SEO services*, from observable facts only.
 *
 * (Phase 6's LeadIntelligenceScorer measures sales-pipeline progress; this answers "who should I contact first?".)
 * Every point is explained in `reasons`; unknowns score 0 and are listed, never guessed.
 * The result is an estimate of fit, not a prediction that the business will buy.
 */
class ProspectFitScorer
{
    public function __construct(private LeadScoringService $scoring) {}

    /** @return array{score:int,band:string,breakdown:array,reasons:array<int,string>} */
    public function score(Lead $lead): array
    {
        [$signals, $reasons] = $this->signals($this->facts($lead));
        $result = $this->scoring->score($lead, $signals);

        $meta = $lead->source_metadata ?? [];
        $meta['fit_reasons'] = $reasons;
        $meta['fit_scored_at'] = now()->toIso8601String();
        $lead->update(['source_metadata' => $meta]);

        return $result + ['reasons' => $reasons];
    }

    /** @return array<string,mixed> */
    public function facts(Lead $lead): array
    {
        $audit = DB::table('website_audits')->where('lead_id', $lead->id)->latest('id')->first();
        $severity = $audit
            ? DB::table('audit_findings')->where('website_audit_id', $audit->id)->selectRaw('severity, count(*) as c')->groupBy('severity')->pluck('c', 'severity')->all()
            : [];
        $topOpportunity = DB::table('opportunity_recommendations')
            ->where('lead_id', $lead->id)->where('status', 'suggested')->max('opportunity_score');
        $meta = $lead->source_metadata ?? [];

        return [
            'has_website' => (bool) $lead->website_url,
            'audited' => (bool) $audit,
            'audit_score' => $audit ? (int) $audit->overall_score : null,
            'findings' => array_map('intval', $severity),
            'top_opportunity' => $topOpportunity !== null ? (int) $topOpportunity : null,
            'rating' => $lead->business_rating !== null ? (float) $lead->business_rating : null,
            'rating_count' => isset($meta['user_rating_count']) ? (int) $meta['user_rating_count'] : null,
            'has_address' => (bool) $lead->address,
            'phone' => $lead->phone,
            'has_email' => (bool) $lead->email || $lead->contacts()->exists(),
        ];
    }

    /**
     * Pure function: facts in, [signals, reasons] out. No database access.
     *
     * @param  array<string,mixed>  $f
     * @return array{0:array<string,int>,1:array<int,string>}
     */
    public function signals(array $f): array
    {
        $s = ['website_quality' => 0, 'seo_opportunity' => 0, 'ai_opportunity' => 0, 'growth_potential' => 0, 'credibility' => 0, 'contactability' => 0];
        $r = [];

        if (! ($f['has_website'] ?? false)) {
            $s['website_quality'] = 25;
            $s['seo_opportunity'] = 10;
            $r[] = 'Tidak punya website di profil Google: peluang pembuatan website (+25) dan SEO lokal/Google Business Profile (+10).';
        } elseif (($f['audit_score'] ?? null) !== null) {
            $s['website_quality'] = (int) round((100 - max(0, min(100, $f['audit_score']))) / 100 * 25);
            $r[] = "Skor audit website {$f['audit_score']}/100: makin rendah makin besar peluang perbaikan (+{$s['website_quality']}).";
        } else {
            $r[] = 'Website belum diaudit: belum ada skor kebutuhan.';
        }

        $fi = $f['findings'] ?? [];
        if ($f['has_website'] ?? false) {
            $s['seo_opportunity'] = min(20, ($fi['critical'] ?? 0) * 8 + ($fi['high'] ?? 0) * 4 + ($fi['medium'] ?? 0));
        }
        if ($s['seo_opportunity'] > 0) {
            $r[] = 'Temuan audit: '.($fi['critical'] ?? 0).' kritis, '.($fi['high'] ?? 0).' tinggi, '.($fi['medium'] ?? 0)." sedang (+{$s['seo_opportunity']}).";
        }

        if (($f['top_opportunity'] ?? null) !== null) {
            $s['ai_opportunity'] = (int) round(max(0, min(100, $f['top_opportunity'])) * 0.15);
            $r[] = "Rekomendasi layanan teratas bernilai {$f['top_opportunity']}/100 (+{$s['ai_opportunity']}).";
        }

        $count = $f['rating_count'] ?? null;
        if ($count !== null) {
            $s['growth_potential'] = $count >= 200 ? 20 : ($count >= 50 ? 15 : ($count >= 10 ? 10 : ($count >= 1 ? 5 : 0)));
            $r[] = "{$count} ulasan Google: indikasi bisnis aktif (+{$s['growth_potential']}).";
        } elseif (($f['rating'] ?? 0) >= 4.0) {
            $s['growth_potential'] = 8;
            $r[] = 'Rating Google >= 4.0, jumlah ulasan tidak diketahui (+8).';
        }

        $rating = $f['rating'] ?? null;
        $s['credibility'] = ($rating !== null && $rating >= 4.0 ? 6 : ($rating !== null && $rating >= 3.5 ? 3 : 0))
            + (($f['has_address'] ?? false) ? 2 : 0) + (! empty($f['phone']) ? 2 : 0);

        $phone = preg_replace('/\D+/', '', (string) ($f['phone'] ?? ''));
        $mobile = $phone !== '' && (str_starts_with($phone, '08') || str_starts_with($phone, '628'));
        $s['contactability'] = (($f['has_email'] ?? false) ? 6 : 0) + ($mobile ? 4 : ($phone !== '' ? 2 : 0));
        $r[] = $s['contactability'] > 0
            ? 'Kontak tersedia: '.(($f['has_email'] ?? false) ? 'email' : '').(($f['has_email'] ?? false) && $phone !== '' ? ' + ' : '').($mobile ? 'nomor seluler (bisa WhatsApp)' : ($phone !== '' ? 'telepon kantor' : '')).'.'
            : 'Belum ada kontak yang ditemukan.';

        return [$s, $r];
    }
}
