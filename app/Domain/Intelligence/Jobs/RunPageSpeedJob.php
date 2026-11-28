<?php

namespace App\Domain\Intelligence\Jobs;

use App\Domain\Intelligence\Models\LighthouseReport;
use App\Domain\Intelligence\Services\PageSpeedService;
use App\Domain\Leads\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mobile speed score + homepage screenshot via PageSpeed Insights. Stored as a LighthouseReport so the score,
 * the lead page and the proposal ("website lambat di ponsel") use it without knowing where it came from.
 * The screenshot goes to private storage and is embedded in the proposal, never served from a public URL.
 */
class RunPageSpeedJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 150;

    public int $tries = 2;

    public function __construct(public int $leadId, public ?int $crawlRunId = null)
    {
        $this->onQueue(config('prospectai.queues.auditing', 'default'));
    }

    public static function screenshotPath(int $leadId): string
    {
        return 'screenshots/lead-'.$leadId.'.jpg';
    }

    public function handle(PageSpeedService $pagespeed): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead?->website_url || ! PageSpeedService::enabled()) {
            return;
        }
        $report = LighthouseReport::create([
            'lead_id' => $lead->id, 'crawl_run_id' => $this->crawlRunId, 'workspace_key' => $lead->workspace_key ?? 'internal',
            'strategy' => 'mobile', 'status' => 'running', 'started_at' => now(),
        ]);

        try {
            $r = $pagespeed->run($lead->website_url, 'mobile');
            $metrics = $r['metrics'];
            if ($r['screenshot']) {
                Storage::disk('local')->put(self::screenshotPath($lead->id), $r['screenshot']);
                $metrics['screenshot_path'] = self::screenshotPath($lead->id);
            }
            $report->update(['status' => 'completed', 'scores' => $r['scores'], 'metrics' => $metrics, 'finished_at' => now()]);
        } catch (\Throwable $e) {
            $report->update(['status' => 'failed', 'error_message' => Str::limit($e->getMessage(), 1000), 'finished_at' => now()]);
            if ($this->attempts() < $this->tries) {
                $this->release(120);
            }
        }
    }
}
