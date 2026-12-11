<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\RideRequestService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideBookingRepriceGuardTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function pricing(float $fare): array
    {
        return [
            'estimated_fare' => $fare,
            'actual_fare' => $fare,
            'rise_request_count' => 1,
            'return_fee' => 0,
            'cancellation_fee' => 0,
        ];
    }

    private function reprice(RideRequest $ride, int|string $asCustomer, float $fare): ?RideRequest
    {
        try {
            return app(RideRequestService::class)->placeRide(
                payload: [
                    'ride_request_id' => $ride->id,
                    'customer_id' => $asCustomer,
                    'type' => 'ride_request',
                    'zone_id' => $ride->zone_id,
                    'bid' => true,
                ],
                pricing: $this->pricing($fare),
            );
        } catch (\Throwable $exception) {
            return null;
        }
    }

    public function test_a_customer_cannot_reprice_another_customers_ride(): void
    {
        $victim = $this->ride(['current_status' => 'pending']);
        $before = (float) $victim->actual_fare;

        $attacker = User::query()->where('id', '!=', $victim->customer_id)->orderBy('id')->firstOrFail();

        $this->reprice($victim, $attacker->id, 99999);

        $this->assertEqualsWithDelta($before, (float) $victim->fresh()->actual_fare, 0.01,
            'the reprice branch used the unscoped finder, so any ride id could be rewritten');
        $this->assertSame(0, (int) $victim->fresh()->rise_request_count);
    }

    public function test_a_customer_cannot_reprice_their_own_ride_once_it_is_running(): void
    {
        $ride = $this->ride(['current_status' => 'ongoing']);
        $before = (float) $ride->actual_fare;

        $this->reprice($ride, $ride->customer_id, 1);

        $this->assertEqualsWithDelta($before, (float) $ride->fresh()->actual_fare, 0.01,
            'naming actual_fare = 1 mid-trip made calculateFinalFare bill 1 instead of the metered fare');
    }

    public function test_the_owner_can_still_raise_the_fare_while_the_ride_is_pending(): void
    {
        $ride = $this->ride(['current_status' => 'pending']);

        $raised = $this->reprice($ride, $ride->customer_id, 777);

        $this->assertNotNull($raised, 'raising the fare to attract a driver is the point of this branch');
        $this->assertEqualsWithDelta(777.0, (float) $ride->fresh()->actual_fare, 0.01);
        $this->assertSame(1, (int) $ride->fresh()->rise_request_count);
    }

    public function test_a_shareable_ride_keeps_its_two_fares_in_step(): void
    {
        $fare = \Modules\RideShare\Entities\RideFare::query()
            ->whereNotNull('vehicle_category_id')
            ->orderBy('id')
            ->firstOrFail();

        $fare->forceFill([
            'is_active' => 1,
            'base_fare' => 50,
            'base_fare_per_km' => 20,
            'shared_base_fare_discount_percent' => 50,
            'shared_fare_per_km_discount_percent' => 50,
        ])->save();

        $ride = app(RideRequestService::class)->createTrip([
            'customer_id' => $this->ride()->customer_id,
            'vehicle_category_id' => $fare->vehicle_category_id,
            'zone_id' => $fare->zone_id,
            'actual_fare' => 250,
            'estimated_fare' => 250,
            'estimated_distance' => 10,
            'estimated_time' => 20,
            'type' => 'ride_request',
            'is_shareable' => true,
            'pickup_coordinates' => new \MatanYadaev\EloquentSpatial\Objects\Point(23.78, 90.40),
            'destination_coordinates' => new \MatanYadaev\EloquentSpatial\Objects\Point(23.79, 90.41),
            'customer_request_coordinates' => new \MatanYadaev\EloquentSpatial\Objects\Point(23.78, 90.40),
            'pickup_address' => 'a',
            'destination_address' => 'b',
        ]);

        $this->assertEqualsWithDelta((float) $ride->estimated_fare, (float) $ride->actual_fare, 0.01,
            'a mismatch is read as a customer fare raise by the rider accept path, which fabricates a BID '
            .'row at the regular fare and bypasses the shared rate table entirely');
        $this->assertEqualsWithDelta(250.0, (float) $ride->regular_estimated_fare, 0.01);
        $this->assertLessThan(250.0, (float) $ride->estimated_fare);
    }
}
