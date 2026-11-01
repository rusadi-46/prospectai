<?php

namespace App\Domain\Discovery\Services;

use Illuminate\Support\Facades\DB;

/** Runtime-editable Google Places settings, stored in prospectai_settings ({"value": …}) over config defaults. */
class PlacesSettings
{
    private const PREFIX = 'places.';

    /** @return array<string,mixed> */
    public function defaults(): array
    {
        $c = config('prospectai.google_places');

        return [
            'free_quota' => (int) $c['free_quota'],
            'safety_margin' => (int) $c['safety_margin'],
            'price_per_1000' => (float) $c['price_per_1000'],
            'allow_over_free' => false,
            'max_extra_spend_usd' => 0.0,
            'max_pages' => max(1, min(3, (int) $c['max_pages'])),
            'storage' => $c['storage'] === 'full' ? 'full' : 'safe',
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
                $out[$name] = is_bool($out[$name]) ? (bool) $decoded['value'] : (is_int($out[$name]) ? (int) $decoded['value'] : (is_float($out[$name]) ? (float) $decoded['value'] : $decoded['value']));
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $values only known keys are stored */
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
