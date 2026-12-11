<?php

namespace Tests\Feature;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\Rider;
use Modules\RideShare\Entities\RiderDetail;
use Modules\RideShare\Entities\UserLastLocation;
use Modules\RideShare\Entities\UserLevel;
use Modules\RideShare\Services\User\DriverDetailService;
use Modules\RideShare\Services\User\DriverLevelService;
use Modules\RideShare\Services\User\DriverService;
use Modules\RideShare\Services\User\UserLastLocationService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Pins the UserManagement services after the repository teardown.
 *
 * The important one is nearestAvailableDrivers(): the matching query the whole module turns
 * on, and the place where the two rival repository trees had drifted apart. It is also where a
 * long-standing defect lives — see the test that pins it.
 */
class RideShareUserServiceTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function aDriver(): Rider
    {
        $driver = Rider::query()->where('type', 'zone_wise')->first();

        if (! $driver) {
            $this->markTestSkipped('need a zone_wise driver');
        }

        return $driver;
    }

    // ---------- drivers ----------

    public function test_approved_returns_only_approved_and_active_drivers(): void
    {
        $driver = $this->aDriver();
        $original = [$driver->application_status, $driver->status];

        $driver->forceFill(['application_status' => 'approved', 'status' => 1])->save();
        $this->assertContains($driver->id, app(DriverService::class)->approved()->pluck('id')->all());

        $driver->forceFill(['status' => 0])->save();
        $this->assertNotContains($driver->id, app(DriverService::class)->approved()->pluck('id')->all());

        $driver->forceFill(['application_status' => 'denied', 'status' => 1])->save();
        $this->assertNotContains($driver->id, app(DriverService::class)->approved()->pluck('id')->all());

        $driver->forceFill(['application_status' => $original[0], 'status' => $original[1]])->save();
    }

    public function test_approved_with_ids_intersects_rather_than_replaces(): void
    {
        $driver = $this->aDriver();
        $driver->forceFill(['application_status' => 'approved', 'status' => 1])->save();

        $service = app(DriverService::class);

        $this->assertContains($driver->id, $service->approvedWithIds([$driver->id])->pluck('id')->all());
        $this->assertCount(0, $service->approvedWithIds([])->all(), 'an empty id list matches nothing');
    }

    public function test_the_fleet_map_search_covers_name_and_phone(): void
    {
        $driver = $this->aDriver();
        $service = app(DriverService::class);

        $byName = $service->forFleetMap([], $driver->f_name)->pluck('id')->all();
        $this->assertContains($driver->id, $byName);

        $byPhone = $service->forFleetMap([], $driver->phone)->pluck('id')->all();
        $this->assertContains($driver->id, $byPhone);

        $this->assertNotContains($driver->id, $service->forFleetMap([], 'zzz-no-such-driver')->pluck('id')->all());
    }

    /** The alert pass narrows to a set of ids while keeping the other filters. */
    public function test_the_fleet_map_can_be_narrowed_to_a_set_of_ids(): void
    {
        $driver = $this->aDriver();

        $ids = app(DriverService::class)->forFleetMap([], null, [], [], [$driver->id])->pluck('id')->all();

        $this->assertSame([$driver->id], $ids);
    }

    // ---------- driver detail ----------

    /**
     * Detail rows are keyed on `user_id`, not on the detail row's own primary key.
     *
     * The code this replaced used `update(id: $user->id)`, which ran `find()` against
     * `rider_details.id`. Those ids do not match the driver ids, so the write silently hit the
     * wrong row or none at all. The method that carried it — a push-notification helper holding
     * the only `on_trip` write in the module — turned out to have no callers and was removed,
     * so nothing sets `on_trip` today and nothing did before either. This pins the keying on the
     * survivor, which every remaining caller goes through.
     */
    public function test_a_detail_write_keys_on_the_driver_not_the_detail_row(): void
    {
        $detail = RiderDetail::query()->first();

        if (! $detail) {
            $this->markTestSkipped('need a rider_details row');
        }

        $this->assertNotEquals($detail->id, $detail->user_id,
            'this test is only meaningful while the two ids differ');

        $original = $detail->availability_status;

        app(DriverDetailService::class)->updateForDriver($detail->user_id, ['availability_status' => 'on_trip']);
        $this->assertSame('on_trip', $detail->fresh()->availability_status);

        app(DriverDetailService::class)->updateForDriver($detail->user_id, ['availability_status' => $original ?? 'available']);
    }

    public function test_a_driver_detail_is_found_by_driver_id(): void
    {
        $detail = RiderDetail::query()->first();

        if (! $detail) {
            $this->markTestSkipped('need a rider_details row');
        }

        $this->assertSame($detail->id, app(DriverDetailService::class)->forDriver($detail->user_id)?->id);
        $this->assertNull(app(DriverDetailService::class)->forDriver(99999999));
    }

    public function test_a_driver_detail_can_be_required_to_be_in_a_state(): void
    {
        $detail = RiderDetail::query()->first();

        if (! $detail) {
            $this->markTestSkipped('need a rider_details row');
        }

        $service = app(DriverDetailService::class);
        RiderDetail::query()->where('user_id', $detail->user_id)->update(['availability_status' => 'available']);

        $this->assertNotNull($service->forDriverInStates($detail->user_id, ['available', 'on_trip']));
        $this->assertNull($service->forDriverInStates($detail->user_id, ['unavailable']));
    }

    // ---------- driver levels ----------

    public function test_the_first_level_is_the_driver_sequence_one(): void
    {
        $level = app(DriverLevelService::class)->firstLevel();

        if ($level === null) {
            $this->markTestSkipped('no driver levels configured');
        }

        $this->assertSame(1, (int) $level->sequence);
        $this->assertSame(DRIVER, $level->user_type);
    }

    public function test_the_next_level_is_the_lowest_one_above_the_current(): void
    {
        $service = app(DriverLevelService::class);

        if (UserLevel::where('user_type', DRIVER)->count() < 2) {
            $this->markTestSkipped('need two driver levels');
        }

        $next = $service->nextLevelAfter(1);

        $this->assertNotNull($next);
        $this->assertGreaterThan(1, (int) $next->sequence);
        $this->assertSame(
            (int) UserLevel::where('user_type', DRIVER)->where('sequence', '>', 1)->where('is_active', 1)->min('sequence'),
            (int) $next->sequence,
            'it must be the LOWEST level above the current, not any of them'
        );
    }

    // ---------- last locations / driver matching ----------

    public function test_a_last_location_is_found_by_user_and_optionally_type(): void
    {
        $location = $this->driverLocation();

        $service = app(UserLastLocationService::class);

        $this->assertSame($location->id, $service->forUser($location->user_id, $location->type)?->id);
        $this->assertNull($service->forUser($location->user_id, 'no-such-type'));
    }

    /**
     * Pins a KNOWN DEFECT in the driver-matching query.
     *
     * The clause meant to require an active vehicle is
     * `whereHas('driver.rider_vehicle', fn ($q) => $q->where('status', true))`. `rider_vehicles`
     * has no `status` column, so inside that correlated subquery MySQL resolves the unqualified
     * name to `delivery_men`.`status` from the enclosing scope — the clause re-tests the DRIVER
     * and never looks at the vehicle. A driver whose vehicle is switched off still matches.
     *
     * The column it should read is `is_active`, and the copy of this query in the other
     * repository tree had it right. Preserved rather than fixed because narrowing who gets
     * offered trips is a dispatch change to make deliberately.
     */
    public function test_an_inactive_vehicle_still_matches_for_dispatch(): void
    {
        $sql = UserLastLocation::query()
            ->whereHas('driver.rider_vehicle', fn ($query) => $query->where('status', true))
            ->toSql();

        $this->assertStringContainsString('rider_vehicles', $sql);
        $this->assertStringContainsString('`status` = ?', $sql,
            'the vehicle clause still filters on an unqualified `status`, which resolves to '
            .'delivery_men.status rather than a column on rider_vehicles');

        $this->assertNotContains('status', DB::getSchemaBuilder()->getColumnListing('rider_vehicles'),
            'rider_vehicles.status now exists — the matching query can be re-checked, and the '
            .'clause probably wants is_active.');
    }

    public function test_nearest_available_drivers_runs_and_orders_by_distance(): void
    {
        $this->driverLocation();
        $zoneId = $this->rideFareZoneId();

        $drivers = app(UserLastLocationService::class)->nearestAvailableDrivers([
            'latitude' => 23.8, 'longitude' => 90.4, 'zone_ids' => [$zoneId], 'radius' => 500,
        ]);

        $this->assertInstanceOf(Collection::class, $drivers);

        $distances = $drivers->pluck('distance')->all();
        $sorted = $distances;
        sort($sorted);
        $this->assertSame($sorted, $distances, 'nearest first');
    }
}
