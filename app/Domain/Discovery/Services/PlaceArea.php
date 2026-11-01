<?php

namespace App\Domain\Discovery\Services;

/**
 * Area filter for Google Places results, based on structured address components (not on free text where possible).
 * Pure functions only, so the behaviour is unit-testable without a database or HTTP.
 *
 * Note: Google's `regionCode` only biases results; it does not restrict them. This filter is what enforces the area,
 * and results outside the area are discarded AFTER the API call (they still count against the Places quota).
 */
class PlaceArea
{
    /** @var array<string,string> ISO 3166-1 alpha-2 => display name (Indonesian) */
    public const COUNTRIES = [
        'ID' => 'Indonesia', 'MY' => 'Malaysia', 'SG' => 'Singapura', 'TH' => 'Thailand', 'PH' => 'Filipina',
        'VN' => 'Vietnam', 'AU' => 'Australia', 'US' => 'Amerika Serikat', 'GB' => 'Inggris', 'IN' => 'India',
    ];

    private const CITY_TYPES = ['locality', 'administrative_area_level_2', 'administrative_area_level_3', 'administrative_area_level_4', 'sublocality', 'sublocality_level_1'];

    public static function normalize(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = preg_replace('/^(kota administrasi|kota adm\.?|kota|kabupaten|kab\.?|city of|city)\s+/u', '', $s);
        $s = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /** @param array<int,array<string,mixed>> $components Places "addressComponents" */
    public static function matches(array $components, ?string $formattedAddress, ?string $countryCode, ?string $city): bool
    {
        if ($countryCode) {
            foreach ($components as $c) {
                if (in_array('country', $c['types'] ?? [], true)) {
                    if (strtoupper((string) ($c['shortText'] ?? '')) !== strtoupper($countryCode)) {
                        return false;
                    }
                    break;   // no country component at all => cannot tell, so do not reject
                }
            }
        }

        $needle = self::normalize($city);
        if ($needle === '') {
            return true;
        }

        $hay = [];
        foreach ($components as $c) {
            if (array_intersect(self::CITY_TYPES, $c['types'] ?? [])) {
                $hay[] = self::normalize($c['longText'] ?? '');
                $hay[] = self::normalize($c['shortText'] ?? '');
            }
        }
        if (! $hay) {   // no structured data: fall back to the formatted address
            return str_contains(self::normalize($formattedAddress), $needle);
        }
        foreach (array_filter($hay) as $h) {
            if ($h === $needle || str_contains($h, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{country:?string,country_code:?string,city:?string} */
    public static function details(array $components): array
    {
        $out = ['country' => null, 'country_code' => null, 'city' => null];
        $cityByType = [];
        foreach ($components as $c) {
            $types = $c['types'] ?? [];
            if (in_array('country', $types, true)) {
                $out['country'] = $c['longText'] ?? null;
                $out['country_code'] = isset($c['shortText']) ? strtoupper($c['shortText']) : null;
            }
            foreach (['locality', 'administrative_area_level_2'] as $t) {
                if (in_array($t, $types, true)) {
                    $cityByType[$t] = $c['longText'] ?? null;
                }
            }
        }
        $city = $cityByType['locality'] ?? $cityByType['administrative_area_level_2'] ?? null;
        $out['city'] = $city ? trim(preg_replace('/^(kota administrasi|kota adm\.?|kota|kabupaten|kab\.?)\s+/iu', '', $city)) : null;

        return $out;
    }

    /** Add "di {city}" to the query when the city is not already in it. */
    public static function composeQuery(string $query, ?string $city): string
    {
        $city = trim((string) $city);
        if ($city === '' || str_contains(self::normalize($query), self::normalize($city))) {
            return $query;
        }

        return trim($query).' di '.$city;
    }
}
