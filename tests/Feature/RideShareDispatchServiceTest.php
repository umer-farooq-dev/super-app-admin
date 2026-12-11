<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideRequestDriver;
use Modules\RideShare\Services\Ride\RideRequestDriverService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Pins the dispatch table after three tables were merged into `ride_request_drivers`.
 *
 * The old schema carried state in *which table a row was in*, and deleted the row on every
 * transition. One table with a `state` column silently widened three queries that used to be
 * narrow by construction, and nothing caught it — these paths had no coverage at all. Each test
 * below fails against one of those three mistakes.
 *
 * `ride_request_drivers` starts empty, so everything here seeds its own rows.
 */
class RideShareDispatchServiceTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function service(): RideRequestDriverService
    {
        return app(RideRequestDriverService::class);
    }

    private ?RideRequest $fixtureTrip = null;

    private function trip(): RideRequest
    {
        return $this->fixtureTrip ??= $this->makeRide(['current_status' => 'pending', 'driver_id' => null]);
    }

    /** Real ride drivers: `Rider` is scoped to `is_ride = 1`, so a delivery-only row resolves to null. */
    private function drivers(int $count = 3): array
    {
        $ids = RideRequest::query()->getConnection()->table('delivery_men')
            ->where('is_ride', 1)->orderBy('id')->limit($count)->pluck('id')->all();

        if (count($ids) < $count) {
            $this->markTestSkipped("need $count ride drivers");
        }

        return $ids;
    }

    private function offer(int|string $tripId, array $driverIds): void
    {
        $this->service()->recordOffers(
            array_map(fn ($id) => ['ride_request_id' => $tripId, 'user_id' => $id], $driverIds)
        );
    }

    public function test_offering_the_same_driver_twice_does_not_duplicate_the_row(): void
    {
        $trip = $this->trip();
        [$a, $b] = $this->drivers(2);

        $this->offer($trip->id, [$a, $b]);
        $this->offer($trip->id, [$a, $b]);

        $this->assertSame(2, RideRequestDriver::where('ride_request_id', $trip->id)->count());
        $this->assertSame(2, $this->service()->audienceFor($trip->id)->count());
    }

    public function test_a_driver_who_rejected_is_not_pushed_to_again(): void
    {
        $trip = $this->trip();
        [$a, $b, $c] = $this->drivers();
        $this->offer($trip->id, [$a, $b, $c]);

        $this->service()->markState($trip->id, $a, RideRequestDriver::REJECTED);

        $this->assertSame(2, $this->service()->allFor($trip->id)->count(),
            'allFor feeds the push notifications and must only see live offers');
        $this->assertSame(2, $this->service()->audienceFor($trip->id)->count());
    }

    public function test_a_redispatch_does_not_erase_a_rejection(): void
    {
        $trip = $this->trip();
        [$a, $b] = $this->drivers(2);
        $this->offer($trip->id, [$a, $b]);
        $this->service()->markState($trip->id, $a, RideRequestDriver::REJECTED);

        // nearestAvailableDrivers() filters on location and availability, not on rejection,
        // so a re-dispatch reaches this driver again.
        $this->offer($trip->id, [$a, $b]);

        $this->assertSame(
            RideRequestDriver::REJECTED,
            RideRequestDriver::where('ride_request_id', $trip->id)->where('driver_id', $a)->value('state'),
            'a re-offer must not overwrite a terminal state'
        );
        $this->assertSame(1, $this->service()->allFor($trip->id)->count());
    }

    public function test_a_rejection_hides_the_trip_from_that_driver(): void
    {
        $trip = $this->trip();
        [$a] = $this->drivers(1);
        $this->offer($trip->id, [$a]);
        $this->service()->markState($trip->id, $a, RideRequestDriver::REJECTED);

        $this->assertFalse(
            RideRequest::where('id', $trip->id)
                ->whereDoesntHave('ignoredRequests', fn ($query) => $query->where('driver_id', $a))
                ->exists(),
            'the dispatch list filter matches on driver_id, not user_id'
        );
    }

    public function test_rejecting_keeps_one_row_rather_than_deleting_and_reinserting(): void
    {
        $trip = $this->trip();
        [$a] = $this->drivers(1);
        $this->offer($trip->id, [$a]);
        $before = RideRequestDriver::where('ride_request_id', $trip->id)->where('driver_id', $a)->value('id');

        $this->service()->markState($trip->id, $a, RideRequestDriver::REJECTED);

        $this->assertSame($before, RideRequestDriver::where('ride_request_id', $trip->id)
            ->where('driver_id', $a)->value('id'));
    }

    public function test_accepting_closes_every_other_offer_and_keeps_the_history(): void
    {
        $trip = $this->trip();
        [$a, $b, $c] = $this->drivers();
        $this->offer($trip->id, [$a, $b, $c]);

        $this->service()->markState($trip->id, $a, RideRequestDriver::ACCEPTED);
        $losing = $this->service()->audienceFor($trip->id, [$a]);
        $this->service()->closeOpenOffers($trip->id);

        $this->assertSame(2, $losing->count(), 'the losing drivers are told before their offer is closed');
        $this->assertNotNull($losing->first()->user, 'the event broadcasts on this relation');
        $this->assertSame(0, $this->service()->audienceFor($trip->id)->count(), 'no offer is left open');
        $this->assertSame(RideRequestDriver::ACCEPTED, RideRequestDriver::where('ride_request_id', $trip->id)
            ->where('driver_id', $a)->value('state'));
        $this->assertSame(3, RideRequestDriver::where('ride_request_id', $trip->id)->count(),
            'the dispatch history survives the trip being taken');
    }

    /**
     * Why the winner has to be marked before the offers are closed.
     *
     * `closeOpenOffers()` sweeps every row still in `offered`. A driver who has been given the
     * trip but not yet marked is one of them, so the dispatch history ends up saying they
     * ignored the trip they are currently driving. The customer-side accept had this order
     * wrong; both accept paths now mark first.
     */
    public function test_closing_offers_without_marking_the_winner_records_them_as_ignored(): void
    {
        $trip = $this->trip();
        [$a, $b] = $this->drivers(2);
        $this->offer($trip->id, [$a, $b]);

        $this->service()->closeOpenOffers($trip->id);

        $this->assertSame(
            RideRequestDriver::IGNORED,
            RideRequestDriver::where('ride_request_id', $trip->id)->where('driver_id', $a)->value('state'),
            'an unmarked winner is swept up with the losers'
        );
    }

    /**
     * The losers on a bidding trip sit in `bid`, not `offered`.
     *
     * The customer-side accept used to notify only the drivers holding an open offer, so a driver
     * who actually bid had their bid withdrawn without ever being told the trip had gone — less
     * than a driver who ignored it got. The audience now covers both states.
     */
    public function test_the_losing_audience_covers_bidders_as_well_as_offers(): void
    {
        $trip = $this->trip();
        [$winner, $offered, $bidder] = $this->drivers(3);
        $this->offer($trip->id, [$winner, $offered, $bidder]);
        $this->service()->place([
            'ride_request_id' => $trip->id, 'driver_id' => $bidder, 'bid_fare' => 100,
        ]);

        $this->service()->markState($trip->id, $winner, RideRequestDriver::ACCEPTED);

        $audience = $this->service()->allFor(
            tripId: $trip->id,
            exceptUserIds: [$winner],
            states: [RideRequestDriver::OFFERED, RideRequestDriver::BID]
        )->pluck('driver_id')->all();

        sort($audience);
        $expected = [$offered, $bidder];
        sort($expected);

        $this->assertSame($expected, $audience, 'the driver who bid is told too');
        $this->assertNotContains($winner, $audience, 'the winner is never told they lost');
    }

    public function test_a_bid_is_visible_until_it_is_withdrawn(): void
    {
        $trip = $this->trip();
        [$a] = $this->drivers(1);
        $this->offer($trip->id, [$a]);

        $this->service()->place([
            'ride_request_id' => $trip->id,
            'driver_id' => $a,
            'customer_id' => $trip->customer_id,
            'bid_fare' => 123.45,
        ]);

        $this->assertSame(1, $this->service()->liveBidsFor($trip->id)->count());
        $this->assertSame(1, $trip->fare_biddings()->count());
        $this->assertSame('123.45', $this->service()->bidBy($trip->id, $a, ignored: 0)?->bid_fare);

        $this->service()->withdraw($trip->id, $a);

        $this->assertSame(0, $this->service()->liveBidsFor($trip->id)->count());
        $this->assertNotNull($this->service()->bidBy($trip->id, $a), 'the driver still sees they bid');
        $this->assertSame('123.45', RideRequestDriver::where('ride_request_id', $trip->id)
            ->where('driver_id', $a)->value('bid_fare'), 'the fare survives the withdrawal');
    }
}
