<?php

namespace App\Domain\Intelligence\Services;

use App\Domain\Auditing\Models\WebsiteAudit;
use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Leads\Models\Lead;

class AdvancedWebsiteAuditService
{
    public function audit(Lead $lead, CrawlRun $run): WebsiteAudit
    {
        $findings = [];
        $pages = $run->pages;
        $pageCount = max(1, $pages->count());
        $checks = ['title' => 0, 'meta' => 0, 'h1' => 0, 'canonical' => 0, 'images_alt' => 0];

        foreach ($pages as $page) {
            $headings = $page->headings ?? [];
            $h1Count = collect($headings)->where('tag', 'h1')->count();
            $images = $page->images ?? [];
            $missingAlt = collect($images)->filter(fn ($image) => trim((string) ($image['alt'] ?? '')) === '')->count();

            if ($page->http_status >= 400) {
                $findings[] = $this->finding('technical', 'high', 'Page returns HTTP '.$page->http_status, $page->url, 'Fix server response or redirect to a relevant working page.');
            }
            if (! $page->title) {
                $findings[] = $this->finding('seo', 'high', 'Missing page title', $page->url, 'Add a unique descriptive title aligned with the page intent.');
            } else {
                $checks['title']++;
            }
            if (! $page->meta_description) {
                $findings[] = $this->finding('seo', 'medium', 'Missing meta description', $page->url, 'Write a unique summary that explains the page value and encourages qualified clicks.');
            } else {
                $checks['meta']++;
            }
            if ($h1Count === 0) {
                $findings[] = $this->finding('content', 'high', 'Missing H1 heading', $page->url, 'Add one clear primary heading that describes the page topic.');
            } else {
                $checks['h1']++;
            }
            if ($h1Count > 1) {
                $findings[] = $this->finding('content', 'low', 'Multiple H1 headings', $page->url, 'Review heading hierarchy and keep one primary page heading where practical.');
            }
            if (! $page->canonical_url) {
                $findings[] = $this->finding('technical', 'medium', 'Canonical URL not detected', $page->url, 'Add a canonical URL when the page is indexable and has a preferred URL.');
            } else {
                $checks['canonical']++;
            }
            if ($images && $missingAlt > 0) {
                $findings[] = $this->finding('accessibility', 'medium', $missingAlt.' image(s) missing alt text', $page->url, 'Add useful alternative text to informative images; use empty alt for decorative images.');
            }
            if ($images && $missingAlt === 0) {
                $checks['images_alt']++;
            }
            if (($page->word_count ?? 0) < 120) {
                $findings[] = $this->finding('content', 'low', 'Low visible text content', $page->url, 'Check whether the page answers its search intent with sufficient useful information.');
            }
        }

        $scores = [
            'seo' => $this->ratioScore($checks['title'] + $checks['meta'] + $checks['canonical'], $pageCount * 3),
            'content' => $this->ratioScore($checks['h1'], $pageCount),
            'accessibility' => $this->ratioScore($checks['images_alt'], $pageCount),
            'technical' => $this->ratioScore($checks['canonical'], $pageCount),
        ];
        $overall = (int) round(collect($scores)->avg());

        $audit = WebsiteAudit::create([
            'lead_id' => $lead->id,
            'crawl_run_id' => $run->id,
            'overall_score' => $overall,
            'scores' => $scores,
            'summary' => ['pages_reviewed' => $pages->count(), 'finding_count' => count($findings), 'audit_type' => 'phase2_rules_v1'],
            'audited_at' => now(),
        ]);

        foreach ($findings as $finding) {
            $audit->findings()->create($finding);
        }

        return $audit->load('findings');
    }

    private function ratioScore(int $good, int $total): int
    {
        return (int) max(0, min(100, round(($good / max(1, $total)) * 100)));
    }

    private function finding(string $category, string $severity, string $title, string $evidence, string $recommendation): array
    {
        return ['category' => $category, 'severity' => $severity, 'title' => $title, 'evidence' => $evidence, 'recommendation' => $recommendation];
    }
}
