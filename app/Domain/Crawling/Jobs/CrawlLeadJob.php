<?php

namespace App\Domain\Crawling\Jobs;

use App\Domain\Auditing\Jobs\AuditLeadJob;
use App\Domain\Crawling\Services\SafeWebsiteCrawler;
use App\Domain\Intelligence\Jobs\RunIntelligencePipelineJob;
use App\Domain\Leads\Models\Lead;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;

class CrawlLeadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public int $tries = 2;

    public function __construct(public int $leadId)
    {
        $this->onQueue(config('prospectai.queues.crawling', 'default'));
    }

    public function handle(SafeWebsiteCrawler $crawler): void
    {
        $run = $crawler->crawl(Lead::findOrFail($this->leadId));
        Bus::chain([
            new AuditLeadJob($this->leadId, $run->id),
            new RunIntelligencePipelineJob($this->leadId, $run->id),
        ])->dispatch();
    }
}
