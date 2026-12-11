<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Exports\VehicleExport;
use Modules\Rental\Support\RentalTripPresenter;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * QA fixes on the vehicle list / details (AP-024, AP-037…AP-041, VP-003…VP-005, VP-009): delete
 * blocked by open trips, the admin suspension, inactive links, list search / filters / export,
 * total trip + start from, rating recompute, the New Tag ribbon and translated descriptions.
 */
class RentalVehicleListFixTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'list-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->token = Str::random(40);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1, 'auth_token' => $this->token])->save();
        if (DB::getSchemaBuilder()->hasColumn('vendors', 'approval_status')) {
            DB::table('vendors')->where('id', $this->vendor->id)->update(['approval_status' => 'approved']);
        }
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['model' => 'X1', 'type' => 'family']);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    private function vendorApi(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token, 'vendorType' => 'owner',
            'storeId' => (string) $this->storeId, 'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json',
        ];
    }

    private function customerApi(): array
    {
        return ['moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function tripOnVehicle(string $status, ?int $vehicleId = null): int
    {
        $tripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'trip_amount' => 100, 'trip_status' => $status, 'payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert([
            'trip_id' => $tripId, 'vehicle_id' => $vehicleId ?? $this->vehicleId, 'quantity' => 1, 'price' => 20,
            'rental_type' => 'hourly', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $tripId;
    }

    private function vehicle(array $values): int
    {
        return DB::table('vehicles')->insertGetId($values + [
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'status' => 1,
            'driver_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(): int
    {
        return DB::table('users')->insertGetId([
            'f_name' => 'Rita', 'l_name' => 'Reviewer', 'phone' => '+880'.random_int(100000000, 999999999),
            'email' => 'rita-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function review(int $userId, int $rating, int $status = 1, array $extra = []): int
    {
        return DB::table('vehicle_reviews')->insertGetId($extra + [
            'provider_id' => $this->storeId, 'module_id' => $this->moduleId, 'user_id' => $userId,
            'trip_id' => $this->tripOnVehicle('completed'), 'vehicle_id' => $this->vehicleId, 'rating' => $rating,
            'comment' => 'Nice ride', 'status' => $status, 'review_id' => 'RV-'.Str::random(5),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // 1. Delete refused while a trip is open -----------------------------------------------------

    public function test_web_delete_is_refused_while_a_trip_is_open_on_admin_and_vendor(): void
    {
        $this->tripOnVehicle('pending');

        $this->asAdmin()->delete(route('admin.rental.provider.vehicle.delete', $this->vehicleId))->assertRedirect();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId]);
        $this->assertSame(2, DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->count());

        $this->asVendor()->delete(route('vendor.vehicle.delete', $this->vehicleId))->assertRedirect();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId]);
    }

    public function test_web_delete_goes_through_once_trips_are_closed(): void
    {
        $this->tripOnVehicle('completed');
        $this->tripOnVehicle('canceled');

        $this->asAdmin()->delete(route('admin.rental.provider.vehicle.delete', $this->vehicleId))->assertRedirect();
        $this->assertDatabaseMissing('vehicles', ['id' => $this->vehicleId]);
    }

    public function test_vendor_api_delete_is_refused_while_a_trip_is_open(): void
    {
        foreach (['confirmed', 'ongoing', 'payment_failed'] as $status) {
            DB::table('trips')->where('provider_id', $this->storeId)->delete();
            $this->tripOnVehicle($status);

            $this->deleteJson('/api/v1/rental/vendor/vehicle/delete/'.$this->vehicleId, [], $this->vendorApi())
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'vehicle_has_open_trips');
            $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId]);
        }
    }

    // 2. Admin suspension -----------------------------------------------------------------------

    public function test_admin_off_suspends_and_the_vendor_cannot_turn_it_back_on(): void
    {
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.status', [$this->vehicleId, 0]))->assertRedirect();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId, 'status' => 0, 'admin_suspended' => 1]);

        $this->asVendor()->get(route('vendor.vehicle.status', [$this->vehicleId, 1]))->assertRedirect();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId, 'status' => 0, 'admin_suspended' => 1]);

        $this->getJson('/api/v1/rental/vendor/vehicle/status/'.$this->vehicleId, $this->vendorApi())
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'admin_suspended');
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId, 'status' => 0]);

        // The vendor sees why (the badge; toastr messages of earlier requests also carry the words).
        $badge = 'badge-soft-danger">'.translate('messages.Suspended by admin').'</span>';
        $badgeInHeader = 'badge-soft-danger align-self-center">'.translate('messages.Suspended by admin').'</span>';
        $this->asVendor()->get(route('vendor.vehicle.list'))->assertOk()->assertSee($badge, false);
        $this->asVendor()->get(route('vendor.vehicle.details', $this->vehicleId))->assertOk()->assertSee($badgeInHeader, false);

        // Admin ON lifts the suspension; the vendor can switch it off and on again.
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.status', [$this->vehicleId, 1]))->assertRedirect();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId, 'status' => 1, 'admin_suspended' => 0]);

        $this->asVendor()->get(route('vendor.vehicle.status', [$this->vehicleId, 0]))->assertRedirect();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId, 'status' => 0, 'admin_suspended' => 0]);
        $this->asVendor()->get(route('vendor.vehicle.status', [$this->vehicleId, 1]))->assertRedirect();
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId, 'status' => 1]);
        $this->asVendor()->get(route('vendor.vehicle.list'))->assertOk()->assertDontSee($badge, false);
    }

    // 3. Inactive links -------------------------------------------------------------------------

    public function test_customer_vehicle_details_is_404_for_an_inactive_vehicle_or_provider(): void
    {
        $url = '/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId;
        $this->getJson($url, $this->customerApi())->assertOk();

        DB::table('vehicles')->where('id', $this->vehicleId)->update(['status' => 0]);
        $this->getJson($url, $this->customerApi())->assertNotFound();

        DB::table('vehicles')->where('id', $this->vehicleId)->update(['status' => 1]);
        DB::table('stores')->where('id', $this->storeId)->update(['status' => 0]);
        $this->getJson($url, $this->customerApi())->assertNotFound();

        DB::table('stores')->where('id', $this->storeId)->update(['status' => 1, 'active' => 0]);
        $this->getJson($url, $this->customerApi())->assertNotFound();

        // Vendor and admin still reach it.
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['status' => 0]);
        $this->getJson('/api/v1/rental/vendor/vehicle/details/'.$this->vehicleId, $this->vendorApi())->assertOk();
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.details', $this->vehicleId))->assertOk();
    }

    public function test_customer_provider_details_is_404_for_an_inactive_provider(): void
    {
        $url = '/api/v1/rental/provider/get-provider-details/'.$this->storeId;
        $this->getJson($url, $this->customerApi())->assertOk();

        DB::table('stores')->where('id', $this->storeId)->update(['status' => 0]);
        $this->getJson($url, $this->customerApi())->assertNotFound();
    }

    // 4. Lists ----------------------------------------------------------------------------------

    public function test_admin_list_search_matches_vehicle_or_provider_and_ands_with_filters(): void
    {
        $otherStore = DB::table('stores')->insertGetId([
            'name' => 'Zebra Wheels', 'phone' => '01999888777', 'vendor_id' => $this->vendor->id, 'zone_id' => $this->zoneId,
            'module_id' => $this->moduleId, 'status' => 1, 'active' => 1, 'latitude' => $this->lat, 'longitude' => $this->lng,
            'minimum_order' => 0, 'tax' => 0, 'delivery_time' => '10-20 min', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->vehicle(['name' => 'Quokka van', 'provider_id' => $otherStore, 'type' => 'full_size']);
        $this->vehicle(['name' => 'Wombat bus', 'provider_id' => $otherStore, 'type' => 'family']);

        $list = fn (array $query) => $this->asAdmin()->get(route('admin.rental.provider.vehicle.list', $query))->assertOk();

        $list(['search' => 'Quokka'])->assertSee('Quokka van')->assertDontSee('Wombat bus')->assertDontSee('Test sedan');
        $list(['search' => 'Zebra'])->assertSee('Quokka van')->assertSee('Wombat bus')->assertDontSee('Test sedan');
        $list(['search' => '01999888'])->assertSee('Quokka van')->assertDontSee('Test sedan');
        // Search ORs inside its own group; the type filter still applies.
        $list(['search' => 'Zebra', 'vehicle_type' => 'full_size'])->assertSee('Quokka van')->assertDontSee('Wombat bus');
        $list(['vehicle_type' => 'full_size'])->assertSee('Quokka van')->assertDontSee('Test sedan')
            ->assertSee('value="full_size" selected', false);
    }

    public function test_admin_export_has_the_table_columns_and_uses_the_list_filters(): void
    {
        Excel::fake();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['total_trip' => 7]);
        $this->vehicle(['name' => 'Wombat bus', 'type' => 'luxury']);

        $this->asAdmin()->get(route('admin.rental.provider.vehicle.export', ['type' => 'excel', 'search' => 'Rental test provider', 'vehicle_type' => 'family']));

        Excel::assertDownloaded('Vehicles.xlsx', function (VehicleExport $export) {
            $html = $export->view()->render();
            $this->assertStringContainsString(translate('messages.Vendor info'), $html);
            $this->assertStringContainsString(translate('Total trip'), $html);
            $this->assertStringContainsString(translate('messages.Start from'), $html);
            $this->assertStringContainsString('Rental test provider', $html);
            $this->assertStringContainsString('Test sedan', $html);
            $this->assertStringContainsString('<td>7</td>', $html);
            $this->assertStringNotContainsString('Wombat bus', $html);

            return true;
        });
    }

    public function test_vendor_list_count_is_the_paginator_total_and_type_filter_keeps_its_choice(): void
    {
        foreach (range(1, config('default_pagination') + 1) as $i) {
            $this->vehicle(['name' => 'Fleet car '.$i, 'type' => 'compact']);
        }

        $total = DB::table('vehicles')->where('provider_id', $this->storeId)->count();
        $this->asVendor()->get(route('vendor.vehicle.list'))->assertOk()
            ->assertSee('id="itemCount">'.$total.'</span>', false)
            ->assertSee(translate('messages.Edit vehicle'))
            ->assertDontSee(translate('Edit store'));

        $this->asVendor()->get(route('vendor.vehicle.list', ['vehicle_type' => 'compact']))->assertOk()
            ->assertSee('value="compact" selected', false)
            ->assertDontSee('Test sedan');

        Excel::fake();
        $this->asVendor()->get(route('vendor.vehicle.export', ['type' => 'csv', 'vehicle_type' => 'family']));
        Excel::assertDownloaded('Vehicles.csv', function (VehicleExport $export) {
            $html = $export->view()->render();
            $this->assertStringContainsString('Test sedan', $html);
            $this->assertStringNotContainsString('Fleet car', $html);
            $this->assertStringNotContainsString(translate('messages.Vendor info'), $html);

            return true;
        });
    }

    // 5. Total trip, start from, rating ---------------------------------------------------------

    public function test_lists_show_total_trip_and_the_customer_start_from(): void
    {
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['total_trip' => 5]);
        $this->tripOnVehicle('canceled');

        // Driver discount 10 %: the cheapest offered rate is one-way 2 → 1.8, as customers see it.
        $customer = $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, $this->customerApi())
            ->assertOk()->json('content.start_from');
        $vehicle = Vehicle::with(['prices', 'provider.storeConfig'])->find($this->vehicleId);
        $this->assertEqualsWithDelta(1.8, RentalTripPresenter::startFrom($vehicle), 0.0001);
        $this->assertEqualsWithDelta((float) $customer, RentalTripPresenter::startFrom($vehicle), 0.0001);

        $formatted = Helpers::format_currency(1.8);
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.list'))->assertOk()
            ->assertSee($formatted)
            ->assertSeeInOrder(['Test sedan', '5'], false);
        $this->asVendor()->get(route('vendor.vehicle.list'))->assertOk()->assertSee($formatted);
    }

    public function test_start_from_skips_types_the_platform_turned_off(): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_driver_driven'], ['value' => json_encode(['status' => 1, 'types' => ['hourly', 'day_wise']])]);
        Helpers::clearBusinessSettingsCache();
        \App\Services\System\BusinessSettingService::forgetCache();
        RentalTripTypes::forget();

        $vehicle = Vehicle::with(['prices', 'provider.storeConfig'])->find($this->vehicleId);
        $customer = $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, $this->customerApi())
            ->assertOk()->json('content.start_from');
        // One-way (2 − 10 % = 1.8) is off for the platform, so it no longer counts.
        $this->assertGreaterThan(1.8, RentalTripPresenter::startFrom($vehicle));
        $this->assertEqualsWithDelta((float) $customer, RentalTripPresenter::startFrom($vehicle), 0.0001);
    }

    public function test_review_status_toggle_recomputes_the_vehicle_rating(): void
    {
        $user = $this->customer();
        $five = $this->review($user, 5);
        $this->review($user, 3);

        $this->asAdmin()->get(route('admin.rental.provider.vehicle.review.status', $five))->assertRedirect();
        $vehicle = DB::table('vehicles')->find($this->vehicleId);
        $this->assertEqualsWithDelta(3.0, (float) $vehicle->avg_rating, 0.001);
        $this->assertSame(1, (int) $vehicle->total_reviews);
        $this->assertSame(1, json_decode($vehicle->rating, true)[3]);

        $this->asVendor()->get(route('vendor.vehicle.review.status', $five))->assertRedirect();
        $vehicle = DB::table('vehicles')->find($this->vehicleId);
        $this->assertEqualsWithDelta(4.0, (float) $vehicle->avg_rating, 0.001);
        $this->assertSame(2, (int) $vehicle->total_reviews);
    }

    // 6 + 7. Details ----------------------------------------------------------------------------

    public function test_details_show_ribbon_review_counts_review_ids_and_translations(): void
    {
        $user = $this->customer();
        $this->review($user, 4, 1, ['review_id' => 'RV-ALPHA', 'comment' => null]);
        $this->review($user, 2, 0, ['review_id' => 'RV-BRAVO', 'reply' => 'Thanks', 'replied_at' => '2026-10-01 10:00:00']);
        DB::table('translations')->insert([
            ['translationable_type' => Vehicle::class, 'translationable_id' => $this->vehicleId, 'locale' => 'en', 'key' => 'name', 'value' => 'Sedan EN', 'created_at' => now(), 'updated_at' => now()],
            ['translationable_type' => Vehicle::class, 'translationable_id' => $this->vehicleId, 'locale' => 'en', 'key' => 'description', 'value' => 'Translated description EN', 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('vehicles')->where('id', $this->vehicleId)->update(['new_tag' => 0]);
        $ribbon = translate('messages.Newly arrived');
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.details', $this->vehicleId))->assertOk()->assertDontSee($ribbon);
        $this->asVendor()->get(route('vendor.vehicle.details', $this->vehicleId))->assertOk()->assertDontSee($ribbon);

        DB::table('vehicles')->where('id', $this->vehicleId)->update(['new_tag' => 1]);

        $this->asAdmin()->get(route('admin.rental.provider.vehicle.details', $this->vehicleId))->assertOk()
            ->assertSee($ribbon)
            ->assertSee('2 '.translate('Reviews'))
            ->assertSee('#RV-ALPHA')
            ->assertSee(route('admin.users.customer.view', [$user]))
            ->assertSee('Translated description EN')
            ->assertSee('href="#000"', false)
            ->assertDontSee('preview-imgCD5C5C', false);

        $this->asVendor()->get(route('vendor.vehicle.details', $this->vehicleId))->assertOk()
            ->assertSee($ribbon)
            ->assertSee('2 '.translate('Reviews'))
            ->assertSee('RV-BRAVO')
            ->assertSee('Translated description EN')
            ->assertSee(Helpers::date_format('2026-10-01 10:00:00'))
            ->assertSee(translate('messages.Not replied yet'))
            ->assertDontSee('Food deleted');
    }
}
