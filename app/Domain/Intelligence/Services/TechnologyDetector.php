<?php

namespace App\Domain\Intelligence\Services;

use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Intelligence\Models\LeadTechnologyProfile;
use App\Domain\Leads\Models\Lead;

class TechnologyDetector
{
    public function detect(Lead $lead, CrawlRun $run): LeadTechnologyProfile
    {
        $groups = ['cms' => [], 'frameworks' => [], 'analytics' => [], 'marketing_tools' => []];
        $evidence = [];

        foreach ($run->pages as $page) {
            foreach (($page->technology_signals ?? []) as $group => $values) {
                if (! array_key_exists($group, $groups)) {
                    continue;
                }
                foreach ((array) $values as $value) {
                    $groups[$group][$value] = true;
                    $evidence[$value][] = $page->url;
                }
            }
        }

        $normalized = [];
        foreach ($groups as $group => $values) {
            $normalized[$group] = array_keys($values);
        }
        $detectedCount = collect($normalized)->flatten()->unique()->count();
        $confidence = $detectedCount === 0 ? 0 : min(95, 45 + ($detectedCount * 8));

        return LeadTechnologyProfile::updateOrCreate(
            ['lead_id' => $lead->id],
            [
                'workspace_key' => $lead->workspace_key ?? 'internal',
                'cms' => $normalized['cms'],
                'frameworks' => $normalized['frameworks'],
                'analytics' => $normalized['analytics'],
                'marketing_tools' => $normalized['marketing_tools'],
                'hosting_signals' => [],
                'evidence' => $evidence,
                'confidence' => $confidence,
                'detected_at' => now(),
            ]
        );
    }
}
