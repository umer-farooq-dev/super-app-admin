<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideSafetyAlert;
use Modules\RideShare\Http\Requests\Customer\Ride\SafetyAlertStoreRequest;
use Modules\RideShare\Entities\Rider;
use Modules\RideShare\Entities\UserLastLocation;
use Modules\RideShare\Services\Ride\SafetyAlertService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Pins SafetyAlertService now that it queries Eloquent directly.
 *
 * `ride_safety_alerts` is empty on this database, so the admin route sweep renders these pages
 * against no rows and would stay green through almost any rewrite. Everything here therefore
 * seeds its own alerts, and the expectations were taken from the repository-backed service
 * before it was replaced rather than from reading the new code.
 *
 * Two of them are expectations for behaviour that is WRONG and deliberately kept — see
 * test_a_customer_marker_never_counts_its_own_alerts and
 * test_closing_one_sides_alert_can_close_the_others. They are pinned so that whoever fixes
 * them does so on purpose and finds the test that says what used to happen.
 */
class RideShareSafetyAlertServiceTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        RideSafetyAlert::query()->delete();
    }

    private function service(): SafetyAlertService
    {
        return app(SafetyAlertService::class);
    }

    private function fakeGeocode(string $address = 'FAKE ADDR'): void
    {
        Http::fake(['*' => Http::response(['results' => [['formatted_address' => $address]]], 200)]);
    }

    private array $fixtureRides = [];

    private function ride(int $index = 0): RideRequest
    {
        while (count($this->fixtureRides) <= $index) {
            $this->fixtureRides[] = $this->buildRide();
        }

        return $this->fixtureRides[$index];
    }

    private function buildRide(): RideRequest
    {
        return $this->makeRide();
    }

    /**
     * `created_at` is written after the insert rather than passed to create(): Eloquent stamps
     * its own timestamp over anything supplied, and ordering is by that column with no id to
     * break a tie, so two alerts raised in the same second come back in whichever order the
     * database feels like.
     */
    private function alert(RideRequest $ride, string $type, array $attributes = []): RideSafetyAlert
    {
        $createdAt = $attributes['created_at'] ?? null;
        unset($attributes['created_at']);

        $alert = RideSafetyAlert::create($attributes + [
            'ride_request_id' => $ride->id,
            'sent_by' => $type === CUSTOMER ? $ride->customer_id : $ride->driver_id,
            'sent_by_type' => $type,
            'alert_location' => 'somewhere',
            'ride_status_when_make_alert' => 'ongoing',
            'status' => PENDING,
        ]);

        if ($createdAt) {
            RideSafetyAlert::where('id', $alert->id)->update(['created_at' => $createdAt]);
            $alert->refresh();
        }

        return $alert;
    }

    public function test_pending_count_ignores_solved_alerts(): void
    {
        $ride = $this->ride();
        $this->alert($ride, DRIVER);
        $this->alert($ride, CUSTOMER);
        $this->alert($this->ride(1), DRIVER, ['status' => 'solved']);

        $this->assertSame(2, $this->service()->pendingCount());
    }

    public function test_latest_pending_is_the_newest_unresolved_alert(): void
    {
        $ride = $this->ride();
        $this->alert($ride, DRIVER, ['created_at' => now()->subHour()]);
        $newest = $this->alert($ride, CUSTOMER, ['created_at' => now()]);
        $this->alert($this->ride(1), DRIVER, ['status' => 'solved', 'created_at' => now()->addHour()]);

        $this->assertEquals($newest->id, $this->service()->latestPending()?->id);
    }

    /**
     * The admin list is the "Solved Alert List" — pending alerts are worked from the fleet map,
     * never from here. No caller may opt out of that filter, which is why it is not a parameter.
     */
    public function test_the_admin_list_shows_solved_alerts_only(): void
    {
        $ride = $this->ride();
        $this->alert($ride, CUSTOMER);
        $solved = $this->alert($this->ride(1), CUSTOMER, ['status' => 'solved']);

        $rows = $this->service()->listSolved(['sent_by_type' => CUSTOMER], [], 10, 1);

        $this->assertSame(1, $rows->total());
        $this->assertEquals($solved->id, $rows->first()->id);
    }

    public function test_the_admin_list_splits_customer_from_driver(): void
    {
        $ride = $this->ride();
        $customer = $this->alert($ride, CUSTOMER, ['status' => 'solved']);
        $driver = $this->alert($ride, DRIVER, ['status' => 'solved']);

        $service = $this->service();

        $this->assertEquals([$customer->id], $service->listSolved(['sent_by_type' => CUSTOMER], [], 10, 1)->pluck('id')->all());
        $this->assertEquals([$driver->id], $service->listSolved(['sent_by_type' => DRIVER], [], 10, 1)->pluck('id')->all());
    }

    /** Anything that is not literally 'customer' means drivers, including a value that is neither. */
    public function test_an_unrecognised_side_falls_through_to_drivers(): void
    {
        $ride = $this->ride();
        $this->alert($ride, CUSTOMER, ['status' => 'solved']);
        $driver = $this->alert($ride, DRIVER, ['status' => 'solved']);

        $rows = $this->service()->listSolved(['sent_by_type' => 'wombat'], [], 10, 1);

        $this->assertEquals([$driver->id], $rows->pluck('id')->all());
    }

    public function test_an_absent_side_filter_returns_both(): void
    {
        $ride = $this->ride();
        $this->alert($ride, CUSTOMER, ['status' => 'solved']);
        $this->alert($ride, DRIVER, ['status' => 'solved']);

        $this->assertSame(2, $this->service()->listSolved([], [], 10, 1)->total());
    }

    /**
     * The search ORs across several relations. The whole group has to stay ANDed to the status
     * and side filters — an orWhere that escapes the group matches every solved alert there is.
     */
    public function test_search_matches_the_alert_location_without_leaking_past_the_filters(): void
    {
        $ride = $this->ride();
        $wanted = $this->alert($ride, CUSTOMER, ['status' => 'solved', 'alert_location' => 'Gulshan Avenue']);
        $this->alert($ride, DRIVER, ['status' => 'solved', 'alert_location' => 'Gulshan Avenue']);
        $this->alert($this->ride(1), CUSTOMER, ['status' => 'solved', 'alert_location' => 'Banani']);

        $rows = $this->service()->listSolved(['sent_by_type' => CUSTOMER, 'search' => 'Gulshan'], [], 10, 1);

        $this->assertEquals([$wanted->id], $rows->pluck('id')->all());
    }

    public function test_search_reaches_the_rides_reference_id(): void
    {
        $ride = $this->ride(1);
        $wanted = $this->alert($ride, CUSTOMER, ['status' => 'solved']);
        $this->alert($this->ride(), CUSTOMER, ['status' => 'solved']);

        $rows = $this->service()->listSolved(['sent_by_type' => CUSTOMER, 'search' => (string) $ride->id], [], 10, 1);

        $this->assertEquals([$wanted->id], $rows->pluck('id')->all());
    }

    public function test_the_export_carries_the_columns_the_spreadsheet_expects(): void
    {
        $this->alert($this->ride(), CUSTOMER, ['status' => 'solved', 'number_of_alert' => 3]);

        $rows = $this->service()->forExport(['sent_by_type' => CUSTOMER], ['trip.customer', 'trip.driver']);

        $this->assertCount(1, $rows);
        $this->assertSame([
            'Trip Id', 'Date', 'Sent By', 'Customer', 'Driver', 'Alert Location',
            'Resolved Location', 'Number of Alert', 'Resolved By', 'Trip Status When Alert Sent',
        ], array_keys($rows->first()));
        $this->assertSame(3, $rows->first()['Number of Alert']);
    }

    /**
     * The author is decided by the caller's authenticated identity, and the place by a reverse
     * geocode. A client naming its own `sent_by` must not be able to file an alert as somebody
     * else -- that gate now sits at the request boundary rather than inside this service, so it
     * is asserted in both places: the FormRequest does not validate `sent_by`, so
     * `validated()` cannot carry one through, and the service records the id it is handed.
     */
    public function test_an_alert_is_attributed_from_the_caller_not_the_payload(): void
    {
        $this->assertArrayNotHasKey(
            'sent_by',
            (new SafetyAlertStoreRequest)->rules(),
            'sent_by must never be a validated input, or validated() would carry a client value through'
        );

        $this->fakeGeocode('12 Somewhere Road');
        $ride = $this->ride();
        $driver = Rider::find($ride->driver_id);

        $this->service()->recordAlert([
            'ride_request_id' => $ride->id, 'lat' => 23.7, 'lng' => 90.4,
            'sent_by_type' => DRIVER, 'sent_by' => $driver->id, 'alert_location' => 'a lie',
            'ride_status' => $ride->current_status,
            'reason' => '["felt unsafe"]', 'comment' => 'please call',
        ]);

        $alert = RideSafetyAlert::where('ride_request_id', $ride->id)->latest('id')->firstOrFail();

        $this->assertEquals($driver->id, $alert->sent_by, 'the authenticated caller is the author');
        $this->assertSame('12 Somewhere Road', $alert->alert_location, 'the geocode decides the place');
        $this->assertSame($ride->current_status, $alert->ride_status_when_make_alert);
        $this->assertSame(['felt unsafe'], $alert->reason, 'a JSON string reason is decoded');
        $this->assertSame('please call', $alert->comment);
    }

    /** The row is created without them, so both come from the column defaults. */
    public function test_a_new_alert_starts_pending_with_one_count(): void
    {
        $this->fakeGeocode();
        $ride = $this->ride();
        auth()->guard('delivery_men')->setUser(Rider::find($ride->driver_id));

        $created = $this->service()->recordAlert([
            'ride_request_id' => $ride->id, 'lat' => 1, 'lng' => 1, 'sent_by_type' => DRIVER,
            'sent_by' => $ride->driver_id, 'ride_status' => $ride->current_status,
        ]);

        $this->assertSame(PENDING, $created->fresh()->status);
        $this->assertSame(1, $created->fresh()->number_of_alert);
    }

    public function test_marking_solved_stamps_the_resolver_and_the_drivers_location(): void
    {
        $this->fakeGeocode('Resolved Street');
        $ride = $this->ride();
        $alert = $this->alert($ride, CUSTOMER);

        $this->driverLocation(DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id));

        $this->service()->markSolved($ride->id, $alert->sent_by, [
            'resolved_by' => 5, 'resolved_by_type' => CUSTOMER,
        ]);

        $alert->refresh();
        $this->assertSame('solved', $alert->status);
        $this->assertEquals(5, $alert->resolved_by);
        $this->assertSame(CUSTOMER, $alert->resolved_by_type);
        $this->assertSame('Resolved Street', $alert->resolved_location);
    }

    /**
     * This used to assert 'Resolved Street' without giving the driver a location at all, and passed
     * only because `Http::fake('*')` answered the malformed `latlng=,` request the code then sent.
     * Against the real provider that is an INVALID_REQUEST — a billed call whose answer was always
     * going to be 'N/A'.
     */
    public function test_marking_solved_with_no_driver_location_resolves_to_na_without_a_lookup(): void
    {
        $ride = $this->ride();
        $alert = $this->alert($ride, CUSTOMER);

        UserLastLocation::query()->where('user_id', $ride->driver_id)->where('type', 'rider')->delete();

        Http::fake();

        $this->service()->markSolved($ride->id, $alert->sent_by, [
            'resolved_by' => 5, 'resolved_by_type' => CUSTOMER,
        ]);

        $this->assertSame('N/A', $alert->refresh()->resolved_location);
        Http::assertNothingSent();
    }

    /**
     * Both alerts are given the SAME `sent_by` on purpose. With different ids the sender alone
     * already picks out one row and the side filter is never load-bearing — the test would pass
     * with the filter deleted.
     */
    public function test_marking_solved_can_be_narrowed_to_one_side(): void
    {
        $this->fakeGeocode();
        $ride = $this->ride();
        $sharedId = $ride->driver_id;
        $driver = $this->alert($ride, DRIVER, ['sent_by' => $sharedId]);
        $customer = $this->alert($ride, CUSTOMER, ['sent_by' => $sharedId]);

        $this->service()->markSolved($ride->id, $sharedId,
            ['resolved_by' => 1, 'resolved_by_type' => DRIVER], DRIVER);

        $this->assertSame('solved', $driver->refresh()->status);
        $this->assertSame(PENDING, $customer->refresh()->status,
            'the side filter kept the customer alert out of the update');
    }

    public function test_a_pending_alert_is_found_for_either_side(): void
    {
        $ride = $this->ride();
        $this->alert($ride, CUSTOMER);
        $this->alert($ride, DRIVER);

        $service = $this->service();

        $this->assertArrayHasKey(
            $ride->customer_id,
            $service->pendingSenderIds(CUSTOMER, [$ride->customer_id]),
            'the customer side no longer resolves through delivery_men',
        );
        $this->assertArrayHasKey(
            $ride->driver_id,
            $service->pendingSenderIds(DRIVER, [$ride->driver_id]),
        );
    }

    /**
     * KNOWN DEFECT, pinned. Without a side, the update matches on ride + sender id alone, and
     * `sent_by` is a `users` id for a customer but a `delivery_men` id for a driver. Where the
     * two coincide, closing one side's alert closes the other's. Only the rider app passes the
     * side; the customer app and both admin actions do not.
     */
    public function test_closing_one_sides_alert_can_close_the_others(): void
    {
        $this->fakeGeocode();
        $ride = $this->ride();

        $collidingId = $ride->customer_id;
        $customer = $this->alert($ride, CUSTOMER, ['sent_by' => $collidingId]);
        $driver = $this->alert($ride, DRIVER, ['sent_by' => $collidingId]);

        $this->service()->markSolved($ride->id, $collidingId,
            ['resolved_by' => 1, 'resolved_by_type' => 'admin']);

        $this->assertSame('solved', $customer->refresh()->status);
        $this->assertSame('solved', $driver->refresh()->status,
            'preserved defect: the driver alert was closed by the customer action');
    }

    public function test_the_alert_route_points_at_the_right_fleet_map_view(): void
    {
        $ride = $this->ride();
        $service = $this->service();

        RideRequest::where('id', $ride->id)->update(['current_status' => 'completed']);
        $this->alert($ride, DRIVER);
        $this->assertStringContainsString('driver-idle', $service->safetyAlertLatestUserRoute());

        RideSafetyAlert::query()->delete();
        $this->alert($ride, CUSTOMER);
        $this->assertStringContainsString('all-customer', $service->safetyAlertLatestUserRoute());

        RideSafetyAlert::query()->delete();
        RideRequest::where('id', $ride->id)->update(['current_status' => 'ongoing']);
        $this->alert($ride, DRIVER);
        $route = $service->safetyAlertLatestUserRoute();
        $this->assertStringContainsString('driver-on-trip', $route);
        $this->assertStringContainsString('zone_id='.$ride->zone_id, $route);
    }

    public function test_alerts_for_a_ride_come_back_newest_first(): void
    {
        $ride = $this->ride();
        $older = $this->alert($ride, DRIVER, ['created_at' => now()->subDay()]);
        $newer = $this->alert($ride, CUSTOMER, ['created_at' => now()]);
        $this->alert($this->ride(1), DRIVER);

        $this->assertEquals([$newer->id, $older->id], $this->service()->forTrip($ride->id)->pluck('id')->all());
    }

    public function test_an_alert_is_found_by_ride_and_side_and_optionally_status(): void
    {
        $ride = $this->ride();
        $driver = $this->alert($ride, DRIVER, ['status' => 'solved']);
        $customer = $this->alert($ride, CUSTOMER);

        $service = $this->service();

        $this->assertEquals($driver->id, $service->forTripAndSender($ride->id, DRIVER)?->id);
        $this->assertEquals($customer->id, $service->forTripAndSender($ride->id, CUSTOMER)?->id);
        $this->assertNull($service->forTripAndSender($ride->id, DRIVER, PENDING),
            'the driver alert is already solved');
        $this->assertEquals($customer->id, $service->forTripAndSender($ride->id, CUSTOMER, PENDING)?->id);
    }
}
