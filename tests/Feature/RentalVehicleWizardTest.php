<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The admin vehicle wizard (13 Oct plan, step 6): three steps on one form, per-flow rates saved
 * through the shared pricing input, and the edit form showing what was saved.
 */
class RentalVehicleWizardTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    private int $categoryId;

    private int $brandId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        Storage::fake('public');

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'wizard-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'Sedan', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'Toyota', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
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

    private function payload(array $pricing): array
    {
        return array_merge([
            'name' => ['Wizard sedan'], 'description' => ['Three steps'], 'lang' => ['default'],
            'provider_id' => $this->storeId, 'brand_id' => $this->brandId, 'category_id' => $this->categoryId,
            'model' => 'X1', 'type' => 'car', 'seating_capacity' => 4, 'fuel_type' => 'octane', 'transmission_type' => 'automatic',
            'vehicle' => ['vin_number' => ['WZ-'.Str::random(6)], 'license_plate_number' => ['WZ-'.Str::random(4)]],
            'thumbnail' => UploadedFile::fake()->image('thumb.png'),
            'bag_capacity' => 3,
        ], $pricing);
    }

    public function test_create_form_has_three_steps_and_both_flows(): void
    {
        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.create'))->assertOk()->getContent();

        $this->assertStringContainsString('id="vehicle-stepper"', $html);
        foreach ([1, 2, 3] as $step) {
            $this->assertStringContainsString('vehicle-wizard-step" data-step="'.$step.'"', $html);
        }
        $this->assertStringContainsString('name="prices[driver][round_way][price]"', $html);
        $this->assertStringContainsString('name="prices[self][monthly][price]"', $html);
        $this->assertStringNotContainsString('name="prices[self][one_way][price]"', $html);
        $this->assertStringContainsString('name="bag_capacity"', $html);
        $this->assertStringContainsString('name="security_deposit"', $html);
        $this->assertStringContainsString('name="extra_time_charge_unit"', $html);
        $this->assertStringNotContainsString('name="hourly_price"', $html, 'the pre-split single price set is gone from the form');
    }

    public function test_store_saves_per_flow_rates(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload([
            'driver_driven_status' => 1, 'self_driven_status' => 1,
            'prices' => [
                'driver' => ['hourly' => ['status' => 1, 'price' => 30], 'round_way' => ['status' => 1, 'price' => 4]],
                'self' => ['monthly' => ['status' => 1, 'price' => 800]],
            ],
            'driver_discount_type' => 'percent', 'driver_discount' => 10,
            'self_discount_type' => 'percent', 'self_discount' => 0,
            'round_way_stay_charge' => 15,
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $vehicle = DB::table('vehicles')->where('name', 'Wizard sedan')->first();
        $this->assertNotNull($vehicle);
        $this->assertSame(3, (int) $vehicle->bag_capacity);
        $this->assertEqualsWithDelta(30.0, (float) $vehicle->hourly_price, 0.001, 'written through for old app builds');
        $this->assertEqualsWithDelta(800.0, (float) DB::table('vehicle_prices')->where(['vehicle_id' => $vehicle->id, 'driven_by' => 'self', 'trip_type' => 'monthly'])->value('price'), 0.001);
    }

    public function test_store_saves_the_other_charges(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload([
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 30]]],
            'customer_bears_fuel_cost' => 1, 'customer_bears_toll_cost' => 0,
            'security_deposit_status' => 1, 'security_deposit' => 100,
            'extra_time_charge_status' => 1, 'extra_time_charge_unit' => 'hour', 'driver_extra_time_charge' => 12, 'self_extra_time_charge' => '',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $vehicle = DB::table('vehicles')->where('name', 'Wizard sedan')->first();
        $this->assertSame(1, (int) $vehicle->customer_bears_fuel_cost);
        $this->assertEqualsWithDelta(100.0, (float) $vehicle->security_deposit, 0.001);
        $this->assertSame('hour', $vehicle->extra_time_charge_unit);
        $this->assertEqualsWithDelta(12.0, (float) $vehicle->driver_extra_time_charge, 0.001);

        $this->asAdmin()->get(route('admin.rental.provider.vehicle.details', $vehicle->id))
            ->assertOk()->assertSee(translate('messages.Extra time charge'));
    }

    public function test_a_switched_on_charge_needs_its_amount(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload([
            'driver_driven_status' => 1,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 30]]],
            'security_deposit_status' => 1, 'security_deposit' => '',
            'extra_time_charge_status' => 1, 'driver_extra_time_charge' => '',
        ]))->assertSessionHasErrors(['security_deposit', 'driver_extra_time_charge']);
    }

    public function test_store_refuses_an_enabled_type_without_a_price(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload([
            'driver_driven_status' => 1,
            'prices' => ['driver' => ['monthly' => ['status' => 1, 'price' => '']]],
        ]))->assertSessionHasErrors('prices.driver.monthly.price');

        $this->assertNull(DB::table('vehicles')->where('name', 'Wizard sedan')->first());
    }

    public function test_edit_form_shows_saved_rates(): void
    {
        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.edit', $this->vehicleId))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="prices\[driver\]\[monthly\]\[price\]"[^>]*value="900"/s', $html);
        $this->assertStringContainsString('data-editing="1"', $html);
    }

    public function test_list_shows_start_from_and_details_show_rates_per_option(): void
    {
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.list'))
            ->assertOk()
            ->assertSee(translate('messages.Start from'));

        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.details', $this->vehicleId))->assertOk()->getContent();
        $this->assertStringContainsString(RentalTripTypes::label('monthly'), $html);
        $this->assertStringContainsString(RentalTripTypes::flowLabel('driver'), $html);
    }
}
