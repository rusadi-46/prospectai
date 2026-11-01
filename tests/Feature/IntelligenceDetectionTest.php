<?php

namespace Tests\Feature;

use App\Domain\Crawling\Models\CrawlPage;
use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Intelligence\Models\LeadTechnologyProfile;
use App\Domain\Intelligence\Services\TechnologyDetector;
use App\Domain\Leads\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IntelligenceDetectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_aggregates_technology_signals_from_crawl_pages(): void
    {
        $lead = Lead::create([
            'business_name' => 'Example Business',
            'slug' => 'example-business-test',
            'website_url' => 'https://example.com',
            'domain' => 'example.com',
            'source' => 'manual',
        ]);
        $run = CrawlRun::create(['lead_id' => $lead->id, 'status' => 'completed', 'pages_crawled' => 1]);
        CrawlPage::create([
            'crawl_run_id' => $run->id,
            'url' => 'https://example.com/',
            'http_status' => 200,
            'technology_signals' => [
                'cms' => ['WordPress'],
                'frameworks' => ['React'],
                'analytics' => ['Google Analytics'],
                'marketing_tools' => [],
            ],
        ]);

        $profile = app(TechnologyDetector::class)->detect($lead, $run->fresh('pages'));

        $this->assertInstanceOf(LeadTechnologyProfile::class, $profile);
        $this->assertContains('WordPress', $profile->cms);
        $this->assertContains('React', $profile->frameworks);
        $this->assertContains('Google Analytics', $profile->analytics);
        $this->assertSame('internal', $profile->workspace_key);
    }
}
