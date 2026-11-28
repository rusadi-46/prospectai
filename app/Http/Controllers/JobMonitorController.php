<?php

namespace App\Http\Controllers;

use App\Domain\Crawling\Models\CrawlRun;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

/** Read-mostly view of the queue: waiting counts, failed jobs (retry / forget) and recent crawl runs. Never shows job payloads. */
class JobMonitorController extends Controller
{
    private const SELECT_LIMIT = 50;

    public function index()
    {
        $connection = (string) config('queue.default');
        $names = collect(config('prospectai.queues'))->push('default')->unique()->values();

        $queues = $names->map(function ($name) {
            try {
                return ['name' => $name, 'waiting' => (int) Queue::size($name)];
            } catch (Throwable) {
                return ['name' => $name, 'waiting' => null];   // driver cannot report (or is unreachable)
            }
        })->all();

        $failed = Schema::hasTable('failed_jobs')
            ? DB::table('failed_jobs')->orderByDesc('id')->limit(self::SELECT_LIMIT)->get()->map(fn ($j) => [
                'uuid' => $j->uuid, 'queue' => $j->queue, 'failed_at' => $j->failed_at,
                'job' => class_basename((string) (json_decode($j->payload, true)['displayName'] ?? 'Job')),
                'error' => Str::limit(trim(strtok((string) $j->exception, "\n")), 240),
            ])->all()
            : [];

        $pending = [];
        if ($connection === 'database' && Schema::hasTable('jobs')) {
            $pending = DB::table('jobs')->orderBy('available_at')->limit(self::SELECT_LIMIT)->get()->map(fn ($j) => [
                'id' => $j->id, 'queue' => $j->queue, 'attempts' => $j->attempts, 'reserved' => $j->reserved_at !== null,
                'available_at' => date('c', $j->available_at),
                'job' => class_basename((string) (json_decode($j->payload, true)['displayName'] ?? 'Job')),
            ])->all();
        }

        $runs = CrawlRun::with('lead:id,business_name,domain')->latest('id')->limit(15)->get()->map(fn ($r) => [
            'id' => $r->id, 'lead_id' => $r->lead_id, 'lead' => $r->lead?->business_name ?? $r->lead?->domain, 'status' => $r->status,
            'pages' => $r->pages_crawled, 'started_at' => $r->started_at?->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
            'engine' => $r->summary['engine'] ?? 'builtin', 'error' => $r->error_message ? Str::limit($r->error_message, 200) : null,
            // A "running" crawl far past the job timeout is almost certainly a dead worker.
            'stale' => $r->status === 'running' && $r->started_at && $r->started_at->lt(now()->subMinutes(10)),
        ])->all();

        return Inertia::render('Queue/Index', [
            'connection' => $connection,
            'queues' => $queues,
            'pending' => $pending,
            'failed' => $failed,
            'failedTotal' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'runs' => $runs,
        ]);
    }

    public function retry(string $uuid)
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return back()->with('success', 'Job dikirim ulang ke antrean.');
    }

    public function retryAll()
    {
        Artisan::call('queue:retry', ['id' => ['all']]);

        return back()->with('success', 'Semua job gagal dikirim ulang.');
    }

    public function forget(string $uuid)
    {
        Artisan::call('queue:forget', ['id' => $uuid]);

        return back()->with('success', 'Job gagal dihapus dari daftar.');
    }
}
