<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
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
 * The admin ride "Activity Log" tab.
 *
 * A shared ride is two rows, and the page used to render the timeline of whichever leg id was in
 * the URL — so one of the two passengers had no activity log at all. It now draws one timeline per
 * passenger. The ordinary single-passenger page must not move, which is what the last test pins.
 */
class SharedRideActivityLogTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function asAdmin(): self
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ]);

        return $this;
    }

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

        // Scored first, then paired: that is the production order, and the admin match-details
        // block reads the offer row the scoring writes.
        app(SharedRideMatchService::class)->offerTo($carrier);

        $this->assertTrue(app(SharedRideMatchService::class)->pair($carrier, $joiner));

        return $carrier->fresh();
    }

    private function log(RideRequest $ride): string
    {
        $response = $this->asAdmin()->get(route('admin.ride-share.ride.show', $ride->getKey()).'?page=log');
        $response->assertOk();

        return $response->getContent();
    }

    public function test_a_shared_ride_draws_a_timeline_for_each_passenger(): void
    {
        $ride = $this->sharedRide();
        $html = $this->log($ride);

        $this->assertStringContainsString(translate('Customer A').' — '.translate('Trip').' #', $html);
        $this->assertStringContainsString(translate('Customer B').' — '.translate('Trip').' #', $html);

        $this->assertSame(2, substr_count($html, 'ride-process-steps__wrap'),
            'one passenger used to have no activity log at all, because the page rendered whichever leg id was in the URL');

        foreach ($ride->legs() as $leg) {
            $this->assertStringContainsString(translate('Trip').' #'.$leg->getKey(), $html);
        }
    }

    public function test_either_leg_id_shows_the_same_two_passengers(): void
    {
        $ride = $this->sharedRide();

        $fromCarrier = $this->log($ride);
        $fromJoiner = $this->log($ride->shared_with);

        foreach ([$fromCarrier, $fromJoiner] as $html) {
            $this->assertStringContainsString(translate('Customer A').' — '.translate('Trip').' #', $html);
            $this->assertStringContainsString(translate('Customer B').' — '.translate('Trip').' #', $html);
        }
    }

    public function test_the_bid_count_is_the_legs_own(): void
    {
        $ride = $this->sharedRide();
        $ride->forceFill(['rise_request_count' => 3])->save();
        $ride->shared_with->forceFill(['rise_request_count' => 0])->save();

        $this->assertSame(3, $ride->fresh()->totalBidCount());
        $this->assertSame(0, $ride->fresh()->shared_with->totalBidCount(),
            'the joining passenger must not inherit the carrier leg bid count');
    }

    /**
     * The timeline shows the steps the ride actually records, and no others.
     *
     * A design mock asked for "Schedule at" and "Start for Pickup" either side of the accept. There
     * is no scheduled-ride feature, so the first was `created_at` under a second name; the nearest
     * column to the second is `driver_arrives_at`, which means the driver *reached* the pickup, is
     * written only by `PUT rider/ride/arrival-time`, and is set on no ride in the system. Both were
     * cells that could only ever render empty or duplicate the one beside them.
     */
    public function test_the_timeline_shows_no_step_without_a_timestamp_behind_it(): void
    {
        $ride = $this->sharedRide();
        $ride->forceFill(['driver_arrives_at' => now()])->save();

        $html = $this->log($ride->fresh());

        foreach ([translate('Start for Pickup'), translate('Schedule at'), translate('Pickup Time')] as $invented) {
            $this->assertStringNotContainsString($invented, $html,
                $invented.' has no column behind it, so it cannot be a step');
        }

        $this->assertSame(8, substr_count($html, 'steps-item'),
            'four recorded steps per passenger, twice');
        $this->assertStringContainsString(translate('Biding status'), $html,
            'the bid count is real data and must not be displaced by a cell that is not');
    }

    /**
     * The match score explains itself.
     *
     * The five numbers are meaningless without their gates: an admin reading "80.6%" cannot tell
     * whether that passed or only just passed, and two of the four limits are settings they can
     * change while the other two are fixed.
     */
    public function test_the_match_details_carry_an_explanation_and_the_limit_for_each_figure(): void
    {
        $ride = $this->sharedRide();

        $html = $this->asAdmin()->get(route('admin.ride-share.ride.show', $ride->getKey()))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(translate('Match details'), $html);

        foreach ([
            translate('Route overlap'),
            translate('Pickup detour'),
            translate('Additional distance'),
            translate('Additional travel time'),
        ] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        // Each figure carries its own explanation, so the distinctive phrases are what to count:
        // the page has unrelated info icons of its own.
        foreach ([
            'Why these two passengers were put in one vehicle',
            'counting any point within 150 m of it',
            'How far off the route the rider had to go',
            'once leaving the route and once rejoining it',
            'at the speed this ride was quoted at',
        ] as $explanation) {
            $this->assertStringContainsString($explanation, $html,
                'the figure explained by "'.$explanation.'" has no tooltip');
        }

        $limits = app(SharedRideMatchService::class)->matchingThresholds();

        $this->assertStringContainsString('at least '.$limits['min_overlap_percent'].'%', $html,
            'the overlap tooltip must name the floor the admin actually configured');

        $this->assertStringNotContainsString(translate('Rider decision'), $html,
            'the offer state is not part of why the two routes matched');
    }

    /**
     * The details map names its pins without covering itself in bubbles.
     *
     * Every info window was opened as it was created, so a shared ride drew four permanently open
     * white boxes over a map with four points on it, hiding both the route and the markers. The
     * label moves onto the pin and the bubble waits to be asked for.
     */
    public function test_each_map_pin_carries_a_badge_on_a_shared_ride(): void
    {
        $ride = $this->sharedRide();
        $stops = $ride->mapStops($ride->legs());

        $this->assertCount(4, $stops, 'two passengers, a pickup and a drop-off each');
        $this->assertSame(['A', 'A', 'B', 'B'], collect($stops)->pluck('badge')->sort()->values()->all());

        foreach ($stops as $stop) {
            $this->assertNotSame('', $stop['label']);
            $this->assertContains($stop['type'], ['pickup', 'destination']);
        }
    }

    /** Each pin names the passenger it belongs to, so the bubble says who, not only what. */
    public function test_each_map_pin_carries_its_own_passenger(): void
    {
        $ride = $this->sharedRide();
        $joiner = $ride->shared_with;

        $stops = collect($ride->mapStops($ride->legs()));

        foreach ([$ride, $joiner] as $leg) {
            $name = trim($leg->customer->f_name.' '.$leg->customer->l_name);

            $this->assertSame(2, $stops->where('customer_name', $name)->count(),
                'the pickup and the drop-off both belong to '.$name);
        }

        $this->assertSame(2, $stops->pluck('customer_name')->unique()->count(),
            'two passengers, and neither pin may carry the other one name');

        $this->assertTrue($stops->every(fn ($stop) => array_key_exists('customer_image', $stop)));
    }

    public function test_an_ordinary_ride_pin_carries_no_badge(): void
    {
        $stops = $this->ride()->mapStops();

        $this->assertCount(2, $stops);
        $this->assertSame(['', ''], collect($stops)->pluck('badge')->all(),
            'a single passenger needs no letter to tell their own two pins apart');
    }

    public function test_the_map_does_not_open_a_bubble_until_one_is_asked_for(): void
    {
        $script = file_get_contents(base_path('Modules/RideShare/public/assets/js/view-pages/trip-details.js'));

        $this->assertSame(1, substr_count($script, '.open(map'),
            'the only place a bubble opens must be the click handler');
        $this->assertStringContainsString("marker.addListener('click'", $script);

        $this->assertStringContainsString('bubble.close()', $script,
            'with no close button on the bubble, clicking the map has to dismiss it');
    }

    /**
     * Google's own bubble chrome is removed, so the map needs its own way out.
     *
     * The default close button is a large cross in a header band of its own, which on a bubble
     * holding two short lines was taller than the content under it.
     */
    public function test_the_bubble_chrome_is_restyled_rather_than_left_to_google(): void
    {
        $css = file_get_contents(base_path('Modules/RideShare/public/assets/css/trip-details.css'));

        foreach (['.gm-style-iw-c', '.gm-style-iw-d', '.gm-ui-hover-effect'] as $selector) {
            $this->assertStringContainsString($selector, $css,
                $selector.' is part of the bubble chrome this map overrides');
        }

        $this->assertStringContainsString('.trip-map-layer .gm-style-iw-c', $css,
            'the overrides must be scoped to this map, not every Google map in the panel');
    }

    /**
     * The fare breakdown lists what was charged, not every fee that could have been.
     *
     * Most rides incur no delay, idle or cancellation fee and carry no discount or coupon, so five
     * of the ten lines read "+ 0.00" on an ordinary trip and buried the three that mattered.
     */
    public function test_a_fare_line_worth_nothing_is_not_printed(): void
    {
        $ride = $this->ride([
            'current_status' => COMPLETED,
            'completed_at' => now(),
            'paid_fare' => 500,
            'delay_fee' => 0,
            'idle_fee' => 0,
            'cancellation_fee' => 0,
            'discount_amount' => 0,
            'coupon_amount' => 0,
        ]);

        $html = $this->asAdmin()->get(route('admin.ride-share.ride.show', $ride->getKey()))->assertOk()->getContent();

        foreach (['Delay fee', 'Idle fee', 'Cancellation fee', 'Discount amount', 'Coupon discount'] as $line) {
            $this->assertStringNotContainsString(translate($line), $html,
                translate($line).' is zero on this ride and must not take up a row');
        }

        $this->assertStringContainsString(translate('Ride Fare'), $html, 'the fare itself always shows');
        $this->assertStringContainsString(translate('Total'), $html);
    }

    public function test_a_fare_line_worth_something_is_still_printed(): void
    {
        $ride = $this->ride([
            'current_status' => COMPLETED,
            'completed_at' => now(),
            'paid_fare' => 500,
            'idle_fee' => 25,
            'coupon_amount' => 40,
        ]);

        $html = $this->asAdmin()->get(route('admin.ride-share.ride.show', $ride->getKey()))->assertOk()->getContent();

        $this->assertStringContainsString(translate('Idle fee'), $html);
        $this->assertStringContainsString(translate('Coupon discount'), $html);
        $this->assertStringNotContainsString(translate('Delay fee'), $html,
            'hiding the empty rows must not hide the ones carrying money');
    }

    /**
     * Money on the admin ride screens is formatted by the one system helper.
     *
     * `getCurrencyFormat()` was a RideShare copy of it that read the symbol from the session and
     * fell back to a literal `$`, so anything rendered without a session — exports, invoices,
     * queued notifications — printed dollars whatever the platform's currency was.
     */
    public function test_the_fare_is_formatted_in_the_configured_currency(): void
    {
        $ride = $this->ride([
            'current_status' => COMPLETED,
            'completed_at' => now(),
            'paid_fare' => 998.9,
        ]);

        $html = $this->asAdmin()->get(route('admin.ride-share.ride.show', $ride->getKey()))->assertOk()->getContent();

        $this->assertStringContainsString(Helpers::format_currency(998.9), $html,
            'the page must print the platform currency, not the helper default');
    }

    public function test_no_ride_share_screen_formats_its_own_currency(): void
    {
        foreach (['getCurrencyFormat', 'set_currency_symbol'] as $copy) {
            $this->assertFalse(function_exists($copy),
                $copy.' is a module level copy of Helpers::format_currency and should be gone');
        }

        $hits = [];

        foreach (['Modules/RideShare/Resources', 'Modules/RideShare/Http', 'Modules/RideShare/Listeners', 'Modules/RideShare/Lib'] as $dir) {
            foreach (\Illuminate\Support\Facades\File::allFiles(base_path($dir)) as $file) {
                foreach (['getCurrencyFormat(', 'set_currency_symbol('] as $copy) {
                    if (str_contains($file->getContents(), $copy)) {
                        $hits[] = $file->getRelativePathname().' => '.$copy;
                    }
                }
            }
        }

        $this->assertSame([], $hits, 'these still call a removed helper');
    }

    public function test_an_ordinary_ride_keeps_one_timeline_and_no_passenger_heading(): void
    {
        $ride = $this->ride(['current_status' => ONGOING, 'ongoing_at' => now()]);
        $html = $this->log($ride);

        $this->assertSame(1, substr_count($html, 'ride-process-steps__wrap'));
        $this->assertStringContainsString(translate('Trip').' #'.$ride->getKey(), $html);
        $this->assertStringNotContainsString(translate('Customer A'), $html);
        $this->assertStringNotContainsString(translate('Shared ride'), $html);

        $this->assertSame(4, substr_count($html, 'steps-item'),
            'the single-passenger timeline keeps its four steps');
        $this->assertStringContainsString(translate('Biding status'), $html);
    }
}
