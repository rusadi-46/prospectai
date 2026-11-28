<?php

namespace App\Domain\AI\Services;

use Illuminate\Support\Facades\DB;

/** Runtime-editable AI cost controls, stored in prospectai_settings ({"value": …}) under the "ai." prefix. */
class AiSettings
{
    private const PREFIX = 'ai.';

    /** @return array<string,mixed> */
    public function defaults(): array
    {
        return [
            'enabled' => false,            // OFF by default: no AI request can leave the app until you switch it on
            'five_hour_token_cap' => 100000, // input + output tokens per 5-hour window
            'weekly_token_cap' => 500000,    // input + output tokens per 7-day window
            'max_output_tokens' => 900,
            'max_input_chars' => 6000,
            'cache_days' => 30,
        ];
    }

    /** @return array<string,mixed> */
    public function all(): array
    {
        $out = $this->defaults();
        $rows = DB::table('prospectai_settings')->where('key', 'like', self::PREFIX.'%')->pluck('value', 'key');
        foreach ($rows as $key => $raw) {
            $name = substr($key, strlen(self::PREFIX));
            if (! array_key_exists($name, $out)) {
                continue;
            }
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($decoded) && array_key_exists('value', $decoded)) {
                $out[$name] = is_bool($out[$name]) ? (bool) $decoded['value'] : (int) $decoded['value'];
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $values */
    public function save(array $values): void
    {
        $known = $this->defaults();
        foreach ($values as $name => $value) {
            if (! array_key_exists($name, $known)) {
                continue;
            }
            DB::table('prospectai_settings')->updateOrInsert(
                ['key' => self::PREFIX.$name],
                ['value' => json_encode(['value' => $value]), 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }
}
