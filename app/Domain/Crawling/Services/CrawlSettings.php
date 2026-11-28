<?php

namespace App\Domain\Crawling\Services;

use Illuminate\Support\Facades\DB;

/** Runtime-editable auto-crawl controls, stored in prospectai_settings ({"value": …}) under the "crawl." prefix. */
class CrawlSettings
{
    private const PREFIX = 'crawl.';

    public const SOURCES = ['unaudited', 'stale'];

    /** @return array<string,mixed> */
    public function defaults(): array
    {
        return [
            'auto_enabled' => false,   // hourly scheduled auto-audit; the manual "run now" button works regardless
            'per_run' => 10,           // max websites queued per run
            'per_day' => 30,           // max websites queued per calendar day (manual + automatic together)
            'min_score' => 0,          // only leads at or above this potential score are picked
            'source' => 'unaudited',   // unaudited = never-audited sites · stale = already-audited sites due for a refresh
            'recrawl_days' => 30,      // "stale" source: re-audit a site once its last audit is this many days old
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
                $out[$name] = match (true) {
                    is_bool($out[$name]) => (bool) $decoded['value'],
                    is_string($out[$name]) => in_array($decoded['value'], self::SOURCES, true) ? $decoded['value'] : $out[$name],
                    default => (int) $decoded['value'],
                };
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
