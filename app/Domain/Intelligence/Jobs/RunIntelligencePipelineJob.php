<?php

namespace App\Domain\Intelligence\Jobs;

use App\Domain\Auditing\Models\WebsiteAudit;
use App\Domain\Intelligence\Services\AdvancedWebsiteAuditService;
use App\Domain\Intelligence\Services\OpportunityRecommendationService;
use App\Domain\Intelligence\Services\PageSpeedService;
use App\Domain\Intelligence\Services\TechnologyDetector;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Services\ProspectFitScorer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunIntelligencePipelineJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 180;

    public int $tries = 2;

    public function __construct(public int $leadId, public int $crawlRunId)
    {
        $this->onQueue(config('prospectai.queues.intelligence', 'default'));
    }

    public function handle(
        TechnologyDetector $detector,
        AdvancedWebsiteAuditService $auditor,
        OpportunityRecommendationService $recommendations
    ): void {
        $lead = Lead::findOrFail($this->leadId);
        $run = $lead->crawlRuns()->with('pages')->findOrFail($this->crawlRunId);
        $profile = $detector->detect($lead, $run);
        $audit = WebsiteAudit::where('lead_id', $lead->id)->where('crawl_run_id', $run->id)->latest()->first();
        $audit ??= $auditor->audit($lead, $run);
        $recommendations->generate($lead, $audit, $profile);
        app(ProspectFitScorer::class)->score($lead->fresh());
        // Move a freshly crawled lead forward in the pipeline; never overwrite a later stage.
        Lead::whereKey($lead->id)->where('status', 'new')->update(['status' => 'audited']);

        if (PageSpeedService::enabled()) {
            RunPageSpeedJob::dispatch($lead->id, $run->id);   // speed score + screenshot via Google, no local browser
        } elseif (config('prospectai-intelligence.lighthouse.enabled')) {
            RunLighthouseAuditJob::dispatch($lead->id, $run->id, 'mobile');
        }
    }
}
