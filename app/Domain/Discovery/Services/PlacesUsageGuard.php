<?php

namespace App\Domain\Discovery\Services;

use Illuminate\Support\Facades\DB;

/**
 * Local billing guard for Google Places requests.
 *
 * It counts only requests made by this application, per Google billing month (Pacific time), and refuses a
 * request that would pass the configured limit. It is a safety net, NOT a substitute for a quota cap or budget
 * alert in Google Cloud: other apps/keys, retries by Google, or a different SKU price are invisible to it.
 */
class PlacesUsageGuard
{
    public function __construct(private PlacesSettings $settings) {}

    public function period(): string
    {
        return now('America/Los_Angeles')->format('Y-m');
    }

    /** Maximum requests allowed this month for the given settings. Pure, so it can be unit-tested. */
    public static function limitFor(array $s): int
    {
        $free = max(0, (int) $s['free_quota']);
        if (empty($s['allow_over_free'])) {
            return max(0, $free - max(0, (int) $s['safety_margin']));   // stay safely inside the free tier
        }
        $price = (float) $s['price_per_1000'];
        $extra = $price > 0 ? (int) floor(max(0, (float) $s['max_extra_spend_usd']) / $price * 1000) : 0;

        return $free + $extra;
    }

    public static function estimatedCost(int $used, array $s): float
    {
        return round(max(0, $used - (int) $s['free_quota']) * (float) $s['price_per_1000'] / 1000, 4);
    }

    public function used(): int
    {
        return (int) (DB::table('google_places_usage')->where('period', $this->period())->value('requests') ?? 0);
    }

    /** Atomically reserve $n requests. Returns false (and reserves nothing) if that would exceed the limit. */
    public function reserve(int $n = 1): bool
    {
        $limit = self::limitFor($this->settings->all());

        return DB::transaction(function () use ($n, $limit) {
            $period = $this->period();
            DB::table('google_places_usage')->insertOrIgnore(['period' => $period, 'requests' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('google_places_usage')->where('period', $period)->lockForUpdate()->first();
            if ($row->requests + $n > $limit) {
                return false;
            }
            DB::table('google_places_usage')->where('period', $period)->update(['requests' => $row->requests + $n, 'updated_at' => now()]);

            return true;
        });
    }

    /** @return array<string,mixed> */
    public function status(): array
    {
        $s = $this->settings->all();
        $used = $this->used();
        $limit = self::limitFor($s);

        return [
            'period' => $this->period(),
            'used' => $used,
            'limit' => $limit,
            'remaining' => max(0, $limit - $used),
            'estimated_cost_usd' => self::estimatedCost($used, $s),
            'max_possible_cost_usd' => self::estimatedCost($limit, $s),
        ];
    }
}
