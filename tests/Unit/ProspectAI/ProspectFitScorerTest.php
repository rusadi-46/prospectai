<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Leads\Services\LeadScoringService;
use App\Domain\Leads\Services\ProspectFitScorer;
use PHPUnit\Framework\TestCase;

class ProspectFitScorerTest extends TestCase
{
    private function scorer(): ProspectFitScorer
    {
        return new ProspectFitScorer(new LeadScoringService);
    }

    public function test_business_without_website_but_active_and_reachable_ranks_as_promising(): void
    {
        [$s] = $this->scorer()->signals(['has_website' => false, 'rating' => 4.6, 'rating_count' => 120, 'has_address' => true, 'phone' => '0812-3456-7890', 'has_email' => false]);
        $this->assertSame(25, $s['website_quality']);
        $this->assertGreaterThanOrEqual(60, array_sum($s));
    }

    public function test_poor_audited_site_scores_high_and_good_site_scores_low(): void
    {
        [$bad] = $this->scorer()->signals(['has_website' => true, 'audit_score' => 30, 'findings' => ['critical' => 1, 'high' => 2], 'top_opportunity' => 80, 'rating_count' => 60, 'has_email' => true, 'phone' => '0811111111']);
        [$good] = $this->scorer()->signals(['has_website' => true, 'audit_score' => 95, 'findings' => []]);
        $this->assertGreaterThan(array_sum($good) + 40, array_sum($bad));
    }

    public function test_unknowns_score_zero_and_are_reported(): void
    {
        [$s, $reasons] = $this->scorer()->signals(['has_website' => true]);
        $this->assertSame(0, array_sum($s));
        $this->assertStringContainsString('belum diaudit', implode(' ', $reasons));
    }

    public function test_scores_never_exceed_category_maximums(): void
    {
        [$s] = $this->scorer()->signals(['has_website' => true, 'audit_score' => -50, 'findings' => ['critical' => 99], 'top_opportunity' => 500, 'rating' => 5, 'rating_count' => 9999, 'has_address' => true, 'phone' => '081', 'has_email' => true]);
        $this->assertLessThanOrEqual(25, $s['website_quality']);
        $this->assertLessThanOrEqual(20, $s['seo_opportunity']);
        $this->assertLessThanOrEqual(15, $s['ai_opportunity']);
        $this->assertLessThanOrEqual(10, $s['credibility']);
        $this->assertLessThanOrEqual(10, $s['contactability']);
    }

    public function test_landline_is_not_treated_as_whatsapp_reachable(): void
    {
        [, $r] = $this->scorer()->signals(['has_website' => true, 'phone' => '021-555-1234']);
        $this->assertStringContainsString('telepon kantor', implode(' ', $r));
    }
}
