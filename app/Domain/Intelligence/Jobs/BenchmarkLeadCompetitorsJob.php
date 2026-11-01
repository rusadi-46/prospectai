<?php

namespace App\Domain\Intelligence\Jobs;

use App\Domain\Intelligence\Models\CompetitorSite;
use App\Domain\Intelligence\Services\CompetitorSnapshotService;
use App\Domain\Leads\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class BenchmarkLeadCompetitorsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 240;

    public int $tries = 1;

    public function __construct(public int $leadId)
    {
        $this->onQueue(config('prospectai-competitors.queue', 'intelligence'));
    }

    public function handle(CompetitorSnapshotService $service): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead) {
            return;
        }
        CompetitorSite::where('lead_id', $lead->id)->where('status', 'active')->each(function (CompetitorSite $site) use ($service) {
            try {
                $service->capture($site);
                $site->update(['last_scanned_at' => now(), 'last_error' => null]);
            } catch (\Throwable $e) {
                $site->update(['last_error' => Str::limit($e->getMessage(), 1000)]);
            }
        });
        GenerateCompetitorInsightJob::dispatch($lead->id)->onQueue(config('prospectai-competitors.queue', 'intelligence'));
    }
}
