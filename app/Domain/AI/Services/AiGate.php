<?php

namespace App\Domain\AI\Services;

use Illuminate\Support\Facades\DB;
use Psr\Http\Message\ResponseInterface;

/**
 * Single control point for every outbound AI call (Claude /v1/messages and any OpenAI-compatible /chat/completions).
 * Registered once as global HTTP middleware, so the six call sites cannot bypass it.
 *
 *  - blocks the request when AI is switched off or the monthly token cap is reached (nothing is sent to the provider)
 *  - records real token usage from the provider's response
 */
class AiGate
{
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
        $used = $this->usedTokens();
        if ($used >= (int) $s['monthly_token_cap']) {
            throw new AiBudgetExceededException("Batas token AI bulan ini tercapai ({$used}).");
        }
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
    public function recordResponse(ResponseInterface $response): void
    {
        try {
            $stream = $response->getBody();
            $size = $stream->getSize();
            if ($size === null || $size > 2_000_000) {   // provider JSON is small; skip anything unexpected
                $this->record(0, 0);

                return;
            }
            $raw = (string) $stream;
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $usage = self::extractUsage(json_decode($raw, true));
            $this->record($usage['input'], $usage['output']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function record(int $input, int $output): void
    {
        $period = $this->period();
        DB::table('ai_usage_monthly')->insertOrIgnore(['period' => $period, 'requests' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ai_usage_monthly')->where('period', $period)->update([
            'requests' => DB::raw('requests + 1'),
            'input_tokens' => DB::raw('input_tokens + '.max(0, $input)),
            'output_tokens' => DB::raw('output_tokens + '.max(0, $output)),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string,mixed> */
    public function status(): array
    {
        $s = $this->settings->all();
        $row = DB::table('ai_usage_monthly')->where('period', $this->period())->first();
        $used = $row ? (int) $row->input_tokens + (int) $row->output_tokens : 0;
        $requests = $row ? (int) $row->requests : 0;
        $cap = (int) $s['monthly_token_cap'];

        return [
            'period' => $this->period(), 'enabled' => (bool) $s['enabled'], 'used_tokens' => $used, 'cap' => $cap,
            'remaining' => max(0, $cap - $used), 'requests' => $requests,
            'avg_tokens_per_request' => $requests > 0 ? (int) round($used / $requests) : null,
        ];
    }
}
