<?php

namespace Tests\Feature;

use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Vendor (provider) dashboard against the Figma (node 28792:17423): every trip card split into
 * driver driven / self driven, and the provider's gross earnings drawn as driver driven + self
 * driven lines.
 */
class RentalProviderDashboardTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();

        // Trip transactions credit the super admin's wallet.
        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            \App\Models\Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'dash-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    private function trip(string $drivenBy, string $status, int $scheduled = 0, float $amount = 100): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => 9100008, 'is_guest' => 1, 'trip_amount' => $amount, 'tax_amount' => 0,
            'trip_status' => $status, 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => $drivenBy, 'quantity' => 1, 'scheduled' => $scheduled,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Guest', 'contact_person_number' => '1', 'contact_person_email' => 'g@x.y']),
        ]);

        return Trips::findOrFail($id);
    }

    public function test_trip_cards_split_by_rent_type(): void
    {
        $this->trip('driver', 'pending');
        $this->trip('driver', 'ongoing', 1);
        $this->trip('self', 'pending', 1);

        $html = $this->asVendor()->get(route('vendor.deliveryStatistics'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('delivery_statistics');

        preg_match_all('/mdb-status__split-value">(\d+)</', $html, $values);
        // Cards: confirmed, ongoing, completed, canceled, then all, pending, payment failed, scheduled, instant.
        $this->assertSame(['0', '0', '1', '0', '0', '0', '0', '0', '2', '1', '1', '1', '0', '0', '1', '1', '1', '0'], $values[1]);

        $this->asVendor()->get(route('vendor.providerDashboard'))->assertOk()
            ->assertSee('Driver driven')->assertSee('Self driven earnings');
    }

    public function test_gross_earnings_split_into_driver_and_self_driven_lines(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['comission' => 10, 'store_business_model' => 'commission']);
        foreach ([['driver', 100], ['self', 40]] as [$flow, $amount]) {
            app(TripService::class)->ensureTransaction($this->trip($flow, 'completed', 0, $amount)->fresh(['provider.vendor']));
        }

        $response = $this->asVendor()->get(route('vendor.commissionOverview', ['commission_overview' => 'this_year']),
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        preg_match('/data-series="([^"]+)"/', $response->json('view'), $match);
        $series = collect(json_decode(html_entity_decode($match[1]), true))->keyBy('name');
        $month = now()->month - 1;
        $driver = $series['Driver driven earnings']['data'][$month];
        $self = $series['Self driven earnings']['data'][$month];

        $this->assertEqualsWithDelta(90.0, $driver, 0.001, '100 less 10% commission');
        $this->assertEqualsWithDelta(36.0, $self, 0.001, '40 less 10% commission');
        $this->assertEqualsWithDelta($driver + $self, (float) $response->json('commission')[$month], 0.001, 'gross = driver + self');
    }

    public function test_a_self_driven_trip_shows_the_store_location_and_deposit(): void
    {
        $trip = $this->trip('self', 'pending');
        DB::table('trips')->where('id', $trip->id)->update([
            'user_info' => json_encode(['contact_person_name' => 'A', 'contact_person_number' => '1', 'contact_person_email' => 'a@b.c']),
            'pickup_location' => json_encode(['location_name' => 'Provider garage', 'lat' => '23.8', 'lng' => '90.4']),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $trip->id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'vehicle_details' => json_encode(['name' => 'Car']), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('trip_deposits')->insert(['trip_id' => $trip->id, 'provider_id' => $this->storeId, 'amount' => 100, 'status' => 'paid',
            'payment_method' => 'bkash', 'created_at' => now(), 'updated_at' => now()]);

        $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()
            ->assertSee('Store location')->assertSee('Provider garage')
            ->assertSee('Customer need to visit store location for vehicle pickup &amp; return', false)
            ->assertSee('Security deposit money')->assertSee('Deposit payment method');
    }
}
