<?php

namespace Tests\Feature;

use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Services\LeadScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadScoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_scores_and_classifies_a_lead(): void
    {
        $lead = Lead::create(['business_name' => 'Example Co', 'slug' => 'example-co-abc12', 'country' => 'Indonesia', 'source' => 'manual']);
        $result = app(LeadScoringService::class)->score($lead, [
            'website_quality' => 25, 'growth_potential' => 20, 'seo_opportunity' => 18,
            'ai_opportunity' => 12, 'credibility' => 10, 'contactability' => 5,
        ]);
        $this->assertSame(90, $result['score']);
        $this->assertSame('high', $result['band']);
        $this->assertSame(90, $lead->fresh()->lead_score);
    }
}
