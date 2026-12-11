<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\Vendor\BusinessOverviewService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The Business overview counts every kind of sale (settled 2026-11-11): orders, rental trips and
 * service bookings in the cards, the status tiles, the gross earning chart -- with its "Commission
 * given" line -- and the store-wise earning donut; items, services and vehicles in the item count.
 */
class VendorBusinessOverviewModulesTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $rental;

    private Store $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental') || ! addon_published_status('Service')) {
            $this->markTestSkipped('the Rental and Service addons must be published');
        }

        foreach (['trips', 'trip_transactions', 'service_bookings', 'booking_transactions', 'vehicles', 'services'] as $table) {
            if (! DB::table($table)->exists()) {
                $this->markTestSkipped("dataset needs a row in {$table} to copy");
            }
        }

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Overview', 'l_name' => 'Owner', 'email' => 'overview-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'auth_token' => Str::random(40), 'login_remember_token' => Str::random(40),
        ]);
        $this->rental = $this->copyStore('rental');
        $this->service = $this->copyStore('service');

        // One completed trip earning 100 (10 to the admin), one scheduled pending booking earning 50 (5).
        $trip = $this->copyRow('trips', ['provider_id' => $this->rental->id, 'trip_status' => 'completed', 'scheduled' => 0, 'awaiting_deposit' => 0]);
        $this->copyRow('trip_transactions', ['provider_id' => $this->rental->id, 'trip_id' => $trip, 'store_amount' => 100, 'admin_commission' => 10, 'status' => null]);
        $booking = $this->copyRow('service_bookings', ['provider_id' => $this->service->id, 'booking_status' => 'pending', 'scheduled' => 1, 'booking_type' => 'regular', 'parent_booking_id' => null]);
        $this->copyRow('booking_transactions', ['provider_id' => $this->service->id, 'booking_id' => $booking, 'store_amount' => 50, 'admin_commission' => 5, 'status' => null]);
        $this->copyRow('vehicles', ['provider_id' => $this->rental->id]);
        $this->copyRow('services', ['store_id' => $this->service->id]);
    }

    public function test_the_cards_and_status_tiles_count_trips_and_bookings(): void
    {
        $counters = app(BusinessOverviewService::class)->counters($this->vendor, 'overall');

        $this->assertSame([2, 2, 2, 1, 1, 1, 0, 0, 0], [
            $counters['stores'], $counters['items'], $counters['orders'],
            $counters['delivered'], $counters['pending'], $counters['scheduled'],
            $counters['ongoing'], $counters['canceled'], $counters['refunded'],
        ]);

        $profile = app(BusinessOverviewService::class)->profileCounters($this->vendor);
        $this->assertSame([2, 2], [$profile['items'], $profile['orders']]);
    }

    public function test_the_earning_chart_and_its_commission_line_take_trips_and_bookings(): void
    {
        $chart = app(BusinessOverviewService::class)->earningChart($this->vendor, 'this_year');

        $this->assertSame([150.0, 15.0], [$chart['total'], $chart['commission_total']]);
        $this->assertSame(150.0, $chart['values'][now()->month - 1]);
        $this->assertSame(15.0, $chart['commission_values'][now()->month - 1]);
    }

    public function test_the_store_wise_donut_has_the_providers(): void
    {
        $earning = app(BusinessOverviewService::class)->storeWiseEarning($this->vendor, 'this_year')->pluck('earning', 'name');

        $this->assertSame([100.0, 50.0], [$earning[$this->rental->name], $earning[$this->service->name]]);
    }

    public function test_the_dashboard_and_the_app_show_them(): void
    {
        $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ])->get(route('vendor.business.dashboard', ['chart_period' => 'this_year']))
            ->assertOk()->assertSee('Commission given')->assertSee($this->rental->name);

        $headers = ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
        $this->getJson('/api/v1/vendor/business/analytics', $headers)->assertOk()
            ->assertJsonPath('content.total_orders', 2)->assertJsonPath('content.total_items', 2);
        $this->assertSame(15.0, (float) $this->getJson('/api/v1/vendor/business/earning-chart?period=this_year', $headers)->json('content.commission_total'));
    }

    private function copyStore(string $moduleType): Store
    {
        $template = Store::withoutGlobalScopes()->approved()->withModuleType($moduleType)->orderBy('id')->first()
            ?? $this->markTestSkipped("dataset needs an approved {$moduleType} store");

        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId(array_merge($raw, [
            'vendor_id' => $this->vendor->id, 'name' => ucfirst($moduleType).' overview '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999), 'email' => $moduleType.'-overview-'.Str::random(6).'@example.test',
            'slug' => $moduleType.'-overview-'.Str::random(8), 'approval_status' => Store::APPROVAL_APPROVED, 'status' => 1,
            'store_business_model' => 'commission', 'created_at' => now(), 'updated_at' => now(),
        ])));
    }

    private function copyRow(string $table, array $values): int
    {
        $row = (array) DB::table($table)->first();
        unset($row['id']);

        if (array_key_exists('slug', $row)) {
            $values['slug'] = 'overview-'.Str::random(10);
        }

        return DB::table($table)->insertGetId(array_merge($row, $values, ['created_at' => now(), 'updated_at' => now()]));
    }
}
