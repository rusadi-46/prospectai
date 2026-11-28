<?php

namespace App\Console\Commands;

use App\Domain\Crawling\Models\CrawlRun;
use App\Domain\Crawling\Services\SafeWebsiteCrawler;
use App\Domain\Leads\Models\Lead;
use Illuminate\Console\Command;

/** One-off: read WhatsApp / phone / social links from crawls that ran before this was extracted. No network calls. */
class BackfillReachability extends Command
{
    protected $signature = 'prospectai:backfill-reach';

    protected $description = 'Fill WhatsApp, phone and social profiles of existing leads from their last crawl';

    public function handle(SafeWebsiteCrawler $crawler): int
    {
        $done = 0;
        Lead::whereNotNull('website_url')->chunkById(200, function ($leads) use ($crawler, &$done) {
            foreach ($leads as $lead) {
                $run = CrawlRun::where('lead_id', $lead->id)->where('status', 'completed')->latest('id')->first();
                if ($run) {
                    $crawler->storeReachability($lead, $run);
                    $done += isset($lead->fresh()->source_metadata['reach']) ? 1 : 0;
                }
            }
        });
        $this->info("{$done} lead punya WhatsApp/telepon/sosmed dari crawl sebelumnya.");

        return self::SUCCESS;
    }
}
