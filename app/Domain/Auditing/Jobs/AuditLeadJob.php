<?php

namespace App\Domain\Auditing\Jobs;

use App\Domain\Auditing\Services\WebsiteAuditService;
use App\Domain\Leads\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class AuditLeadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $leadId, public int $crawlRunId)
    {
        $this->onQueue(config('prospectai.queues.auditing', 'default'));
    }

    public function handle(WebsiteAuditService $service): void
    {
        $lead = Lead::findOrFail($this->leadId);
        $run = $lead->crawlRuns()->with('pages')->findOrFail($this->crawlRunId);
        $service->audit($lead, $run);
    }
}
