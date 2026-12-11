<?php

namespace Tests\Support;

use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Zone\ZoneService;

/**
 * Books and drives a ride over the real endpoints, so a shared ride and an ordinary one are
 * measured against identical fixtures.
 */
trait DrivesRideFlow
{
    private ?RideRequest $template = null;

    protected function template(): RideRequest
    {
        return $this->template ??= $this->ride(['current_status' => 'completed']);
    }

    protected function pickup(): array
    {
        $t = $this->template();

        return [$t->pickup_coordinates->latitude, $t->pickup_coordinates->longitude];
    }

    protected function destination(): array
    {
        $t = $this->template();

        return [$t->destination_coordinates->latitude, $t->destination_coordinates->longitude];
    }

    protected function coveringZoneId(): int
    {
        $p = $this->pickup();

        return (int) app(ZoneService::class)->findActiveAt(new Point($p[0], $p[1]))->id;
    }

    /** The corridor both rides travel, so the geometry gates have something real to measure. */
    protected function corridor(array $from, array $to, int $steps = 24): string
    {
        $points = [];

        for ($i = 0; $i <= $steps; $i++) {
            $points[] = [
                $from[0] + ($to[0] - $from[0]) * $i / $steps,
                $from[1] + ($to[1] - $from[1]) * $i / $steps,
            ];
        }

        return Polyline::encode($points);
    }

    protected function fakeProvider(string $route): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 10340,
            'duration' => '1200s',
            'staticDuration' => '1200s',
            'polyline' => ['encodedPolyline' => $route],
        ]]])]);
    }

    /** Shared pricing has to exist for the zone the PICKUP resolves to, not the fixture's fare zone. */
    protected function enableSharedPricing(int $zoneId, int $categoryId): void
    {
        $fare = RideFare::query()->where('zone_id', $zoneId)->where('vehicle_category_id', $categoryId)->first();

        if (! $fare) {
            $template = RideFare::query()->whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
            $fare = $template->replicate();
            $fare->zone_id = $zoneId;
            $fare->vehicle_category_id = $categoryId;
        }

        $fare->forceFill([
            'is_active' => 1,
            'base_fare' => 100,
            'base_fare_per_km' => 20,
            'shared_base_fare_discount_percent' => 20,
            'shared_fare_per_km_discount_percent' => 20,
        ])->save();
    }

    protected function driverOnDuty(int $zoneId): DeliveryMan
    {
        $driver = $this->rideDriver();
        $p = $this->pickup();

        $driver->forceFill([
            'zone_id' => $zoneId,
            'status' => 1,
            'is_ride' => 1,
            'fcm_token' => $driver->fcm_token ?: 'fixture-token',
        ])->save();

        $driver->rider_vehicle?->forceFill(['is_active' => 1])->save();
        $this->driverLocation($driver, $p[0], $p[1])->forceFill(['zone_id' => $zoneId])->save();
        $driver->riderDetails?->forceFill([
            'is_online' => 1,
            'availability_status' => 'available',
            'ride_count' => 0,
        ])->save();

        // Any ride already running shareable here would be a rival carrier and would take the
        // booking instead of the driver this test set up.
        RideRequest::query()
            ->whereIn('current_status', ['accepted', 'ongoing'])
            ->where('is_shareable', 1)
            ->whereNull('shared_ride_id')
            ->update(['is_shareable' => 0]);

        return $driver->fresh();
    }

    protected function book(User $customer, int $categoryId, string $polyline): array
    {
        $this->fakeProvider($polyline);

        $response = $this->actingAs($customer, 'api')->postJson(
            '/api/v1/rideshare/customer/ride/create',
            [
                'pickup_coordinates' => json_encode($this->pickup()),
                'destination_coordinates' => json_encode($this->destination()),
                'customer_coordinates' => json_encode($this->pickup()),
                'customer_request_coordinates' => json_encode($this->pickup()),
                'pickup_address' => 'Banani',
                'destination_address' => 'Dhanmondi',
                'estimated_distance' => 10.34,
                'estimated_time' => 20,
                'estimated_fare' => 492.24,
                'bid' => false,
                'type' => 'ride_request',
                'vehicle_category_id' => $categoryId,
                'zone_id' => $this->coveringZoneId(),
                'is_shareable' => true,
                'encoded_polyline' => $polyline,
            ],
            $this->rideApiHeadersJsonZone(),
        );

        return [$response->status(), (int) $response->json('content.id')];
    }

    protected function accept(string $token, int $rideId): int
    {
        $r = $this->postJson('/api/v1/rideshare/rider/ride/trip-action', [
            'token' => $token,
            'ride_request_id' => $rideId,
            'action' => 'accepted',
        ], $this->rideApiHeadersJsonZone());

        return $r->status();
    }


    protected function startRide(string $token, int $rideId): int
    {
        return $this->postJson('/api/v1/rideshare/rider/ride/match-otp', [
            'token' => $token,
            'ride_request_id' => $rideId,
            'otp' => (string) RideRequest::findOrFail($rideId)->otp,
        ], $this->rideApiHeadersJsonZone())->status();
    }
}
