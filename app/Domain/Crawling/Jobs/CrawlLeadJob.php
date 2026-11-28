<?php

namespace App\Domain\Crawling\Jobs;

use App\Domain\AI\Jobs\AnalyzeLeadJob;
use App\Domain\Auditing\Jobs\AuditLeadJob;
use App\Domain\Crawling\Services\SafeWebsiteCrawler;
use App\Domain\Crawling\Services\SpatieWebsiteCrawler;
use App\Domain\Intelligence\Jobs\RunIntelligencePipelineJob;
use App\Domain\Leads\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

class CrawlLeadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public int $tries = 2;

    public function __construct(public int $leadId)
    {
        $this->onQueue(config('prospectai.queues.crawling', 'default'));
    }

    /** One crawl per lead at a time; a second identical job is dropped, not queued behind it. */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('crawl-lead-'.$this->leadId))->dontRelease()->expireAfter(300)];
    }

    public function handle(SafeWebsiteCrawler $builtin, SpatieWebsiteCrawler $spatie): void
    {
        $lead = Lead::findOrFail($this->leadId);

        // Per-domain politeness: different leads on the same site (or a rapid re-run) are spaced out, not hammered.
        $host = strtolower((string) parse_url((string) $lead->website_url, PHP_URL_HOST));
        $cooldown = (int) config('prospectai.crawler.cooldown_seconds', 300);
        if ($host !== '' && $cooldown > 0 && ! Cache::add('crawl:host:'.$host, 1, $cooldown)) {
            $this->release(min($cooldown, 60));

            return;
        }

        $engine = $lead->source_metadata['crawl_engine'] ?? config('prospectai.crawler.engine', 'builtin');
        try {
            $run = $engine === 'spatie' ? $spatie->crawl($lead) : $builtin->crawl($lead);
        } catch (\Throwable $e) {
            Cache::forget('crawl:host:'.$host); // a failed crawl must not block its own retry
            throw $e;
        }

        $chain = [
            new AuditLeadJob($this->leadId, $run->id),
            new RunIntelligencePipelineJob($this->leadId, $run->id),
        ];
        // Opted in from Discover: analyse with AI once the audit and re-scoring are done (the job re-checks the score).
        if (($lead->source_metadata['ai_analysis']['enabled'] ?? false) === true) {
            $chain[] = new AnalyzeLeadJob($this->leadId);
        }
        Bus::chain($chain)->dispatch();
    }
}
