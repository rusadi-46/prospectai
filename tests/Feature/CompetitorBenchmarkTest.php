<?php

namespace Tests\Feature;

use App\Domain\Intelligence\Models\CompetitorSite;
use App\Domain\Intelligence\Services\CompetitorBenchmarkService;
use App\Domain\Leads\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompetitorBenchmarkTest extends TestCase
{
    use RefreshDatabase;

    public function test_benchmark_returns_empty_comparison_without_competitors(): void
    {
        $lead = Lead::create([
            'business_name' => 'Example Business', 'slug' => 'example-business', 'website_url' => 'https://example.com',
            'workspace_key' => 'internal', 'status' => 'new',
        ]);
        $result = app(CompetitorBenchmarkService::class)->build($lead);
        $this->assertSame(0, $result['competitor_count']);
        $this->assertSame([], $result['competitors']);
    }

    public function test_competitor_sites_are_linked_to_the_lead(): void
    {
        $lead = Lead::create([
            'business_name' => 'Example Business', 'slug' => 'example-business-2', 'website_url' => 'https://example.com',
            'workspace_key' => 'internal', 'status' => 'new',
        ]);
        $site = CompetitorSite::create([
            'lead_id' => $lead->id, 'workspace_key' => 'internal', 'name' => 'Competitor',
            'website_url' => 'https://competitor.example', 'domain' => 'competitor.example', 'status' => 'active',
        ]);
        $this->assertSame($lead->id, $site->lead->id);
    }
}
