<?php

namespace Tests\Unit\ProspectAI;

use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Services\LeadScoringService;
use Mockery;
use Tests\TestCase;

class LeadScoringServiceTest extends TestCase
{
    public function test_it_scores_and_persists_a_high_quality_lead(): void
    {
        $lead = Mockery::mock(Lead::class)->makePartial();
        $lead->shouldReceive('update')->once()->with(['lead_score' => 100, 'score_band' => 'high'])->andReturn(true);

        $result = app(LeadScoringService::class)->score($lead, [
            'website_quality' => 25, 'growth_potential' => 20, 'seo_opportunity' => 20,
            'ai_opportunity' => 15, 'credibility' => 10, 'contactability' => 10,
        ]);

        $this->assertSame(100, $result['score']);
        $this->assertSame('high', $result['band']);
        $this->assertSame(6, count($result['breakdown']));
    }

    public function test_it_clamps_negative_and_over_limit_signals(): void
    {
        $lead = Mockery::mock(Lead::class)->makePartial();
        $lead->shouldReceive('update')->once()->with(['lead_score' => 25, 'score_band' => 'not_qualified'])->andReturn(true);

        $result = app(LeadScoringService::class)->score($lead, [
            'website_quality' => 999, 'growth_potential' => -5,
        ]);

        $this->assertSame(25, $result['score']);
        $this->assertSame(25, $result['breakdown']['website_quality']['score']);
        $this->assertSame(0, $result['breakdown']['growth_potential']['score']);
    }

    /** @dataProvider scoreBandProvider */
    public function test_it_assigns_the_expected_score_band(int $score, string $expected): void
    {
        $lead = Mockery::mock(Lead::class)->makePartial();
        $lead->shouldReceive('update')->once()->with(['lead_score' => $score, 'score_band' => $expected])->andReturn(true);
        $result = app(LeadScoringService::class)->score($lead, ['website_quality' => $score]);
        $this->assertSame($expected, $result['band']);
    }

    public static function scoreBandProvider(): array
    {
        return [[0, 'not_qualified'], [39, 'not_qualified'], [40, 'low'], [59, 'low'], [60, 'medium'], [79, 'medium'], [80, 'high']];
    }
}
