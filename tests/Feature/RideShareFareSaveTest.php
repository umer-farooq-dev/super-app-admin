<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RiderVehicleCategory;
use Modules\RideShare\Services\Fare\RideFareService;
use Tests\TestCase;

/**
 * Round-trips the zone fare save.
 *
 * This is the write path that RideFareService::storeZoneFares owns, and the first piece of the
 * module converted off the generic repository. The save rewrites a zone's whole fare table in
 * one transaction, which makes it the part of the conversion with something to get wrong:
 * a category the admin cleared has to LOSE its row, a re-save must replace rather than
 * accumulate, and the two figure modes read from entirely different form fields.
 *
 * Driven against the service rather than the HTTP route so the assertions are about the save
 * itself and not about form validation, which has its own request class.
 */
class RideShareFareSaveTest extends TestCase
{
    use DatabaseTransactions;

    private function service(): RideFareService
    {
        return app(RideFareService::class);
    }

    /** @return list<RiderVehicleCategory> two active categories to price */
    private function categories(): array
    {
        $categories = RiderVehicleCategory::query()->where('status', '!=', 0)->orderBy('id')->take(2)->get();

        if ($categories->count() < 2) {
            $this->markTestSkipped('need two active vehicle categories to price');
        }

        return $categories->all();
    }

    private function zoneId(): int
    {
        $zoneId = DB::table('zones')->orderBy('id')->value('id');

        if ($zoneId === null) {
            $this->markTestSkipped('no zone to price');
        }

        return (int) $zoneId;
    }

    public function test_per_category_fields_are_validated_on_the_regular_screen_too(): void
    {
        [$first] = $this->categories();
        $zoneId = $this->zoneId();
        $admin = \App\Models\Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->post(route('admin.ride-share.fare.trip.store'), [
            'zone_id' => $zoneId,
            'vehicle_category_'.$first->id => $first->id,
            'base_fare' => 50,
            'base_fare_per_km' => 5,
            'base_fare_'.$first->id => -10,
            'cancellation_fee_'.$first->id => 500,
        ])->assertSessionHasErrors(['base_fare_'.$first->id, 'cancellation_fee_'.$first->id]);

        $message = session('errors')->first('cancellation_fee_'.$first->id);

        $this->assertStringContainsString($first->name, $message,
            'the message must name the vehicle, not leak the category id as a stray number');
    }

    public function test_a_shared_fare_gives_every_selected_category_the_same_figures(): void
    {
        [$first, $second] = $this->categories();
        $zoneId = $this->zoneId();

        $this->service()->storeZoneFares([
            'zone_id' => $zoneId,
            'default_fare_id' => null,
            'vehicleCategories' => [$first, $second],
            'vehicle_category_'.$first->id => 'on',
            'vehicle_category_'.$second->id => 'on',
            'base_fare' => 50,
            'base_fare_per_km' => 7,
            'waiting_fee' => 2,
            'cancellation_fee' => 10,
            'min_cancellation_fee' => 5,
            'idle_fee' => 3,
            'ride_delay_fee' => 4,
        ]);

        foreach ([$first, $second] as $category) {
            $fare = RideFare::where('zone_id', $zoneId)
                ->where('vehicle_category_id', $category->id)
                ->firstOrFail();

            $this->assertEquals(50, $fare->base_fare, 'category '.$category->id.' base fare');
            $this->assertEquals(7, $fare->base_fare_per_km);
            $this->assertEquals(2, $fare->waiting_fee_per_min);
            $this->assertEquals(4, $fare->ride_delay_fee_per_min);

            // The shared form has no input of its own for these two; both follow ride_delay_fee.
            $this->assertEquals(4, $fare->penalty_fee_for_cancel);
            $this->assertEquals(4, $fare->fee_add_to_next);
        }
    }

    public function test_per_category_mode_reads_each_categorys_own_fields(): void
    {
        [$first, $second] = $this->categories();
        $zoneId = $this->zoneId();

        $this->service()->storeZoneFares([
            'zone_id' => $zoneId,
            'default_fare_id' => null,
            'category_wise_different_fare' => 'on',
            'vehicleCategories' => [$first, $second],
            'vehicle_category_'.$first->id => 'on',
            'vehicle_category_'.$second->id => 'on',
            'base_fare_'.$first->id => 100,
            'base_fare_'.$second->id => 200,
            'penalty_fee_for_cancel_'.$first->id => 11,
            'fee_add_to_next_'.$second->id => 22,
        ]);

        $this->assertEquals(100, RideFare::where('zone_id', $zoneId)
            ->where('vehicle_category_id', $first->id)->value('base_fare'));

        $this->assertEquals(200, RideFare::where('zone_id', $zoneId)
            ->where('vehicle_category_id', $second->id)->value('base_fare'));

        // Per-category mode has its own inputs for these, rather than echoing the delay fee.
        $this->assertEquals(11, RideFare::where('zone_id', $zoneId)
            ->where('vehicle_category_id', $first->id)->value('penalty_fee_for_cancel'));

        $this->assertEquals(22, RideFare::where('zone_id', $zoneId)
            ->where('vehicle_category_id', $second->id)->value('fee_add_to_next'));

        $this->assertEquals(1, RideFare::where('zone_id', $zoneId)
            ->whereNull('vehicle_category_id')->value('category_wise_different_fare'));
    }

    public function test_a_category_left_out_of_the_save_stops_being_quoted(): void
    {
        [$first, $second] = $this->categories();
        $zoneId = $this->zoneId();

        $base = [
            'zone_id' => $zoneId,
            'default_fare_id' => null,
            'vehicleCategories' => [$first, $second],
            'base_fare' => 50,
        ];

        // Both priced.
        $this->service()->storeZoneFares($base + [
            'vehicle_category_'.$first->id => 'on',
            'vehicle_category_'.$second->id => 'on',
        ]);

        $this->assertSame(2, RideFare::where('zone_id', $zoneId)
            ->whereIn('vehicle_category_id', [$first->id, $second->id])->count());

        // Re-saved with only the first selected. The second keeps its row and its figures --
        // unticking a box must not destroy a configured fare -- but stops being quotable.
        $this->service()->storeZoneFares($base + [
            'vehicle_category_'.$first->id => 'on',
        ]);

        $this->assertSame(2, RideFare::where('zone_id', $zoneId)
            ->whereIn('vehicle_category_id', [$first->id, $second->id])->count(),
            'the row survives so the figures are still there when the box is ticked again');

        $this->assertFalse((bool) RideFare::where('zone_id', $zoneId)
            ->where('vehicle_category_id', $second->id)->value('is_active'));

        $this->assertNotContains($second->id,
            $this->service()->activeFaresForZone($zoneId)->pluck('vehicle_category_id')->all(),
            'an unticked category must stop being quotable');
    }

    public function test_re_saving_replaces_rather_than_accumulates(): void
    {
        [$first] = $this->categories();
        $zoneId = $this->zoneId();

        $payload = [
            'zone_id' => $zoneId,
            'default_fare_id' => null,
            'vehicleCategories' => [$first],
            'vehicle_category_'.$first->id => 'on',
            'base_fare' => 50,
        ];

        $this->service()->storeZoneFares($payload);
        $this->service()->storeZoneFares(['base_fare' => 75] + $payload);

        $fares = RideFare::where('zone_id', $zoneId)->where('vehicle_category_id', $first->id)->get();

        $this->assertCount(1, $fares, 'a second save must replace the row, not add one');
        $this->assertEquals(75, $fares->first()->base_fare);
    }

    /**
     * The zone default used to live in `zone_wise_default_ride_fares` and be found by
     * `default_fare_id`. It is now the `ride_fares` row with no vehicle category, keyed on the
     * zone, so a second save updates that row rather than adding one.
     */
    public function test_an_existing_default_fare_is_updated_in_place(): void
    {
        [$first] = $this->categories();
        $zoneId = $this->zoneId();

        $save = fn (int $baseFare) => $this->service()->storeZoneFares([
            'zone_id' => $zoneId,
            'vehicleCategories' => [$first],
            'vehicle_category_'.$first->id => 'on',
            'base_fare' => $baseFare,
        ]);

        $save(60);
        $firstId = RideFare::where('zone_id', $zoneId)->whereNull('vehicle_category_id')->value('id');

        $save(85);

        $defaults = RideFare::where('zone_id', $zoneId)->whereNull('vehicle_category_id')->get();

        $this->assertCount(1, $defaults, 'a second save must reuse the zone default, not add one');
        $this->assertSame($firstId, $defaults->first()->id);
        $this->assertEquals(85, $defaults->first()->base_fare);
    }

    /**
     * A switched-off category must not be quotable.
     *
     * The rule used to live in the API controller, which fetched every fare for the zone and
     * then rejected rows in PHP. It is now a constraint on the query in activeFaresForZone(),
     * so it is asserted here against the service rather than through the endpoint.
     */
    public function test_a_fare_whose_category_is_switched_off_is_not_quoted(): void
    {
        [$first, $second] = $this->categories();
        $zoneId = $this->zoneId();

        $this->service()->storeZoneFares([
            'zone_id' => $zoneId,
            'default_fare_id' => null,
            'vehicleCategories' => [$first, $second],
            'vehicle_category_'.$first->id => 'on',
            'vehicle_category_'.$second->id => 'on',
            'base_fare' => 50,
        ]);

        $quotable = fn () => $this->service()->activeFaresForZone($zoneId)
            ->pluck('vehicle_category_id')->all();

        $this->assertContains($first->id, $quotable(), 'both categories are active, so both should be quotable');
        $this->assertContains($second->id, $quotable());

        $second->forceFill(['status' => 0])->save();

        $quoted = $this->service()->activeFaresForZone($zoneId);

        $this->assertContains($first->id, $quoted->pluck('vehicle_category_id')->all());
        $this->assertNotContains($second->id, $quoted->pluck('vehicle_category_id')->all(),
            'a fare whose vehicle category is switched off must drop out of the quote');

        // The quote reads $fare->vehicleCategory->type and $fare->zone; both must arrive loaded.
        foreach ($quoted as $fare) {
            $this->assertTrue($fare->relationLoaded('zone'));
            $this->assertTrue($fare->relationLoaded('vehicleCategory'));
        }
    }

    /** A save naming no category writes the default fare and no member rows. */
    public function test_selecting_no_category_writes_no_fare_rows(): void
    {
        [$first] = $this->categories();
        $zoneId = $this->zoneId();

        $written = $this->service()->storeZoneFares([
            'zone_id' => $zoneId,
            'default_fare_id' => null,
            'vehicleCategories' => [$first],
            'base_fare' => 50,
        ]);

        $this->assertNull($written, 'nothing selected means nothing written');

        $this->assertSame(0, $this->service()->activeFaresForZone($zoneId)
            ->where('vehicle_category_id', $first->id)->count(),
            'nothing selected means nothing quotable');
    }
}
