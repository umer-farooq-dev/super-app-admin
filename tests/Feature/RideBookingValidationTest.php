<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\RideRequestService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/** Phase 9, steps 5–7: C6, C9, H3, H5, H7, H8, H10. */
class RideBookingValidationTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function trip(): RideRequest
    {
        return $this->ride();
    }

    private function driverToken(RideRequest $trip): string
    {
        $token = DB::table('delivery_men')->where('id', $trip->driver_id)->value('auth_token') ?: 'phase9-probe-token';

        // DeliveryMan's delivery_only scope is registered in booted(), which runs once per process
        // and keys off the request path. A test process that booted the model outside an api/*
        // request keeps the scope for every later request, and a pure rider stops resolving.
        DB::table('delivery_men')->where('id', $trip->driver_id)
            ->update(['auth_token' => $token, 'is_delivery' => 1]);

        return $token;
    }

    public function test_a_zero_otp_no_longer_walks_past_the_check(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => ACCEPTED, 'otp' => '4321', 'type' => RIDE_REQUEST])->save();

        $this->postJson('/api/v1/rideshare/rider/ride/match-otp?token='.$this->driverToken($trip), [
            'ride_request_id' => $trip->id,
            'otp' => '0',
        ])->assertStatus(422);

        $this->assertSame(ACCEPTED, $trip->refresh()->current_status,
            '"0" is not empty for the validator but is falsy in PHP, so the comparison never ran');
    }

    public function test_the_otp_must_be_four_digits(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => ACCEPTED, 'otp' => '4321'])->save();

        $this->postJson('/api/v1/rideshare/rider/ride/match-otp?token='.$this->driverToken($trip), [
            'ride_request_id' => $trip->id,
            'otp' => '4',
        ])->assertStatus(422);
    }

    public function test_a_negative_bid_is_refused(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => PENDING])->save();

        $this->postJson('/api/v1/rideshare/rider/ride/bid?token='.$this->driverToken($trip), [
            'ride_request_id' => $trip->id,
            'bid_fare' => -500,
        ])->assertStatus(422);
    }

    public function test_a_route_lookup_failure_falls_back_to_the_stored_distance(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response([], 500)]);

        $trip = $this->trip();
        $trip->forceFill([
            'current_status' => COMPLETED,
            'actual_distance' => 12.5,
            'estimated_distance' => 11.0,
            'paid_fare' => 0,
            'ongoing_at' => now()->subMinutes(20),
            'completed_at' => now(),
        ])->save();

        $fare = $trip->vehicleCategory?->tripFares?->where('zone_id', $trip->zone_id)->first();

        if (! $fare) {
            $this->markTestSkipped('no fare row for this trip zone');
        }

        $service = new class { use \Modules\RideShare\Traits\RideFareTrait; };

        $calculated = $service->calculateFinalFare($trip, $fare);

        $this->assertSame(12.5, (float) $calculated['actual_distance'],
            'a quota stop or an expired key must not make trips impossible to close');
    }

    public function test_idle_minutes_accumulate_instead_of_replacing(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => ONGOING, 'ongoing_at' => now(), 'idle_time' => 0])->save();

        $service = app(RideRequestService::class);

        $this->assertSame(1, $service->addIdleTime($trip->refresh()->load('sharedRides'), 5.0));
        $this->assertSame(5.0, (float) $trip->refresh()->idle_time);

        $service->addIdleTime($trip->refresh()->load('sharedRides'), 3.0);
        $this->assertSame(8.0, (float) $trip->refresh()->idle_time,
            'the app sends one idle period at a time, so the server adds rather than overwrites');
    }

    public function test_each_idle_report_is_kept_as_its_own_period(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => ONGOING, 'ongoing_at' => now(), 'idle_time' => 0])->save();

        $service = app(RideRequestService::class);
        $service->addIdleTime($trip->refresh()->load('sharedRides'), 5.0);
        $service->addIdleTime($trip->refresh()->load('sharedRides'), 2.5);

        $periods = $trip->refresh()->idlePeriods;

        $this->assertSame([5.0, 2.5], $periods->pluck('minutes')->all());
        $this->assertEqualsWithDelta(150, Carbon::parse($periods[1]->started_at)
            ->diffInSeconds(Carbon::parse($periods[1]->ended_at)), 1,
            'the app reports a period once it has ended, so it started `minutes` before now');
    }

    public function test_refused_idle_minutes_leave_no_period_behind(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => COMPLETED, 'completed_at' => now(), 'idle_time' => 4])->save();

        app(RideRequestService::class)->addIdleTime($trip->refresh()->load('sharedRides'), 6.0);

        $this->assertSame(0, $trip->refresh()->idlePeriods()->count());
    }

    public function test_ride_details_carry_the_delay_start_and_the_idle_activity(): void
    {
        $trip = $this->trip();
        $arrivedAt = now()->subMinutes(12)->startOfSecond();
        $trip->forceFill(['current_status' => ONGOING, 'type' => RIDE_REQUEST, 'idle_time' => 0,
            'driver_arrives_at' => $arrivedAt, 'ongoing_at' => now()->subMinutes(8)])->save();

        app(RideRequestService::class)->addIdleTime($trip->refresh()->load('sharedRides'), 3.0);

        $response = $this->getJson('/api/v1/rideshare/rider/ride/details/'.$trip->id.'?token='.$this->driverToken($trip))
            ->assertOk();

        $this->assertSame($arrivedAt->copy()->utc()->toJSON(), $response->json('content.delay_start_time'));
        $this->assertIsNumeric($response->json('content.delay_free_minutes'));
        $this->assertIsNumeric($response->json('content.idle_free_minutes'));
        $this->assertCount(1, $response->json('content.idle_activity'));
        $this->assertEquals(3.0, $response->json('content.idle_activity.0.minutes'));
        $this->assertNotNull($response->json('content.idle_activity.0.started_at'));
        $this->assertNotNull($response->json('content.idle_activity.0.ended_at'));
    }

    public function test_each_passenger_in_ride_details_carries_the_root_fields_of_its_own_leg(): void
    {
        $carrier = $this->trip();
        $carrier->forceFill(['current_status' => ONGOING, 'type' => RIDE_REQUEST, 'idle_time' => 0,
            'driver_arrives_at' => now()->subMinutes(14), 'ongoing_at' => now()->subMinutes(10)])->save();
        $carrier->forceFill(['shared_ride_id' => $carrier->id])->save();

        $joiner = $this->ride(['customer_id' => $this->anotherCustomer()->id, 'current_status' => ONGOING,
            'type' => RIDE_REQUEST, 'idle_time' => 0, 'shared_ride_id' => $carrier->id, 'estimated_fare' => 321,
            'driver_arrives_at' => now()->subMinutes(6)->startOfSecond(), 'ongoing_at' => now()->subMinutes(5)]);

        app(RideRequestService::class)->addIdleTime($carrier->refresh()->load('sharedRides'), 2.0);

        $root = $this->getJson('/api/v1/rideshare/rider/ride/details/'.$joiner->id.'?token='.$this->driverToken($joiner))
            ->assertOk()
            ->json('content');

        $this->assertCount(2, $root['passengers']);

        $rootKeys = array_diff(array_keys($root), ['passengers', 'shared_ride', 'stops', 'next_stop']);

        foreach ($root['passengers'] as $passenger) {
            $this->assertSame([], array_values(array_diff($rootKeys, array_keys($passenger))),
                'every root field of the ride must be on the passenger too');
            $this->assertArrayNotHasKey('passengers', $passenger, 'a passenger never nests its own passenger list');
            $this->assertArrayNotHasKey('stops', $passenger);
        }

        $own = collect($root['passengers'])->firstWhere('ride_request_id', $joiner->id);

        $this->assertSame($joiner->id, $own['id']);
        $this->assertSame($root['delay_start_time'], $own['delay_start_time']);
        $this->assertSame($root['estimated_fare'], $own['estimated_fare']);
        $this->assertCount(1, collect($root['passengers'])->firstWhere('ride_request_id', $carrier->id)['idle_activity']);
    }

    public function test_idle_minutes_land_on_a_ride_that_never_had_any(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => ONGOING, 'ongoing_at' => now(),
            'driver_arrives_at' => null, 'idle_time' => null])->save();

        app(RideRequestService::class)->addIdleTime($trip->refresh()->load('sharedRides'), 2.5);

        $this->assertSame(2.5, (float) $trip->refresh()->idle_time,
            'the column starts null, and NULL + 2.5 is NULL in SQL, so a bare increment silently '
            .'dropped every minute while the endpoint still answered 200');
    }

    public function test_idle_minutes_are_refused_once_nobody_is_on_board(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => COMPLETED, 'completed_at' => now(), 'idle_time' => 4])->save();

        $this->assertSame(0, app(RideRequestService::class)
            ->addIdleTime($trip->refresh()->load('sharedRides'), 6.0));

        $this->assertSame(4.0, (float) $trip->refresh()->idle_time,
            'minutes arriving after the trip ended are dropped, not billed');
    }

    public function test_the_recorded_idle_time_survives_a_second_fare_calculation(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response([], 500)]);

        $trip = $this->trip();
        $trip->forceFill([
            'current_status' => COMPLETED,
            'actual_distance' => 5.0,
            'idle_time' => 30,
            'estimated_time' => 20,
            'paid_fare' => 0,
            'ongoing_at' => now()->subMinutes(40),
            'completed_at' => now(),
        ])->save();

        $fare = $trip->vehicleCategory?->tripFares?->where('zone_id', $trip->zone_id)->first();

        if (! $fare) {
            $this->markTestSkipped('no fare row for this trip zone');
        }

        $service = new class { use \Modules\RideShare\Traits\RideFareTrait; };

        $service->calculateFinalFare($trip->refresh(), $fare);
        $service->calculateFinalFare($trip->refresh(), $fare);

        $this->assertSame(30, (int) $trip->refresh()->idle_time,
            'the source value was overwritten with the buffered one, so the idle fee eroded by one '
            .'buffer on every repeat call');
    }
}
