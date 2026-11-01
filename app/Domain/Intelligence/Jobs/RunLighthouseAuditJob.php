<?php

namespace App\Domain\Intelligence\Jobs;

use App\Domain\Intelligence\Models\LighthouseReport;
use App\Domain\Leads\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

class RunLighthouseAuditJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 360;

    public int $tries = 1;

    public function __construct(public int $leadId, public int $crawlRunId, public string $strategy = 'mobile')
    {
        $this->onQueue(config('prospectai.queues.auditing', 'default'));
    }

    public function handle(): void
    {
        $lead = Lead::findOrFail($this->leadId);
        $run = $lead->crawlRuns()->findOrFail($this->crawlRunId);
        $report = LighthouseReport::create([
            'lead_id' => $lead->id,
            'crawl_run_id' => $run->id,
            'workspace_key' => $lead->workspace_key ?? 'internal',
            'strategy' => $this->strategy,
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            $binary = config('prospectai-intelligence.lighthouse.binary');
            if (! $binary || ! is_file($binary) || ! is_executable($binary)) {
                throw new RuntimeException('Lighthouse CLI is not installed at the configured local binary path.');
            }
            $url = $lead->website_url;
            if (! $url || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
                throw new RuntimeException('Lead website URL is invalid.');
            }
            $tmp = tempnam(sys_get_temp_dir(), 'pa-lh-');
            $process = new Process([
                $binary, $url,
                '--output=json', '--output-path='.$tmp,
                '--only-categories=performance,accessibility,best-practices,seo',
                '--form-factor='.$this->strategy,
                '--chrome-flags=--headless --disable-dev-shm-usage',
                '--quiet',
            ], base_path(), null, null, 330);
            $process->run();
            if (! $process->isSuccessful() || ! is_file($tmp)) {
                throw new RuntimeException('Lighthouse failed: '.mb_substr($process->getErrorOutput() ?: $process->getOutput(), 0, 1500));
            }
            $json = json_decode(file_get_contents($tmp), true, 512, JSON_THROW_ON_ERROR);
            @unlink($tmp);
            $categories = $json['categories'] ?? [];
            $audits = $json['audits'] ?? [];
            $scores = [];
            foreach (['performance', 'accessibility', 'best-practices', 'seo'] as $key) {
                $scores[$key] = isset($categories[$key]['score']) ? (int) round($categories[$key]['score'] * 100) : null;
            }
            $metrics = [];
            foreach (['first-contentful-paint', 'largest-contentful-paint', 'speed-index', 'total-blocking-time', 'cumulative-layout-shift', 'interactive'] as $key) {
                if (isset($audits[$key])) {
                    $metrics[$key] = ['value' => $audits[$key]['numericValue'] ?? null, 'display' => $audits[$key]['displayValue'] ?? null, 'score' => $audits[$key]['score'] ?? null];
                }
            }
            $path = 'prospectai/lighthouse/'.$report->id.'.json';
            Storage::disk('local')->put($path, json_encode($json, JSON_PRETTY_PRINT));
            $report->update(['status' => 'completed', 'scores' => $scores, 'metrics' => $metrics + ['report_path' => $path], 'finished_at' => now()]);
        } catch (\Throwable $e) {
            if (isset($tmp) && is_file($tmp)) {
                @unlink($tmp);
            }
            $report->update(['status' => 'failed', 'error_message' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()]);
            throw $e;
        }
    }
}
