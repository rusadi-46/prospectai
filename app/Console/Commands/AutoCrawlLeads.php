<?php

namespace App\Console\Commands;

use App\Domain\Crawling\Services\AutoCrawlPlanner;
use App\Domain\Crawling\Services\CrawlSettings;
use Illuminate\Console\Command;

/** Hourly: audit the highest-potential un-audited leads, within the per-run and per-day caps. Off unless enabled in Discover. */
class AutoCrawlLeads extends Command
{
    protected $signature = 'prospectai:auto-crawl {--force : Run even if automatic mode is off}';

    protected $description = 'Queue website audits for the highest-scoring un-audited leads within the configured caps.';

    public function handle(CrawlSettings $settings, AutoCrawlPlanner $planner): int
    {
        if (! $this->option('force') && ! $settings->all()['auto_enabled']) {
            $this->info('Automatic audit is off.');

            return self::SUCCESS;
        }
        $this->info('Queued '.$planner->run().' website audit(s).');

        return self::SUCCESS;
    }
}
