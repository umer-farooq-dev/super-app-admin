<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Services\System\DistanceService;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RiderVehicleCategory;
use Modules\RideShare\Entities\RideFare;
use Tests\TestCase;

class RideSharedRideFareSetupTest extends TestCase
{
    use DatabaseTransactions;

    private function asAdmin(): static
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ]);
    }

    private function zoneWithFare(): RideFare
    {
        return RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
    }

    public function test_the_shared_fare_zone_list_renders(): void
    {
        $this->asAdmin()
            ->get(route('admin.ride-share.fare.shared-ride.index'))
            ->assertStatus(200)
            ->assertSee(translate('messages.Shared Ride Fare Setup'), false);
    }

    public function test_the_shared_fare_form_renders_with_the_regular_fare_alongside(): void
    {
        $fare = $this->zoneWithFare();

        $this->asAdmin()
            ->get(route('admin.ride-share.fare.shared-ride.create', $fare->zone_id))
            ->assertStatus(200)
            ->assertSee('base_fare_discount', false)
            ->assertSee('base_fare_per_km_discount', false)
            ->assertSee(translate('Regular'), false);
    }

    public function test_the_two_setups_do_not_touch_each_others_figures(): void
    {
        $fare = $this->zoneWithFare();
        $category = $fare->vehicle_category_id;

        $this->asAdmin()->post(route('admin.ride-share.fare.shared-ride.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$category => $category,
            'base_fare_discount' => 30, 'base_fare_per_km_discount' => 40,
            'cancellation_fee' => 9, 'min_cancellation_fee' => 8, 'idle_fee' => 7, 'ride_delay_fee' => 6,
        ])->assertRedirect();

        $this->asAdmin()->post(route('admin.ride-share.fare.trip.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$category => $category,
            'base_fare' => 777, 'base_fare_per_km' => 88,
            'cancellation_fee' => 11, 'min_cancellation_fee' => 12, 'idle_fee' => 13, 'ride_delay_fee' => 14,
        ])->assertRedirect();

        $after = $fare->fresh();

        $this->assertSame(30.0, (float) $after->shared_base_fare_discount_percent,
            'saving the regular fare must not move a shared figure');
        $this->assertSame(9.0, (float) $after->shared_cancellation_fee_percent);
        $this->assertSame(777.0, (float) $after->base_fare, 'the regular save must still land');

        $this->asAdmin()->post(route('admin.ride-share.fare.shared-ride.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$category => $category,
            'base_fare_discount' => 5, 'base_fare_per_km_discount' => 6,
        ])->assertRedirect();

        $this->assertSame(777.0, (float) $fare->fresh()->base_fare,
            'and saving a shared discount must not move the regular fare back');
    }

    public function test_the_shared_setup_is_closed_until_the_regular_fare_exists(): void
    {
        $bare = DB::table('zones')->whereNotIn('id', RideFare::whereNotNull('vehicle_category_id')
            ->pluck('zone_id'))->value('id');

        if (! $bare) {
            $this->markTestSkipped('every zone already has a regular fare');
        }

        $this->asAdmin()
            ->get(route('admin.ride-share.fare.shared-ride.create', $bare))
            ->assertRedirect(route('admin.ride-share.fare.trip.create', $bare));
    }

    public function test_the_discounts_round_trip(): void
    {
        $fare = $this->zoneWithFare();

        $this->asAdmin()->post(route('admin.ride-share.fare.shared-ride.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$fare->vehicle_category_id => $fare->vehicle_category_id,
            'base_fare_discount' => 10,
            'base_fare_per_km_discount' => 20,
            'cancellation_fee' => 5,
            'min_cancellation_fee' => 3,
            'idle_fee' => 2,
            'ride_delay_fee' => 1,
        ])->assertRedirect();

        $saved = RideFare::where('zone_id', $fare->zone_id)
            ->where('vehicle_category_id', $fare->vehicle_category_id)->firstOrFail();

        $this->assertSame(10.0, (float) $saved->shared_base_fare_discount_percent);
        $this->assertSame(20.0, (float) $saved->shared_fare_per_km_discount_percent);
        $this->assertSame(5.0, (float) $saved->shared_cancellation_fee_percent);
    }

    public function test_a_shared_discount_does_not_disturb_the_regular_fare(): void
    {
        $fare = $this->zoneWithFare();
        $before = [(float) $fare->base_fare, (float) $fare->base_fare_per_km];

        $this->asAdmin()->post(route('admin.ride-share.fare.shared-ride.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$fare->vehicle_category_id => $fare->vehicle_category_id,
            'base_fare_discount' => 15,
            'base_fare_per_km_discount' => 25,
        ])->assertRedirect();

        $after = $fare->fresh();

        $this->assertSame($before, [(float) $after->base_fare, (float) $after->base_fare_per_km],
            'the shared form writes only shared_* columns; the regular fare is a different screen');
    }

    public function test_the_shared_form_never_creates_a_fare_row(): void
    {
        $fare = $this->zoneWithFare();

        $unpriced = DB::table('d_m_vehicles')->where('is_ride', 1)->where('status', '!=', 0)
            ->whereNotIn('id', RideFare::where('zone_id', $fare->zone_id)
                ->whereNotNull('vehicle_category_id')->pluck('vehicle_category_id'))
            ->value('id');

        if (! $unpriced) {
            $this->markTestSkipped('every ride category in this zone already has a regular fare');
        }

        $before = RideFare::where('zone_id', $fare->zone_id)->count();

        $this->asAdmin()->post(route('admin.ride-share.fare.shared-ride.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$unpriced => $unpriced,
            'base_fare_discount' => 25,
        ])->assertRedirect();

        $this->assertSame($before, RideFare::where('zone_id', $fare->zone_id)->count(),
            'a row created here would carry base_fare 0 and is_active 1, making the vehicle quotable free');

        $this->assertNull(RideFare::where('zone_id', $fare->zone_id)
            ->where('vehicle_category_id', $unpriced)->first());
    }

    public function test_a_per_category_discount_is_validated_too(): void
    {
        $fare = $this->zoneWithFare();

        $this->asAdmin()->post(route('admin.ride-share.fare.shared-ride.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$fare->vehicle_category_id => $fare->vehicle_category_id,
            'base_fare_per_km_discount_'.$fare->vehicle_category_id => 500,
        ])->assertSessionHasErrors('base_fare_per_km_discount_'.$fare->vehicle_category_id);
    }

    public function test_the_error_names_the_field_and_the_configured_unit(): void
    {
        $fare = $this->zoneWithFare();
        $unit = app(DistanceService::class)->unitLabel();
        $category = RiderVehicleCategory::findOrFail($fare->vehicle_category_id);

        $this->asAdmin()->post(route('admin.ride-share.fare.shared-ride.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$category->id => $category->id,
            'base_fare_per_km_discount_'.$category->id => 500,
        ]);

        $message = session('errors')->first('base_fare_per_km_discount_'.$category->id);

        $this->assertStringContainsString($unit, $message,
            'the message said "per km" on a miles install');
        $this->assertStringContainsString($category->name, $message,
            'it named the field "base fare per km discount 4", leaking the category id');
        $this->assertStringNotContainsString('discount '.$category->id, $message);
    }

    public function test_an_overlarge_discount_is_refused(): void
    {
        $fare = $this->zoneWithFare();

        $this->asAdmin()->post(route('admin.ride-share.fare.shared-ride.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$fare->vehicle_category_id => $fare->vehicle_category_id,
            'base_fare_discount' => 150,
        ])->assertSessionHasErrors('base_fare_discount');
    }

    public function test_unticking_a_vehicle_no_longer_destroys_its_fare(): void
    {
        $fare = $this->zoneWithFare();
        $id = $fare->id;
        $baseFare = (float) $fare->base_fare;

        $this->asAdmin()->post(route('admin.ride-share.fare.trip.store'), [
            'zone_id' => $fare->zone_id,
            'vehicle_category_'.$fare->vehicle_category_id => $fare->vehicle_category_id,
            'base_fare' => $baseFare,
            'base_fare_per_km' => (float) $fare->base_fare_per_km,
            'cancellation_fee' => 1,
            'min_cancellation_fee' => 1,
            'idle_fee' => 1,
            'ride_delay_fee' => 1,
        ])->assertRedirect();

        $this->assertSame($id, RideFare::where('zone_id', $fare->zone_id)
            ->where('vehicle_category_id', $fare->vehicle_category_id)->value('id'),
            'the row must be updated, not deleted and recreated with a new id');
    }
}
