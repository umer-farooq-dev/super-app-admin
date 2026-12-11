<?php

namespace Tests\Feature;

use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Services\Zone\ZoneService;
use Tests\TestCase;

/**
 * Pins ZoneService after the repository teardown.
 *
 * Two things here are easy to lose and expensive to lose quietly. The first is `center`: not a
 * column but the centroid of the zone polygon, computed in SQL — the heat map reads it to place
 * its marker, and the 156-line repository this replaced existed almost entirely to add it to
 * every query. The second is the conditional, aliased relation counts the dashboard asks for,
 * which count one relation twice under different filters.
 */
class RideShareZoneServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function service(): ZoneService
    {
        return app(ZoneService::class);
    }

    private function anyZone(): Zone
    {
        $zone = Zone::first();

        if (! $zone) {
            $this->markTestSkipped('no zone to read');
        }

        return $zone;
    }

    /**
     * Every read must carry the computed centre.
     *
     * DashboardController reads `$zone->center` and parses it as WKT ("POINT(lng lat)"). A read
     * that forgets the selectRaw hands it null and the heat map centres on the equator.
     */
    public function test_every_read_carries_the_computed_centre(): void
    {
        $id = $this->anyZone()->id;
        $service = $this->service();

        foreach ([
            'all' => $service->all()->firstWhere('id', $id),
            'find' => $service->find($id),
            'active' => $service->active()->firstWhere('id', $id),
            'byIds' => $service->byIds([$id])->first(),
            'withRelations' => $service->withRelations([])->firstWhere('id', $id),
            'listForAdmin' => $service->listForAdmin()->firstWhere('id', $id),
        ] as $method => $zone) {
            if ($zone === null) {
                continue;
            }

            $this->assertNotNull($zone->center, "$method() must select the centroid");
            $this->assertStringStartsWith('POINT(', $zone->center, "$method() centre must be WKT");
        }
    }

    public function test_active_excludes_switched_off_zones(): void
    {
        $zone = $this->anyZone();
        $original = $zone->status;

        $zone->forceFill(['status' => 0])->save();
        $this->assertNotContains($zone->id, $this->service()->active()->pluck('id')->all());

        $zone->forceFill(['status' => 1])->save();
        $this->assertContains($zone->id, $this->service()->active()->pluck('id')->all());

        $zone->forceFill(['status' => $original])->save();
    }

    public function test_by_ids_returns_only_what_was_asked_for(): void
    {
        $id = $this->anyZone()->id;

        $this->assertSame([$id], $this->service()->byIds([$id])->pluck('id')->all());
        $this->assertCount(0, $this->service()->byIds([])->all(), 'an empty list matches nothing');
    }

    /**
     * The dashboard counts one relation twice, aliased and filtered.
     *
     * `['tripRequest as ride_request' => [['type','=',...]]]` has to survive as both an alias
     * and a constraint; dropping either gives every zone the same number.
     */
    public function test_relation_counts_keep_their_alias_and_their_filter(): void
    {
        $zones = $this->service()->listForAdmin([], [
            'tripRequest as ride_request' => [['type', '=', 'ride_request']],
            'tripRequest as parcel_request' => [['type', '=', 'parcel']],
        ]);

        $this->assertNotEmpty($zones, 'need at least one zone');

        $zone = $zones->first();
        $this->assertNotNull($zone->ride_request, 'the aliased count must be present');
        $this->assertNotNull($zone->parcel_request);

        $expected = DB::table('ride_requests')
            ->where('zone_id', $zone->id)->where('type', 'ride_request')->whereNull('deleted_at')->count();

        $this->assertEquals($expected, $zone->ride_request, 'the filter must be applied to the count');
    }

    /** A count with no conditions still works, and is the shape the fare screen uses. */
    public function test_an_unconditional_relation_count_still_works(): void
    {
        $zones = $this->service()->listForAdmin([], ['drivers' => []]);

        $this->assertNotEmpty($zones);
        $this->assertNotNull($zones->first()->drivers_count);
    }

    public function test_the_admin_list_filters_on_status_and_search(): void
    {
        $zone = $this->anyZone();

        $ids = $this->service()->listForAdmin(['search' => (string) $zone->id])->pluck('id')->all();
        $this->assertContains($zone->id, $ids, 'the search matches on id as well as name');

        $all = $this->service()->listForAdmin(['status' => 'all'])->count();
        $this->assertSame(Zone::count(), $all, "'all' must not narrow anything");
    }

    /**
     * containing() hands back the query, not the rows.
     *
     * Every caller narrows it further — by status, or to one zone id — before taking a match,
     * because zones can overlap.
     */
    public function test_containing_returns_a_query_the_caller_can_narrow(): void
    {
        $query = $this->service()->containing(new Point(0, 0));

        $this->assertInstanceOf(Builder::class, $query);
        $this->assertNull($query->where('id', -1)->first(),
            'containing() must hand back a query the caller can still narrow, not rows');
    }

    /**
     * Pins a KNOWN DEFECT: the per-zone extra fare has no columns to write to.
     *
     * BusinessInfoController switches the all-zone extra fare off by updating these three
     * columns, and none of them exists — the migration never came across with the module, so
     * that admin action raises "Unknown column 'extra_fare_status'". Asserted against the
     * schema rather than by triggering the error, so the test says what is wrong rather than
     * merely that something throws. When the migration lands, this fails and the caller can be
     * re-checked.
     */
    public function test_the_per_zone_extra_fare_columns_are_still_missing(): void
    {
        $columns = DB::getSchemaBuilder()->getColumnListing('zones');

        foreach (['extra_fare_status', 'extra_fare_fee', 'extra_fare_reason'] as $column) {
            $this->assertNotContains($column, $columns,
                "zones.$column now exists — ZoneService::setExtraFareFor and its caller in "
                .'BusinessInfoController can be verified again.');
        }
    }
}
