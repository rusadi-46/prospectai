<?php

namespace App\Domain\AI\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Psr\Http\Message\ResponseInterface;

/**
 * Single control point for every outbound AI call (Claude /v1/messages and any OpenAI-compatible /chat/completions).
 * Registered once as global HTTP middleware, so the six call sites cannot bypass it.
 *
 *  - blocks the request when AI is switched off or the 5-hour or weekly token cap is reached (nothing is sent to the provider)
 *  - records real token usage from the provider's response
 *
 * A window starts at the first request after the previous one ended, so each has one fixed reset time. The caps are this
 * application's own limits: they are not read from, and need not line up with, the provider's subscription windows.
 * Monthly totals are still recorded for reporting.
 */
class AiGate
{
    private const WINDOWS = [
        'five_hour' => ['seconds' => 5 * 3600, 'setting' => 'five_hour_token_cap', 'label' => 'per 5 jam'],
        'week' => ['seconds' => 7 * 86400, 'setting' => 'weekly_token_cap', 'label' => 'mingguan'],
    ];

    public function __construct(private AiSettings $settings) {}

    public function isAiUrl(string $url): bool
    {
        return (bool) preg_match('#/(chat/completions|v1/messages)(\?|$)#', $url);
    }

    public function period(): string
    {
        return now('UTC')->format('Y-m');
    }

    public function assertAllowed(): void
    {
        $s = $this->settings->all();
        if (! $s['enabled']) {
            throw new AiDisabledException('AI sedang dimatikan di Pengaturan.');
        }
        if ($reason = self::blockedReason($this->windows($s))) {
            throw new AiBudgetExceededException($reason);
        }
    }

    /**
     * Usage of each window. One that has ended (or never started) counts as empty and has no reset time yet.
     *
     * @param  array<string,mixed>|null  $settings
     * @return list<array{key:string,label:string,used:int,cap:int,remaining:int,requests:int,resets_at:?string}>
     */
    public function windows(?array $settings = null): array
    {
        $settings ??= $this->settings->all();
        $rows = DB::table('ai_usage_windows')->get()->keyBy('window_key');

        return collect(self::WINDOWS)->map(function (array $window, string $key) use ($settings, $rows) {
            $row = $rows->get($key);
            $ends = $row ? Carbon::parse($row->starts_at)->addSeconds($window['seconds']) : null;
            $open = $ends !== null && $ends->isFuture();
            $used = $open ? (int) $row->input_tokens + (int) $row->output_tokens : 0;
            $cap = (int) $settings[$window['setting']];

            return [
                'key' => $key, 'label' => $window['label'], 'used' => $used, 'cap' => $cap,
                'remaining' => max(0, $cap - $used), 'requests' => $open ? (int) $row->requests : 0,
                'resets_at' => $open ? $ends->toIso8601String() : null,
            ];
        })->values()->all();
    }

    /**
     * Pure (apart from the clock): why a call would be refused, or null. With several caps hit, the one that frees up
     * last is named, because that is when AI works again. A cap of 0 never frees up.
     *
     * @param  list<array{label:string,used:int,cap:int,resets_at:?string}>  $windows
     */
    private static function blockedReason(array $windows): ?string
    {
        $hit = collect($windows)->filter(fn ($w) => $w['used'] >= $w['cap']);
        if ($hit->isEmpty()) {
            return null;
        }
        if ($off = $hit->first(fn ($w) => $w['cap'] <= 0)) {
            return "Batas token AI {$off['label']} diatur 0, jadi AI tidak dipanggil.";
        }
        $w = $hit->sortByDesc(fn ($w) => Carbon::parse($w['resets_at'])->getTimestamp())->first();
        $wait = self::waitText((int) ceil(now()->diffInSeconds(Carbon::parse($w['resets_at'])) / 60));

        return "Batas token AI {$w['label']} tercapai (".number_format($w['used'], 0, ',', '.').' dari '
            .number_format($w['cap'], 0, ',', '.')."). Reset dalam {$wait}.";
    }

    /** Pure: the two largest non-zero units, e.g. "2 jam 15 menit". Relative, so no timezone is involved. */
    private static function waitText(int $minutes): string
    {
        $units = ['hari' => intdiv($minutes, 1440), 'jam' => intdiv($minutes % 1440, 60), 'menit' => $minutes % 60];

        return collect($units)->filter()->take(2)->map(fn ($n, $unit) => "{$n} {$unit}")->implode(' ') ?: '1 menit';
    }

    public function usedTokens(): int
    {
        $row = DB::table('ai_usage_monthly')->where('period', $this->period())->first();

        return $row ? (int) $row->input_tokens + (int) $row->output_tokens : 0;
    }

    /** Pure: pull token counts out of an Anthropic or OpenAI-style JSON body. @return array{input:int,output:int} */
    public static function extractUsage(?array $json): array
    {
        $u = is_array($json['usage'] ?? null) ? $json['usage'] : [];

        return [
            'input' => (int) ($u['input_tokens'] ?? $u['prompt_tokens'] ?? 0),
            'output' => (int) ($u['output_tokens'] ?? $u['completion_tokens'] ?? 0),
        ];
    }

    /** Never throws: a metering problem must not break a user action. */
    public function recordResponse(ResponseInterface $response, ?string $profile = null): void
    {
        try {
            $stream = $response->getBody();
            $size = $stream->getSize();
            if ($size === null || $size > 2_000_000) {   // provider JSON is small; skip anything unexpected
                $this->record(0, 0, $profile);

                return;
            }
            $raw = (string) $stream;
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $usage = self::extractUsage(json_decode($raw, true));
            $this->record($usage['input'], $usage['output'], $profile);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Pure: profile label for an HTTP AI call, e.g. "api:api.anthropic.com". */
    public static function profileForUrl(string $url): string
    {
        return 'api:'.(strtolower((string) parse_url($url, PHP_URL_HOST)) ?: 'unknown');
    }

    /** $profile, when given, is also counted per profile (e.g. "cli:claude-personal") for the Integrations page. */
    public function record(int $input, int $output, ?string $profile = null): void
    {
        $period = $this->period();
        $now = now();
        $bump = [
            'requests' => DB::raw('requests + 1'),
            'input_tokens' => DB::raw('input_tokens + '.max(0, $input)),
            'output_tokens' => DB::raw('output_tokens + '.max(0, $output)),
            'updated_at' => $now,
        ];
        DB::table('ai_usage_monthly')->insertOrIgnore(['period' => $period, 'requests' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('ai_usage_monthly')->where('period', $period)->update($bump);

        $empty = ['requests' => 0, 'input_tokens' => 0, 'output_tokens' => 0];
        foreach (self::WINDOWS as $key => $window) {
            DB::table('ai_usage_windows')->insertOrIgnore(['window_key' => $key, 'starts_at' => $now, 'created_at' => $now, 'updated_at' => $now] + $empty);
            // Restart an ended window. The condition makes this safe when several workers record at once.
            DB::table('ai_usage_windows')->where('window_key', $key)
                ->where('starts_at', '<=', $now->copy()->subSeconds($window['seconds']))
                ->update(['starts_at' => $now, 'updated_at' => $now] + $empty);
            DB::table('ai_usage_windows')->where('window_key', $key)->update($bump);
        }

        // Checked up front (once per process): a failing query inside a caller's transaction would abort it on PostgreSQL.
        static $hasProfiles = null;
        $hasProfiles ??= Schema::hasTable('ai_usage_profiles');
        if ($profile === null || ! $hasProfiles) {
            return;
        }
        try {   // the per-profile split is informational: never let it break the call or the total above
            $key = ['period' => $period, 'profile' => mb_substr($profile, 0, 120)];
            DB::table('ai_usage_profiles')->insertOrIgnore($key + ['requests' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('ai_usage_profiles')->where($key)->update($bump + ['last_used_at' => $now]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** This month's usage per profile, busiest first. @return list<array{profile:string,requests:int,tokens:int,last_used_at:?string}> */
    public function profileUsage(): array
    {
        try {
            return DB::table('ai_usage_profiles')->where('period', $this->period())
                ->orderByRaw('input_tokens + output_tokens desc')->get()
                ->map(fn ($r) => [
                    'profile' => $r->profile, 'requests' => (int) $r->requests,
                    'tokens' => (int) $r->input_tokens + (int) $r->output_tokens, 'last_used_at' => $r->last_used_at,
                ])->all();
        } catch (\Throwable) {
            return [];   // table not migrated yet
        }
    }

    /** @return array<string,mixed> */
    public function status(): array
    {
        $s = $this->settings->all();
        $windows = $this->windows($s);
        $row = DB::table('ai_usage_monthly')->where('period', $this->period())->first();
        $used = $row ? (int) $row->input_tokens + (int) $row->output_tokens : 0;
        $requests = $row ? (int) $row->requests : 0;

        return [
            'enabled' => (bool) $s['enabled'],
            'windows' => $windows,
            'remaining' => min(array_column($windows, 'remaining')),   // tokens left before the nearest cap
            'blocked_reason' => self::blockedReason($windows),
            'period' => $this->period(), 'month_tokens' => $used, 'month_requests' => $requests,
            'avg_tokens_per_request' => $requests > 0 ? (int) round($used / $requests) : null,
        ];
    }
}
