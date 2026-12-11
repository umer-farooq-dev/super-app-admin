<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Http\Controllers\Web\Admin\ProviderEarningReportController;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Services\Trip\TripSettlementService;
use Modules\Rental\Support\RentalTripPresenter;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Charges plan, step 6: reports. Rent type column + filter, extra time and fuel & toll as their
 * own columns (the vehicle fare excludes them), fuel & toll as a pass-through line in provider
 * earnings, and extra-time tax in the per-tax breakdown the tax reports read.
 */
class RentalReportsTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private \App\Models\Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = \App\Models\Admin::where('role_id', 1)->first() ?? \App\Models\Admin::forceCreate([
            'f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'reports-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1,
        ]);
        // The admin middleware signs out an admin whose is_logged_in flag is off.
        $this->admin->forceFill(['is_logged_in' => 1])->save();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    /** A completed trip: fare 100 + extra time 20 (+1 tax) + fuel 15 = 136. */
    private function trip(string $drivenBy): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => 9100005, 'is_guest' => 1, 'trip_amount' => 136, 'tax_amount' => 1,
            'trip_status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => $drivenBy, 'quantity' => 1,
            'extra_time_charge' => 20, 'extra_time_tax' => 1, 'fuel_cost' => 15, 'pass_through_amount' => 15,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Guest '.$drivenBy, 'contact_person_number' => '1', 'contact_person_email' => 'g@x.y']),
        ]);

        return Trips::findOrFail($id);
    }

    public function test_the_vehicle_fare_leaves_out_extra_time_and_fuel(): void
    {
        $this->assertEqualsWithDelta(100.0, RentalTripPresenter::vehicleFare($this->trip('driver')), 0.001);
        $this->assertSame(RentalTripTypes::flowLabel('self'), RentalTripPresenter::rentType($this->trip('self')));
    }

    public function test_the_trip_report_filters_by_rent_type_and_shows_the_charges(): void
    {
        $driver = $this->trip('driver');
        $self = $this->trip('self');
        $url = fn (array $q) => route('admin.transactions.rental.report.trip-report', $q + ['filter' => 'all_time']);

        $this->actingAsRentalAdmin($this->admin)->get($url(['driven_by' => 'self']))
            ->assertOk()->assertSee('Rent type')->assertSee('Fuel &amp; toll', false)
            ->assertSee(route('admin.rental.trip.details', $self->id), false)
            ->assertDontSee(route('admin.rental.trip.details', $driver->id), false);

        $this->actingAsRentalAdmin($this->admin)->get($url([]))
            ->assertOk()->assertSee(route('admin.rental.trip.details', $driver->id), false);
    }

    public function test_the_transaction_report_filters_by_rent_type(): void
    {
        foreach (['driver', 'self'] as $flow) {
            $trip = $this->trip($flow);
            DB::table('stores')->where('id', $this->storeId)->update(['comission' => 10, 'store_business_model' => 'commission']);
            app(TripService::class)->ensureTransaction($trip->fresh(['provider.vendor']));
        }
        $selfTrip = Trips::where('driven_by', 'self')->latest('id')->first();
        $driverTrip = Trips::where('driven_by', 'driver')->latest('id')->first();

        $this->actingAsRentalAdmin($this->admin)
            ->get(route('admin.transactions.rental.report.transaction-report', ['driven_by' => 'self', 'filter' => 'all_time']))
            ->assertOk()->assertSee('Extra time')
            ->assertSee(route('admin.transactions.rental.trip.details', $selfTrip->id), false)
            ->assertDontSee(route('admin.transactions.rental.trip.details', $driverTrip->id), false);
    }

    public function test_provider_earnings_show_fuel_and_toll_as_pass_through(): void
    {
        $trip = $this->trip('driver');
        DB::table('stores')->where('id', $this->storeId)->update(['comission' => 10, 'store_business_model' => 'commission']);
        app(TripService::class)->ensureTransaction($trip->fresh(['provider.vendor']));

        $breakdown = app(ProviderEarningReportController::class)
            ->buildRentalProviderEarningBreakdown($this->storeId, 'all_time', null, null, $this->moduleId);

        $this->assertEqualsWithDelta(15.0, $breakdown['pass_through_amount'], 0.001);
        // (136 + 0 discounts − 0 additional − 1 tax) − 12 commission − 15 pass-through.
        $this->assertEqualsWithDelta(108.0, $breakdown['trip_store_earning'], 0.001);
    }

    public function test_extra_time_tax_joins_the_trips_tax_breakdown(): void
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'trip_amount' => 105, 'tax_amount' => 5, 'trip_status' => 'ongoing', 'payment_status' => 'unpaid',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'schedule_at' => '2026-10-13 08:00:00',
            'estimated_trip_end_time' => '2026-10-13 10:00:00',
            'charges_snapshot' => json_encode(['driven_by' => 'driver', 'lines' => [[
                'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'security_deposit' => 0, 'extra_time_charge' => 10,
                'extra_time_unit' => 'hour', 'customer_bears_fuel_cost' => 0, 'customer_bears_toll_cost' => 0,
            ]]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 5, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['VAT', 3, 3], ['GST', 2, 2]] as [$name, $rate, $amount]) {
            DB::table('order_taxes')->insert([
                'tax_name' => $name, 'tax_type' => 'order_wise', 'tax_on' => 'basic', 'tax_rate' => $rate, 'tax_amount' => $amount,
                'before_tax_amount' => 100, 'after_tax_amount' => 100 + $amount, 'tax_payer' => 'rental_provider',
                'order_id' => $id, 'order_type' => Trips::class, 'taxable_id' => $this->vehicleId, 'quantity' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // 61 minutes late → 2 hours × 10 = 20, tax 5% = 1.00 → VAT +0.60, GST +0.40.
        app(TripSettlementService::class)->settle(Trips::findOrFail($id), ['returned_at' => '2026-10-13 11:01:00']);

        $rows = DB::table('order_taxes')->where('order_id', $id)->pluck('tax_amount', 'tax_name');
        $this->assertEqualsWithDelta(3.6, (float) $rows['VAT'], 0.0001);
        $this->assertEqualsWithDelta(2.4, (float) $rows['GST'], 0.0001);
        $this->assertEqualsWithDelta(6.0, (float) Trips::findOrFail($id)->tax_amount, 0.0001, 'the trip total matches the breakdown');
        $this->assertEqualsWithDelta(120.0, (float) DB::table('order_taxes')->where(['order_id' => $id, 'tax_name' => 'VAT'])->value('before_tax_amount'), 0.0001);
    }
}
