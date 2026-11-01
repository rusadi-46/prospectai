<?php

namespace App\Domain\Auditing\Services;

use App\Domain\Auditing\Models\WebsiteAudit;
use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Leads\Models\Lead;

class WebsiteAuditService
{
    public function audit(Lead $lead, CrawlRun $run): WebsiteAudit
    {
        $pages = $run->pages;
        $findings = [];
        $scores = ['technical_seo' => 100, 'content' => 100, 'mobile_readiness' => 100];

        if ($pages->isEmpty()) {
            $findings[] = ['category' => 'technical_seo', 'severity' => 'critical', 'title' => 'No crawlable pages', 'description' => 'No pages were captured.', 'recommendation' => 'Verify the website URL and public accessibility.'];
            $scores['technical_seo'] = 0;
        }

        foreach ($pages as $page) {
            if (! $page->title) {
                $scores['technical_seo'] -= 12;
                $findings[] = ['category' => 'technical_seo', 'severity' => 'high', 'title' => 'Missing page title', 'description' => "No title detected on {$page->url}", 'evidence' => $page->url, 'recommendation' => 'Add a unique, descriptive title tag.'];
            }
            if (! $page->meta_description) {
                $scores['technical_seo'] -= 8;
                $findings[] = ['category' => 'technical_seo', 'severity' => 'medium', 'title' => 'Missing meta description', 'description' => "No meta description detected on {$page->url}", 'evidence' => $page->url, 'recommendation' => 'Add a useful page-specific meta description.'];
            }
            if (! collect($page->headings ?? [])->contains(fn ($h) => ($h['tag'] ?? '') === 'h1')) {
                $scores['content'] -= 8;
                $findings[] = ['category' => 'content', 'severity' => 'medium', 'title' => 'Missing H1 heading', 'description' => "No H1 detected on {$page->url}", 'evidence' => $page->url, 'recommendation' => 'Use one clear primary heading describing the page.'];
            }
            $missingAlt = collect($page->images ?? [])->filter(fn ($img) => trim($img['alt'] ?? '') === '')->count();
            if ($missingAlt > 0) {
                $scores['content'] -= min(15, $missingAlt * 2);
                $findings[] = ['category' => 'content', 'severity' => 'low', 'title' => 'Images missing alt text', 'description' => "{$missingAlt} images have empty alt attributes.", 'evidence' => $page->url, 'recommendation' => 'Add meaningful alt text to informative images; use empty alt for decorative images.'];
            }
        }

        foreach ($scores as $key => $score) {
            $scores[$key] = max(0, min(100, (int) $score));
        }
        $overall = (int) round(array_sum($scores) / max(1, count($scores)));

        $audit = WebsiteAudit::create([
            'lead_id' => $lead->id, 'crawl_run_id' => $run->id,
            'overall_score' => $overall, 'scores' => $scores,
            'summary' => ['pages_analyzed' => $pages->count(), 'finding_count' => count($findings)],
            'audited_at' => now(),
        ]);
        foreach ($findings as $finding) {
            $audit->findings()->create($finding);
        }

        return $audit->load('findings');
    }
}
