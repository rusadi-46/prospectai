<?php

namespace Tests\Feature\ProspectAI;

use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\Crawling\Services\CrawlSettings;
use App\Domain\Leads\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutoCrawlSourceTest extends TestCase
{
    use RefreshDatabase;

    private function lead(string $domain, $crawledAt): Lead
    {
        return Lead::factory()->create(['website_url' => "https://$domain", 'domain' => $domain, 'last_crawled_at' => $crawledAt, 'status' => 'new']);
    }

    public function test_source_switches_between_unaudited_and_stale_sites(): void
    {
        $fresh = $this->lead('fresh.test', null);
        $old = $this->lead('old.test', now()->subDays(60));
        $this->lead('recent.test', now()->subDays(3));
        $planner = app(AutoCrawlPlanner::class);

        $this->assertSame([$fresh->id], $planner->candidates(10)->pluck('id')->all());

        app(CrawlSettings::class)->save(['source' => 'stale', 'recrawl_days' => 30]);
        $this->assertSame([$old->id], $planner->candidates(10)->pluck('id')->all());
    }
}
