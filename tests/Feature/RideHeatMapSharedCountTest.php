<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\SharedRideMatchService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * The heat map's per-zone tallies.
 *
 * A shared ride is two `ride_requests` rows, so it has to be counted once and not once per
 * passenger — the same rule the ride list and the sidebar badge follow.
 */
class RideHeatMapSharedCountTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function corridor(float $from, float $to): string
    {
        $points = [];

        for ($i = 0; $i <= 20; $i++) {
            $points[] = [$from + ($to - $from) * $i / 20, 90.40];
        }

        return Polyline::encode($points);
    }

    private function sharedRide(): RideRequest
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

        $carrier = $this->ride([
            'current_status' => ONGOING,
            'is_shareable' => 1,
            'ongoing_at' => now(),
            'encoded_polyline' => $this->corridor(23.75, 23.85),
            'pickup_coordinates' => new Point(23.75, 90.40),
            'destination_coordinates' => new Point(23.85, 90.40),
        ]);

        $joiner = $this->ride([
            'customer_id' => $this->anotherCustomer()->id,
            'current_status' => 'pending',
            'is_shareable' => 1,
            'driver_id' => null,
            'ongoing_at' => null,
            'encoded_polyline' => $this->corridor(23.78, 23.84),
            'pickup_coordinates' => new Point(23.78, 90.40),
            'destination_coordinates' => new Point(23.84, 90.40),
        ]);

        $this->assertTrue(app(SharedRideMatchService::class)->pair($carrier, $joiner));

        return $carrier->fresh();
    }

    private function page(string $route = 'admin.ride-share.heat-map'): string
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $response = $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->get(route($route));

        $response->assertOk();

        return $response->getContent();
    }

    private function sharedTotal(): int
    {
        return RideRequest::query()
            ->where('type', RIDE_REQUEST)
            ->whereColumn('shared_ride_id', 'id')
            ->count();
    }

    public function test_the_page_shows_a_shared_tally_beside_the_ride_tally(): void
    {
        $html = $this->page();

        $this->assertStringContainsString(translate('Ride'), $html);
        $this->assertStringContainsString(translate('Shared'), $html);
        $this->assertStringContainsString('badge-soft-info', $html,
            'the counts read as badges like the rest of the panel, not bare text');
    }

    /**
     * The page wears the panel's own furniture.
     *
     * The title and the toolbar were hand-rolled inside the card: a bare `h4` where every other
     * admin page has a `page-header`, a full-size primary button beside a small input, and a date
     * field sized by an inline `style` attribute.
     */
    public function test_the_page_uses_the_standard_header_and_control_sizes(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('page-header-title', $html,
            'the page title is the panel standard, not an h4 inside the card');
        $this->assertStringNotContainsString('page-header-desc', $html,
            'no admin page carries a subtitle - see CLAUDE.md §10i');

        $this->assertStringNotContainsString('style="width: 300px;"', $html,
            'control widths belong in the stylesheet');

        $this->assertSame(2, substr_count($html, 'min-height-40'),
            'the date field and the zone search share one control height');
    }

    public function test_the_overview_reads_as_a_dashboard(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('mdb-kpis', $html,
            'the headline tallies are stat cards, not badges hidden in a list row');
        $this->assertStringContainsString(translate('Busiest zone'), $html);
        $this->assertStringContainsString('hmp-zone__progress', $html,
            'each zone row carries its share-of-demand bar');
        $this->assertStringContainsString('hmp-layer-switch', $html,
            'the map offers the density layer the page is named for');
        $this->assertStringNotContainsString('search-submit', $html,
            'the zone search filters the rendered list, so it posts nothing');
    }

    public function test_both_tabs_share_one_header_and_nav(): void
    {
        foreach (['admin.ride-share.heat-map', 'admin.ride-share.heat-map-compare'] as $route) {
            $html = $this->page($route);

            $this->assertStringContainsString('page-header-title', $html, $route);
            $this->assertStringNotContainsString('page-header-desc', $html, $route);
            $this->assertStringContainsString('overview-button-group hmp-nav', $html,
                $route . ' must render the shared Overview/Compare nav in its page header');
            $this->assertStringContainsString('mdb-kpis', $html,
                $route . ' leads with stat cards, not numbers buried in the markup');
            $this->assertSame(1, substr_count($html, 'name="module_id"'),
                $route . ' keeps the module through its GET filter');
        }
    }

    public function test_the_compare_tab_drops_the_markup_its_script_no_longer_reads(): void
    {
        $html = $this->page('admin.ride-share.heat-map-compare');

        foreach (['map-modal', 'zoneParcel', 'data-parcel', 'data-title', 'hide-2nd-line-of-chart'] as $dead) {
            $this->assertStringNotContainsString($dead, $html, $dead . ' has no reader left');
        }

        foreach (['id="zoneName"', 'id="zoneDate"', 'id="zoneRide"'] as $duplicated) {
            $this->assertStringNotContainsString($duplicated, $html,
                $duplicated . ' repeated once per modal, so the document held duplicate ids');
        }

        $this->assertStringContainsString('mdb-sales-sum--pair', $html,
            'the chart carries its legend and totals above it');
    }

    public function test_a_shared_ride_adds_one_to_the_shared_tally_not_two(): void
    {
        $before = $this->sharedTotal();

        $this->sharedRide();

        $this->assertSame(1, $this->sharedTotal() - $before,
            'two rows, one journey: the tally counts the carrier leg only');
    }

    public function test_an_ordinary_ride_adds_nothing_to_the_shared_tally(): void
    {
        $before = $this->sharedTotal();

        $this->ride(['current_status' => ONGOING, 'ongoing_at' => now()]);

        $this->assertSame($before, $this->sharedTotal());
    }

    public function test_the_zone_rows_carry_their_own_shared_count(): void
    {
        $this->sharedRide();

        $admin = Admin::find(1);
        $response = $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->get(route('admin.ride-share.heat-map'));

        $zones = $response->viewData('zones');

        $this->assertNotNull($zones->first()->shared_request ?? null,
            'every zone row must carry shared_request, or the badge prints nothing');
        $this->assertSame($this->sharedTotal(), (int) $zones->sum('shared_request'),
            'the zone rows must add up to the shared rides in the system');
    }
}
