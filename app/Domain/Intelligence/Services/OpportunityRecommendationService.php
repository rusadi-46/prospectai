<?php

namespace App\Domain\Intelligence\Services;

use App\Domain\Auditing\Models\WebsiteAudit;
use App\Domain\Intelligence\Models\LeadTechnologyProfile;
use App\Domain\Intelligence\Models\OpportunityRecommendation;
use App\Domain\Leads\Models\Lead;

class OpportunityRecommendationService
{
    public function generate(Lead $lead, ?WebsiteAudit $audit, ?LeadTechnologyProfile $tech): int
    {
        $items = [];
        $findings = $audit?->findings ?? collect();
        $seoIssues = $findings->whereIn('category', ['seo', 'content', 'technical'])->count();
        $accessibilityIssues = $findings->where('category', 'accessibility')->count();
        $cms = collect($tech?->cms ?? []);
        $analytics = collect($tech?->analytics ?? []);
        $chatTools = collect($tech?->marketing_tools ?? []);

        if ($seoIssues >= 2) {
            $items[] = $this->item('seo_geo', 'SEO & GEO improvement', 'Several pages show SEO or content gaps that may limit organic and AI-search visibility.', min(95, 55 + $seoIssues * 5), ['finding_count' => $seoIssues]);
        }
        if ($accessibilityIssues > 0) {
            $items[] = $this->item('website_redesign', 'Website UX and accessibility improvement', 'Image accessibility and page experience issues were detected.', min(85, 50 + $accessibilityIssues * 5), ['finding_count' => $accessibilityIssues]);
        }
        if ($cms->contains('WordPress')) {
            $items[] = $this->item('maintenance', 'WordPress maintenance opportunity', 'WordPress was detected. Offer updates, backups, security checks, and performance maintenance.', 62, ['cms' => $cms->all()]);
        }
        if ($analytics->isEmpty()) {
            $items[] = $this->item('analytics_setup', 'Analytics and conversion tracking setup', 'No common analytics tag was detected in the crawled HTML. Confirm manually before making an offer.', 48, ['detected_analytics' => []]);
        }
        if ($chatTools->isEmpty()) {
            $items[] = $this->item('ai_chatbot', 'AI chatbot opportunity', 'No common chat widget was detected. Validate the business support workflow before proposing a chatbot.', 42, ['detected_tools' => []]);
        }
        if ($findings->where('severity', 'high')->count() >= 2) {
            $items[] = $this->item('web_development', 'Website development improvement', 'Multiple high-priority technical or content issues may justify a focused improvement project.', 70, ['high_priority_findings' => $findings->where('severity', 'high')->count()]);
        }

        foreach ($items as $item) {
            OpportunityRecommendation::updateOrCreate(
                ['lead_id' => $lead->id, 'service_key' => $item['service_key'], 'status' => 'suggested'],
                $item + ['workspace_key' => $lead->workspace_key ?? 'internal', 'website_audit_id' => $audit?->id]
            );
        }

        return count($items);
    }

    private function item(string $key, string $title, string $reason, int $score, array $evidence): array
    {
        return [
            'service_key' => $key,
            'title' => $title,
            'reason' => $reason,
            'opportunity_score' => $score,
            'priority' => $score >= 75 ? 'high' : ($score >= 55 ? 'medium' : 'low'),
            'evidence' => $evidence,
        ];
    }
}
