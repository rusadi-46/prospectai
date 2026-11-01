<?php

namespace App\Domain\Discovery\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Official Google Places API (New) Text Search. Never scrapes Google Maps pages.
 * Every HTTP request is reserved through PlacesUsageGuard first, so a search stops before the configured limit.
 */
class GooglePlacesDiscovery
{
    /** @var array{requests:int,limited:bool} */
    private array $run = ['requests' => 0, 'limited' => false];

    public function __construct(private PlacesUsageGuard $guard, private PlacesSettings $settings) {}

    /** Details of the last search(): how many API requests it used and whether the limit stopped it. */
    public function lastRun(): array
    {
        return $this->run;
    }

    public function search(string $query, int $limit = 20, ?string $regionCode = null): array
    {
        $this->run = ['requests' => 0, 'limited' => false];
        $key = config('prospectai.google_places.key');
        if (! $key) {
            throw new RuntimeException('PROSPECTAI_GOOGLE_PLACES_KEY belum diisi di .env.');
        }

        $limit = max(1, min(60, $limit));
        $maxPages = max(1, min(3, (int) $this->settings->all()['max_pages']));
        $places = [];
        $token = null;

        for ($page = 0; $page < $maxPages && count($places) < $limit; $page++) {
            if (! $this->guard->reserve(1)) {   // nothing is sent to Google when the limit is reached
                $this->run['limited'] = true;
                break;
            }
            $this->run['requests']++;

            $body = array_filter([
                'textQuery' => $query,
                'pageSize' => min(20, $limit - count($places)),
                'languageCode' => config('prospectai.google_places.language', 'id'),
                'regionCode' => $regionCode ?: config('prospectai.google_places.region', 'ID'),   // biases results only; PlaceArea enforces the area
                'pageToken' => $token,
            ], fn ($v) => $v !== null && $v !== '');

            $response = Http::timeout(20)
                ->withHeaders([
                    'X-Goog-Api-Key' => $key,
                    'X-Goog-FieldMask' => 'nextPageToken,places.id,places.displayName,places.formattedAddress,places.websiteUri,places.nationalPhoneNumber,places.rating,places.userRatingCount,places.primaryType,places.googleMapsUri,places.businessStatus,places.addressComponents',
                ])
                ->post(config('prospectai.google_places.endpoint'), $body);

            if ($response->failed()) {
                $message = $response->json('error.message') ?: 'HTTP '.$response->status();
                throw new RuntimeException('Google Places menolak permintaan: '.$message);
            }

            $json = $response->json();
            foreach ($json['places'] ?? [] as $place) {
                $places[] = $place;
            }
            $token = $json['nextPageToken'] ?? null;
            if (! $token) {
                break;
            }
        }

        return collect($places)
            ->filter(fn ($p) => ! empty($p['id']) && ($p['businessStatus'] ?? 'OPERATIONAL') === 'OPERATIONAL')
            ->take($limit)
            ->map(fn ($place) => [
                'external_id' => $place['id'],
                'business_name' => $place['displayName']['text'] ?? 'Unknown business',
                'address' => $place['formattedAddress'] ?? null,
                'website_url' => $place['websiteUri'] ?? null,
                'phone' => $place['nationalPhoneNumber'] ?? null,
                'rating' => $place['rating'] ?? null,
                'rating_count' => $place['userRatingCount'] ?? null,
                'category' => $place['primaryType'] ?? null,
                'maps_url' => $place['googleMapsUri'] ?? null,
                'address_components' => $place['addressComponents'] ?? [],
            ])->values()->all();
    }
}
