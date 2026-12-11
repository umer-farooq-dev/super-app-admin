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
use Modules\RideShare\Support\BusinessConfigCache;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * The settings screen at business-settings/ride-fare/shared-rides must actually gate matching.
 *
 * Every threshold has a hard-coded fallback, so a key the form writes under a name the matcher does
 * not read would look configured and silently keep the default for ever.
 */
class SharedRideSettingsDriveMatchingTest extends TestCase
{
    use BuildsRideFixtures;
    use DatabaseTransactions;

    /** Every field the shared-rides form posts; the request requires all of them together. */
    private const FORM = [
        'shared_ride_max_additional_pickup_distance' => 2,
        'shared_ride_min_route_overlap_percent' => 60,
        'shared_ride_max_pickup_wait_minutes' => 30,
    ];

    protected function tearDown(): void
    {
        BusinessConfigCache::flush();

        parent::tearDown();
    }

    private function save(array $overrides = []): void
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->post(
            route('admin.business-settings.ride-fare.store').'?type='.SHARED_RIDE_SETTINGS,
            $overrides + self::FORM + ['type' => SHARED_RIDE_SETTINGS],
        )->assertRedirect();

        BusinessConfigCache::flush();
    }

    private function corridor(float $from, float $to, float $lng = 90.40): string
    {
        $points = [];

        for ($i = 0; $i <= 20; $i++) {
            $points[] = [$from + ($to - $from) * $i / 20, $lng];
        }

        return Polyline::encode($points);
    }

    private function pairOnTheRoad(): array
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
            'current_status' => 'ongoing',
            'is_shareable' => 1,
            'ongoing_at' => now(),
            'encoded_polyline' => $this->corridor(23.75, 23.85),
            'pickup_coordinates' => new Point(23.75, 90.40),
            'destination_coordinates' => new Point(23.85, 90.40),
        ]);

        $joining = $this->ride([
            'current_status' => 'pending',
            'is_shareable' => 1,
            'driver_id' => null,
            'ongoing_at' => null,
            'encoded_polyline' => $this->corridor(23.78, 23.84),
            'pickup_coordinates' => new Point(23.78, 90.40),
            'destination_coordinates' => new Point(23.84, 90.40),
        ]);

        return [$carrier, $joining];
    }

    public function test_every_field_the_form_posts_is_the_key_the_matcher_reads(): void
    {
        $this->save();

        foreach (self::FORM as $key => $value) {
            $this->assertSame((string) $value, (string) get_cache($key),
                "{$key} is written by the form but not readable by the matcher");
        }
    }

    public function test_raising_the_overlap_threshold_stops_a_match(): void
    {
        [$carrier, $joining] = $this->pairOnTheRoad();
        $matcher = app(SharedRideMatchService::class);

        $this->save(['shared_ride_min_route_overlap_percent' => 10]);
        $this->assertCount(1, $matcher->candidatesFor($carrier->fresh()),
            'a 10% floor must admit a ride sharing most of the corridor');

        $this->save(['shared_ride_min_route_overlap_percent' => 99]);
        $this->assertCount(0, $matcher->candidatesFor($carrier->fresh()),
            'a 99% floor must reject it -- if it still matches, the screen is decorative');
    }

    public function test_tightening_the_pickup_detour_stops_a_match(): void
    {
        [$carrier, $onRoute] = $this->pairOnTheRoad();

        // The on-route candidate would pass any detour allowance, so it must be out of the way
        // for this to measure the detour gate rather than the corridor.
        $onRoute->forceFill(['is_shareable' => 0])->save();

        // Route along the carrier's corridor so overlap passes, pickup off it so the detour gate
        // is the only thing deciding.
        $this->ride([
            'current_status' => 'pending',
            'is_shareable' => 1,
            'driver_id' => null,
            'ongoing_at' => null,
            'encoded_polyline' => $this->corridor(23.78, 23.84),
            'pickup_coordinates' => new Point(23.78, 90.412),
            'destination_coordinates' => new Point(23.84, 90.40),
        ]);

        $matcher = app(SharedRideMatchService::class);

        $this->save([
            'shared_ride_min_route_overlap_percent' => 10,
            'shared_ride_max_additional_pickup_distance' => 5,
        ]);
        $this->assertSame(1, $matcher->candidatesFor($carrier->fresh())->count(),
            'a 5 km detour allowance must admit a pickup about a kilometre off route');

        $this->save([
            'shared_ride_min_route_overlap_percent' => 10,
            'shared_ride_max_additional_pickup_distance' => 0.1,
        ]);
        $this->assertSame(0, $matcher->candidatesFor($carrier->fresh())->count(),
            'a 100 m allowance must reject it');
    }

    public function test_the_pickup_wait_setting_does_not_gate_matching(): void
    {
        [$carrier] = $this->pairOnTheRoad();
        $matcher = app(SharedRideMatchService::class);

        $carrier->forceFill(['ongoing_at' => now()->subMinutes(20)])->save();

        $this->save(['shared_ride_max_pickup_wait_minutes' => 45]);
        $this->assertCount(1, $matcher->candidatesFor($carrier->fresh()),
            '20 minutes into a trip still matches');

        $this->save(['shared_ride_max_pickup_wait_minutes' => 5]);
        $this->assertCount(1, $matcher->candidatesFor($carrier->fresh()),
            'the pickup wait is the wait at the second pickup, not a matching window');
    }
}
