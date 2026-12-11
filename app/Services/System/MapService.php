<?php

namespace App\Services\System;

use App\Events\MapApiCalled;
use App\Services\BaseService;
use Closure;
use App\Support\Cache\ApiCache;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class MapService extends BaseService
{
    private const AUTOCOMPLETE_URL = 'https://places.googleapis.com/v1/places:autocomplete';

    private const MIN_SEARCH_LENGTH = 3;

    private const PLACE_DETAILS_URL = 'https://places.googleapis.com/v1/places/';

    private const GEOCODE_URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    private const DISTANCE_MATRIX_URL = 'https://routes.googleapis.com/distanceMatrix/v2:computeRouteMatrix';

    private const COMPUTE_ROUTES_URL = 'https://routes.googleapis.com/directions/v2:computeRoutes';

    private ?string $apiKey = null;

    public function __construct(
        private readonly ?Closure $apiKeyResolver = null
    ) {
    }

    public function searchPlaces(string $searchText, string $locale, ?string $sessionToken = null): mixed
    {
        // Every prefix of a typed address is its own cache key, so "dhaka" costs five billed
        // lookups if the first keystroke is sent. One or two characters cannot usefully match an
        // address anyway. Answering with no suggestions is what the caller already handles when
        // Google finds nothing, so nothing has to change on the client for this to be safe.
        if (mb_strlen(trim($searchText)) < self::MIN_SEARCH_LENGTH) {
            return [];
        }

        $cacheKey = 'place_autocomplete_' . md5($searchText . '_' . $locale);

        return $this->remember('place_autocomplete', $cacheKey, now()->addMinutes(30), fn () => $this->post(
            self::AUTOCOMPLETE_URL,
            ['input' => $searchText, 'languageCode' => $locale]
                + ($sessionToken === null ? [] : ['sessionToken' => $sessionToken]),
        ));
    }

    public function findPlace(string $placeId, ?string $sessionToken = null): mixed
    {
        $cacheKey = 'place_details_' . md5($placeId);

        $url = self::PLACE_DETAILS_URL . $placeId
            . ($sessionToken === null ? '' : '?sessionToken=' . urlencode($sessionToken));

        return $this->remember('place_details', $cacheKey, now()->addDays(7), fn () => $this->get(
            $url,
            ['X-Goog-FieldMask: id,displayName,formattedAddress,location'],
        ));
    }




    public function resolveCoordinates(mixed $latitude, mixed $longitude, int $timeoutSeconds = 30): mixed
    {
        $cacheKey = 'geocode_api_' . md5(round($latitude, 5) . '_' . round($longitude, 5));

        $cached = $this->cached($cacheKey);
        if ($cached !== null) {
            $this->report('geocode', fromCache: true);

            return $cached;
        }

        $response = Http::timeout($timeoutSeconds)->get(self::GEOCODE_URL . '?latlng=' . $latitude . ',' . $longitude . '&key=' . $this->apiKey());
        $result = $response->json();
        $ok = $response->successful() && $result !== null && ($result['status'] ?? null) === 'OK';

        if ($ok) {
            $this->store($cacheKey, $result, now()->addDays(7));
        }

        $this->report('geocode', fromCache: false, error: $ok ? null : ($result['status'] ?? 'request_failed'));

        return $result;
    }

    public function routeMatrix(array $origin, array $destination, string $mode): mixed
    {
        $cacheKey = 'distance_api_' . $this->routeHash($origin, $destination, $mode);

        return $this->remember('distance_matrix', $cacheKey, now()->addHours(24), function () use ($origin, $destination, $mode) {
            $decoded = $this->post(
                self::DISTANCE_MATRIX_URL,
                [
                    'origins' => [['waypoint' => ['location' => ['latLng' => $this->latLng($origin)]]]],
                    'destinations' => [['waypoint' => ['location' => ['latLng' => $this->latLng($destination)]]]],
                    'travelMode' => $mode,
                ],
                ['X-Goog-FieldMask: duration,distanceMeters,localizedValues'],
            );

            return is_array($decoded) ? ($decoded[0] ?? null) : null;
        });
    }

    public function computeRoute(array $origin, array $destination, string $mode): mixed
    {
        $cacheKey = 'direction_api_' . $this->routeHash($origin, $destination, $mode);

        $cached = $this->cached($cacheKey);
        if ($cached !== null) {
            $this->report('directions', fromCache: true);

            return $cached;
        }

        $result = $this->post(
            self::COMPUTE_ROUTES_URL,
            [
                'origin' => ['location' => ['latLng' => $this->latLng($origin)]],
                'destination' => ['location' => ['latLng' => $this->latLng($destination)]],
                'travelMode' => $mode,
                'routingPreference' => 'TRAFFIC_AWARE',
            ],
            ['X-Goog-FieldMask: routes.duration,routes.distanceMeters,routes.polyline.encodedPolyline'],
            failOnError: true,
        );

        if (is_array($result) && array_key_exists('error', $result)) {
            $this->report('directions', fromCache: false, error: (string) $result['error']);

            return $result;
        }

        if ($result !== null) {
            $this->store($cacheKey, $result, now()->addHour());
        }

        $this->report('directions', fromCache: false, error: $result === null ? 'empty_response' : null);

        return $result;
    }

    /**
     * The provider's error as one line.
     *
     * Google answers a rejected call with `error` as an object, so casting it straight to a string
     * raised a warning and recorded the word "Array" -- losing the reason on exactly the calls the
     * cost ledger exists to explain.
     */
    public function probe(array $origin): array
    {
        $destination = ['lat' => $origin['lat'] + 0.01, 'lng' => $origin['lng'] + 0.01];

        try {
            $geocode = Http::timeout(10)->get(self::GEOCODE_URL, [
                'latlng' => $origin['lat'] . ',' . $origin['lng'],
                'key' => $this->apiKey(),
            ])->json();
        } catch (\Exception $exception) {
            $geocode = null;
        }

        $matrix = $this->post(
            self::DISTANCE_MATRIX_URL,
            [
                'origins' => [['waypoint' => ['location' => ['latLng' => $this->latLng($origin)]]]],
                'destinations' => [['waypoint' => ['location' => ['latLng' => $this->latLng($destination)]]]],
                'travelMode' => 'DRIVE',
            ],
            ['X-Goog-FieldMask: distanceMeters'],
        );

        $results = [
            'geocode' => match (true) {
                ! is_array($geocode) => 'no_response',
                in_array($geocode['status'] ?? null, ['OK', 'ZERO_RESULTS'], true) => null,
                default => trim(($geocode['status'] ?? '') . ': ' . ($geocode['error_message'] ?? ''), ': '),
            },
            'place_autocomplete' => $this->probeError($this->post(self::AUTOCOMPLETE_URL, ['input' => 'Restaurant'])),
            'distance_matrix' => $this->probeError(is_array($matrix) && array_is_list($matrix) ? ($matrix[0] ?? []) : $matrix),
            'directions' => $this->probeError($this->post(
                self::COMPUTE_ROUTES_URL,
                [
                    'origin' => ['location' => ['latLng' => $this->latLng($origin)]],
                    'destination' => ['location' => ['latLng' => $this->latLng($destination)]],
                    'travelMode' => 'DRIVE',
                ],
                ['X-Goog-FieldMask: routes.distanceMeters'],
            )),
        ];

        foreach ($results as $api => $error) {
            $this->report($api, fromCache: false, error: $error);
        }

        return $results;
    }

    private function probeError(mixed $result): ?string
    {
        return $result === null ? 'no_response' : $this->errorOf($result);
    }

    private function errorOf(mixed $result): ?string
    {
        if (! is_array($result) || ! isset($result['error'])) {
            return null;
        }

        $error = $result['error'];

        if (is_array($error)) {
            return (string) ($error['message'] ?? $error['status'] ?? json_encode($error));
        }

        return (string) $error;
    }

    private function remember(string $api, string $cacheKey, mixed $expiresAt, callable $resolver): mixed
    {
        $cached = $this->cached($cacheKey);
        if ($cached !== null) {
            $this->report($api, fromCache: true);

            return $cached;
        }

        $result = $resolver();
        $error = $this->errorOf($result);

        if ($result !== null && $error === null) {
            $this->store($cacheKey, $result, $expiresAt);
        }

        $this->report($api, fromCache: false, error: $error ?? ($result === null ? 'empty_response' : null));

        return $result;
    }

    /**
     * Reported from this one place rather than the controller, because the controller cannot tell a
     * cache hit from a paid call — and the ratio between those two is the only thing the cost
     * question turns on.
     */
    private function report(string $api, bool $fromCache, ?string $error = null): void
    {
        event(new MapApiCalled(api: $api, fromCache: $fromCache, error: $error));
    }

    private function cached(string $cacheKey): mixed
    {
        try {
            return ApiCache::get('map_lookup', $cacheKey);
        } catch (\Exception $exception) {
            return null;
        }
    }

    private function store(string $cacheKey, mixed $value, mixed $expiresAt): void
    {
        try {
            ApiCache::put('map_lookup', $cacheKey, $value, $expiresAt);
        } catch (\Exception $exception) {
        }
    }

    private function post(string $url, array $payload, array $extraHeaders = [], bool $failOnError = false): mixed
    {
        $handle = curl_init();
        curl_setopt($handle, CURLOPT_URL, $url);
        curl_setopt($handle, CURLOPT_POST, true);
        curl_setopt($handle, CURLOPT_HTTPHEADER, array_merge($this->headers(), $extraHeaders));
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload));

        if ($failOnError) {
            curl_setopt($handle, CURLOPT_FAILONERROR, true);
        }

        $response = curl_exec($handle);
        $error = curl_error($handle);
        curl_close($handle);

        if ($failOnError && $error) {
            return ['error' => $error];
        }

        return $response === false ? null : json_decode($response, true);
    }

    private function get(string $url, array $extraHeaders = []): mixed
    {
        $handle = curl_init();
        curl_setopt($handle, CURLOPT_URL, $url);
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_HTTPHEADER, array_merge($this->headers(), $extraHeaders));

        $response = curl_exec($handle);
        curl_close($handle);

        return $response === false ? null : json_decode($response, true);
    }


    private function headers(): array
    {
        return [
            'Content-Type: application/json',
            'X-Goog-Api-Key: ' . $this->apiKey(),
        ];
    }

    private function latLng(array $point): array
    {
        return ['latitude' => $point['lat'], 'longitude' => $point['lng']];
    }

    private function routeHash(array $origin, array $destination, string $mode): string
    {
        return md5(
            round($origin['lat'], 5) . '_' . round($origin['lng'], 5) . '_' .
            round($destination['lat'], 5) . '_' . round($destination['lng'], 5) . '_' . $mode
        );
    }

    private function apiKey(): ?string
    {
        return $this->apiKey ??= ($this->apiKeyResolver)();
    }

}
