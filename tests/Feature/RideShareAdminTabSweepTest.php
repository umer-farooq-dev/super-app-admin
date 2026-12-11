<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SweepsRoutes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Renders every branch of the RideShare admin pages whose content a string parameter chooses.
 *
 * ParamRouteSweepTest already walks `admin/` with parameters, so these routes are reached — but
 * SweepsRoutes::$sweepEnumParams resolves an enum-ish parameter to ONE value ('tab' => 'info',
 * 'type' => 'all'). A controller branching six ways on $tab therefore gets one branch rendered
 * and five that no sweep has ever executed. That is why 2976 probed admin param combinations
 * say nothing about the rider preview's ride_list or disbursement tabs.
 *
 * This is the safety net for the de-repository refactor: every one of these pages is driven by
 * a service whose implementation is about to be rewritten, and a 200 here means the page still
 * resolves its service, runs its query and renders its blade. It is deliberately a status
 * assertion rather than a lazy-load assertion — see the note on the guard below.
 *
 * Read-only routes only. The status/approve/deny routes take the same shape and are excluded,
 * since a sweep must never mutate.
 */
class RideShareAdminTabSweepTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions, SweepsRoutes;

    /** RiderController::getPreview's six branches, of which ParamRouteSweepTest reaches one. */
    private const RIDER_TABS = [
        'info', 'transaction', 'order_list', 'ride_list', 'vehicle', 'disbursement',
    ];

    /**
     * uri base => the values its trailing parameter takes.
     *
     * Declared rather than parsed out of the controllers: a parser goes stale silently, while a
     * declared list that misses a new branch merely fails to cover it, and one naming a branch
     * that no longer exists fails loudly on the next run. Sources are the tab strips in
     * Resources/views and the ALL_DRIVER/DRIVER_ON_TRIP/… constants in app/Library.
     */
    private const MATRIX = [
        // RideRequestController::tripList — 'all' plus one per current_status.
        'admin/ride-share/ride/list' => [
            'all', 'pending', 'accepted', 'ongoing', 'completed', 'cancelled',
        ],

        // SafetyAlertController::index filters on sent_by_type.
        'admin/ride-share/safety-alert/list' => ['customer', 'driver'],

        // SafetyAndPrecautionController::index — SAFETY_ALERT and PRECAUTION.
        'admin/business-settings/safety-precaution' => ['safety-alert', 'precaution'],

        // FleetMapViewController — the tiles on the fleet map header.
        'admin/ride-share/fleet-map' => [
            'all-driver', 'driver-on-trip', 'driver-idle', 'all-customer',
        ],
        'admin/ride-share/fleet-map-driver-list' => [
            'all-driver', 'driver-on-trip', 'driver-idle',
        ],
        'admin/ride-share/fleet-map-customer-list' => ['all-customer'],

        // RiderVehicleController::newVehicleRequestList — the two tabs in request-nav.blade.php.
        'admin/users/rider/vehicle/request/list' => ['pending', 'denied'],
    ];

    public function test_every_rideshare_admin_tab_renders(): void
    {
        $this->ensureMemoryLimit('1024M');

        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $moduleId = DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id');

        if ($moduleId === null) {
            $this->markTestSkipped('no ride-share module row');
        }

        // Without login_remember_token every admin request silently 302s to the login page and
        // the sweep reports a clean pass having rendered nothing.
        $session = [
            'current_module' => $moduleId,
            'login_remember_token' => $admin->login_remember_token,
        ];

        $failures = [];
        $probed = 0;

        foreach ($this->targets() as $uri) {
            $probed++;

            $response = $this->actingAs($admin, 'admin')->withSession($session)->get('/'.$uri);
            $status = $response->getStatusCode();

            if ($status !== 200) {
                $failures[] = $uri.'  ==>  '.$status
                    .($response->headers->get('Location') ? '  -> '.$response->headers->get('Location') : '');
            }
        }

        fwrite(STDERR, PHP_EOL.'rendered '.$probed.' RideShare admin tab/type branches'.PHP_EOL);

        $this->assertGreaterThanOrEqual(26, $probed, 'the tab matrix shrank unexpectedly');

        $this->assertSame([], $failures,
            "Every RideShare admin tab branch must render. A non-200 here after the repository\n"
            ."teardown means a service no longer resolves, or its query changed shape:\n"
            .implode("\n", $failures));
    }

    /**
     * Fails when no rider the preview can resolve has a ride to show.
     *
     * Asserted rather than skipped on purpose. The preview 404s for any delivery man without a
     * rider_details row, and on this dataset that is ids 1-7 — which happen to be the only ones
     * carrying orders. Pick the rider by `orderBy('id')` and the ride_list tab renders an empty
     * loop while the sweep reports success, which is the exact false pass this file exists to
     * avoid. If this fires, seed a ride against a rider that has a rider_details row rather
     * than deleting the assertion.
     */
    public function test_the_dataset_can_make_the_ride_list_tab_render_a_row(): void
    {
        $this->ride();

        $riders = $this->previewableRiders();

        $this->assertNotEmpty($riders, 'no delivery man has a rider_details row, so the rider '
            .'preview 404s for every id and the sweep above renders none of its six tabs.');

        $withRides = array_filter(
            $riders,
            fn (int $id): bool => DB::table('ride_requests')->where('driver_id', $id)->exists()
        );

        $this->assertNotEmpty($withRides, 'No rider that the preview can resolve has a row in '
            .'ride_requests, so the ride_list tab renders an empty loop and proves nothing.');
    }

    /** @return list<string> */
    private function targets(): array
    {
        $targets = [];

        foreach ($this->previewableRiders() as $riderId) {
            foreach (self::RIDER_TABS as $tab) {
                $targets[] = 'admin/users/rider/preview/'.$riderId.'/'.$tab;
            }
        }

        foreach (self::MATRIX as $base => $values) {
            foreach ($values as $value) {
                $targets[] = $base.'/'.$value;
            }
        }

        return array_values(array_unique($targets));
    }

    /**
     * The delivery men the rider preview actually resolves, richest first.
     *
     * RiderController::getPreview looks the rider up as `['type' => 'zone_wise', 'id' => $id]`
     * through the core rider repository, which answers only for rows carrying a rider_details
     * record. Everything else 404s, so probing an arbitrary delivery man id exercises the error
     * page rather than the tab. Ordering by ride count first puts a rider with data at the
     * front, so the tabs that loop have something to loop over.
     *
     * @return list<int>
     */
    private function previewableRiders(): array
    {
        return DB::table('delivery_men')
            ->join('rider_details', 'rider_details.user_id', '=', 'delivery_men.id')
            ->where('delivery_men.type', 'zone_wise')
            ->orderByDesc(
                DB::table('ride_requests')
                    ->selectRaw('count(*)')
                    ->whereColumn('ride_requests.driver_id', 'delivery_men.id')
            )
            ->orderBy('delivery_men.id')
            ->limit(2)
            ->pluck('delivery_men.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
