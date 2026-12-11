<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideReview;
use Modules\RideShare\Services\Ride\RideRequestService;
use Modules\RideShare\Services\Ride\SharedRideMatchService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * The driver's three-tab trip screen for a shared ride.
 *
 * The overview tab describes a journey, and the root of `rider/ride/details` describes one leg:
 * ask for either id and you get that passenger's addresses, fare and status. Everything here
 * pins the group object that closes that gap, plus the per-leg fields the passenger tabs read.
 */
class SharedRideDriverTripTabsTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function corridor(float $from = 23.75, float $to = 23.85, float $lng = 90.40): string
    {
        $points = [];

        for ($i = 0; $i <= 20; $i++) {
            $points[] = [$from + ($to - $from) * $i / 20, $lng];
        }

        return Polyline::encode($points);
    }

    private function sharedRide(array $carrier = [], array $joiner = []): RideRequest
    {
        RideFare::query()
            ->where('zone_id', $this->rideFareZoneId())
            ->where('vehicle_category_id', $this->rideVehicleCategoryId())
            ->firstOrFail()
            ->forceFill([
                'is_active' => 1,
                'shared_base_fare_discount_percent' => 20,
                'shared_fare_per_km_discount_percent' => 20,
            ])->save();

        $running = $this->ride($carrier + [
            'current_status' => ONGOING,
            'is_shareable' => 1,
            'ongoing_at' => now(),
            'encoded_polyline' => $this->corridor(),
            'pickup_coordinates' => new Point(23.75, 90.40),
            'destination_coordinates' => new Point(23.85, 90.40),
        ]);

        $waiting = $this->ride($joiner + [
            'customer_id' => $this->anotherCustomer()->id,
            'current_status' => 'pending',
            'is_shareable' => 1,
            'driver_id' => null,
            'ongoing_at' => null,
            'encoded_polyline' => $this->corridor(23.78, 23.84),
            'pickup_coordinates' => new Point(23.78, 90.40),
            'destination_coordinates' => new Point(23.84, 90.40),
        ]);

        $this->assertTrue(app(SharedRideMatchService::class)->pair($running, $waiting));

        return $running->fresh();
    }

    private function payload(RideRequest $ride): array
    {
        $response = $this->getJson(
            '/api/v1/rideshare/rider/ride/details/'.$ride->getKey().'?token='.$this->driverToken(),
            $this->rideApiHeadersJsonZone(),
        );

        $response->assertOk();

        return $response->json('content.0') ?? $response->json('content');
    }

    private function leg(array $payload, bool $carrier): array
    {
        foreach ($payload['passengers'] as $entry) {
            if ($entry['is_carrier'] === $carrier) {
                return $entry;
            }
        }

        $this->fail($carrier ? 'no carrier leg in the payload' : 'no joining leg in the payload');
    }

    public function test_the_overview_totals_the_journey_rather_than_one_leg(): void
    {
        $ride = $this->sharedRide(
            ['estimated_distance' => 10, 'estimated_time' => 20, 'estimated_fare' => 500],
            ['estimated_distance' => 6, 'estimated_time' => 13, 'estimated_fare' => 300],
        );

        $overview = $this->payload($ride)['shared_ride'];

        $this->assertSame(16.0, $overview['estimated_distance']);
        $this->assertSame(33.0, $overview['estimated_time']);
        $this->assertSame(800.0, $overview['estimated_fare'],
            'the overview fare is both legs, not the leg whose id was asked for');
        // One entry per passenger, not the distinct set: two passengers paying cash are two
        // collections the driver has to make.
        $this->assertSame(['cash', 'cash'], collect($overview['payment_methods'])->pluck('payment_method')->all());
        $this->assertCount(2, $overview['payment_methods']);
        $this->assertSame(ONGOING, $overview['current_status']);
        $this->assertFalse($overview['is_paused']);
    }

    public function test_an_ordinary_ride_carries_no_group_object(): void
    {
        $payload = $this->payload($this->ride(['current_status' => ONGOING, 'ongoing_at' => now()]));

        $this->assertNull($payload['shared_ride'],
            'the single passenger layout must stay untouched');
        $this->assertNull($payload['passengers']);
    }

    public function test_a_cancelled_leg_leaves_the_driven_totals_but_keeps_its_money(): void
    {
        $ride = $this->sharedRide(
            ['estimated_distance' => 10, 'estimated_time' => 20, 'estimated_fare' => 500],
            ['estimated_distance' => 6, 'estimated_time' => 13, 'estimated_fare' => 300],
        );

        $ride->shared_with->forceFill([
            'current_status' => CANCELLED,
            'cancelled_at' => now(),
            'cancelled_by' => CUSTOMER,
            'cancellation_fee' => 40,
            'estimated_fare' => 300,
            'paid_fare' => 0,
        ])->save();

        $overview = $this->payload($ride->fresh())['shared_ride'];

        $this->assertSame(10.0, $overview['estimated_distance'],
            'a passenger dropped before pickup never added their kilometres to the journey');
        $this->assertSame(500.0, $overview['estimated_fare']);
        $this->assertSame(540.0, $overview['due_amount'],
            'the cancellation fee is still money the driver collects');
        $this->assertSame(40.0, $this->leg($this->payload($ride->fresh()), carrier: false)['due_amount']);
    }

    public function test_the_receivable_amount_is_what_is_left_to_collect(): void
    {
        $ride = $this->sharedRide(
            ['estimated_fare' => 500, 'actual_fare' => 650.92, 'paid_fare' => 0, 'payment_status' => 'unpaid'],
            ['estimated_fare' => 300, 'payment_status' => 'unpaid'],
        );

        $this->assertSame(650.92, $this->leg($this->payload($ride), carrier: true)['due_amount'],
            'ride_requests.due_amount is a column nothing writes, so it read zero on an unpaid cash leg');
    }

    public function test_a_settled_leg_owes_the_settled_total_and_a_paid_one_owes_nothing(): void
    {
        $ride = $this->sharedRide(
            ['paid_fare' => 712.5, 'actual_fare' => 650.92, 'payment_status' => 'unpaid'],
            ['paid_fare' => 300, 'payment_status' => PAID],
        );

        $payload = $this->payload($ride);

        $this->assertSame(712.5, $this->leg($payload, carrier: true)['due_amount'],
            'settlement writes the amount to collect into paid_fare and leaves the status unpaid');
        $this->assertSame(0.0, $this->leg($payload, carrier: false)['due_amount']);
    }

    public function test_each_leg_carries_its_own_actual_distance_and_time(): void
    {
        $ride = $this->sharedRide(
            ['actual_distance' => 24.2, 'actual_time' => 150],
            ['actual_distance' => 9.4, 'actual_time' => 61],
        );

        $payload = $this->payload($ride);

        $this->assertSame(24.2, $this->leg($payload, carrier: true)['actual_distance']);
        $this->assertSame(150.0, $this->leg($payload, carrier: true)['actual_time']);
        $this->assertSame(9.4, $this->leg($payload, carrier: false)['actual_distance']);
        $this->assertSame(61.0, $this->leg($payload, carrier: false)['actual_time']);
    }

    public function test_a_passenger_block_carries_only_what_the_driver_needs(): void
    {
        $customer = $this->leg($this->payload($this->sharedRide()), carrier: true)['customer'];

        $this->assertSame(
            ['avg_rating', 'first_name', 'id', 'last_name', 'phone', 'profile_image', 'rating_count', 'total_ride_count'],
            collect(array_keys($customer))->sort()->values()->all(),
        );

        foreach (['fcm_token', 'remember_token', 'email', 'date_of_birth', 'gender', 'other_documents',
            'loyalty_points', 'coupon', 'is_active', 'user_type'] as $leaked) {
            $this->assertArrayNotHasKey($leaked, $customer,
                $leaked.' is another user\'s record handed to the driver');
        }
    }

    public function test_a_passenger_rating_counts_only_the_reviews_that_passenger_received(): void
    {
        $ride = $this->sharedRide();
        $joiner = $ride->shared_with;

        foreach ([5, 4] as $rating) {
            RideReview::query()->create([
                'ride_request_id' => $ride->getKey(),
                'given_by' => $this->rideDriver()->id,
                'received_by' => $ride->customer_id,
                'review_for' => CUSTOMER,
                'rating' => $rating,
            ]);
        }

        RideReview::query()->create([
            'ride_request_id' => $joiner->getKey(),
            'given_by' => $this->rideDriver()->id,
            'received_by' => $joiner->customer_id,
            'review_for' => CUSTOMER,
            'rating' => 3,
        ]);

        $payload = $this->payload($ride->fresh());

        $this->assertSame(4.5, $this->leg($payload, carrier: true)['customer']['avg_rating']);
        $this->assertSame(2, $this->leg($payload, carrier: true)['customer']['rating_count']);
        $this->assertSame(3.0, $this->leg($payload, carrier: false)['customer']['avg_rating'],
            'the joining passenger must not inherit the carrier passenger\'s rating');
        $this->assertSame(1, $this->leg($payload, carrier: false)['customer']['rating_count']);
    }

    public function test_the_leg_timestamps_are_utc_in_the_same_form_as_created_at(): void
    {
        $payload = $this->payload($this->sharedRide());
        $leg = $this->leg($payload, carrier: true);

        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/',
            $leg['ongoing_at'],
            'the status stamps left as business-timezone wall clock beside an ISO-8601 created_at',
        );
        $this->assertNull($leg['completed_at'], 'an unset stamp stays null rather than becoming an epoch');
    }

    public function test_idle_minutes_reach_every_passenger_on_board(): void
    {
        $ride = $this->sharedRide();

        foreach ($ride->fresh()->sharedRides as $leg) {
            $leg->forceFill(['current_status' => ONGOING, 'ongoing_at' => now(), 'idle_time' => 0])->save();
        }

        $this->assertSame(2, app(RideRequestService::class)
            ->addIdleTime($ride->fresh()->load('sharedRides'), 4.0));

        foreach ($ride->fresh()->sharedRides as $leg) {
            $this->assertSame(4.0, (float) $leg->idle_time,
                'one vehicle stands still with everybody in it, so each passenger on board carries the minutes');
        }
    }

    public function test_idle_minutes_are_refused_while_the_car_stands_at_a_pickup(): void
    {
        $ride = $this->sharedRide();
        $ride->forceFill(['current_status' => ONGOING, 'ongoing_at' => now()->subMinutes(30),
            'driver_arrives_at' => now()->subMinutes(32), 'idle_time' => 0])->save();
        $ride->shared_with->forceFill(['current_status' => ACCEPTED, 'ongoing_at' => null,
            'driver_arrives_at' => now()->subMinutes(15), 'idle_time' => 0])->save();

        $service = app(RideRequestService::class);

        $this->assertTrue($service->waitingAtPickup($ride->fresh()->load('sharedRides')),
            'the driver has reported arrival for the second passenger and is standing at their gate');

        $credited = $service->addIdleTime($ride->fresh()->load('sharedRides'), 15.0);

        $this->assertSame(1, $credited);
        $this->assertSame(15.0, (float) $ride->fresh()->idle_time,
            'nothing stops the accumulation on its own, so the endpoint must consult waitingAtPickup '
            .'first or the passenger already on board pays for the other one being late');
    }

    public function test_idle_minutes_resume_once_everyone_is_on_board(): void
    {
        $ride = $this->sharedRide();

        foreach ($ride->fresh()->sharedRides as $leg) {
            $leg->forceFill(['current_status' => ONGOING, 'ongoing_at' => now()->subMinutes(20),
                'driver_arrives_at' => now()->subMinutes(22), 'idle_time' => 0])->save();
        }

        $service = app(RideRequestService::class);
        $ride = $ride->fresh()->load('sharedRides');

        $this->assertFalse($service->waitingAtPickup($ride),
            'nobody is left at a kerb, so a stopped car is ordinary traffic');
        $this->assertSame(2, $service->addIdleTime($ride, 15.0));
    }

    public function test_idle_minutes_skip_a_passenger_not_yet_picked_up(): void
    {
        $ride = $this->sharedRide();
        $ride->forceFill(['current_status' => ONGOING, 'ongoing_at' => now(), 'idle_time' => 0])->save();
        $ride->shared_with->forceFill(['current_status' => ACCEPTED, 'ongoing_at' => null, 'idle_time' => 0])->save();

        $this->assertSame(1, app(RideRequestService::class)
            ->addIdleTime($ride->fresh()->load('sharedRides'), 4.0));

        $this->assertSame(4.0, (float) $ride->fresh()->idle_time);
        $this->assertSame(0.0, (float) $ride->shared_with->fresh()->idle_time,
            'a passenger still waiting at the kerb is not in the car that is standing still');
    }
}
