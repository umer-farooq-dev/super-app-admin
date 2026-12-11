<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `api/v1/vendor/profile` carries the selected store's earning as one object (settled 2026-11-14):
 * `earning: {today, this_week, this_month}`, from that store's own sales -- order transactions for
 * a shop, trip transactions for a rental provider, booking transactions for a service provider.
 * A rental store used to fall through to its (empty) order figures and show 0.
 */
class VendorProfileEarningTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Earning', 'l_name' => 'Probe', 'email' => 'earning-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'auth_token' => Str::random(40),
        ]);
    }

    public function test_a_shop_gets_its_order_earning(): void
    {
        $store = $this->copyStore('grocery');
        $order = DB::table('orders')->value('id') ?? $this->markTestSkipped('dataset needs an order');

        $this->transaction('order_transactions', ['store_id' => $store, 'vendor_id' => $this->vendor->id, 'order_id' => $order, 'status' => null]);

        $this->assertEarning($store);
    }

    public function test_a_rental_provider_gets_its_trip_earning(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon must be published');
        }

        $store = $this->copyStore('rental');
        $this->transaction('trip_transactions', ['provider_id' => $store, 'vendor_id' => $this->vendor->id, 'status' => null]);

        $this->assertEarning($store);
    }

    public function test_a_service_provider_gets_its_booking_earning(): void
    {
        if (! addon_published_status('Service')) {
            $this->markTestSkipped('the Service addon must be published');
        }

        $store = $this->copyStore('service');
        $booking = DB::table('service_bookings')->value('id') ?? $this->markTestSkipped('dataset needs a service booking');

        // Service earning joins the booking, so each row needs its own.
        $this->transaction('booking_transactions', ['provider_id' => $store, 'vendor_id' => $this->vendor->id, 'status' => null], fn () => $this->copyRow('service_bookings', ['provider_id' => $store], $booking));

        $this->assertEarning($store);
    }

    /** Today 40, two months ago 60 (so in neither this week nor this month). */
    private function transaction(string $table, array $values, ?\Closure $booking = null): void
    {
        $from = DB::table($table)->value('id') ?? $this->markTestSkipped("dataset needs a row in {$table}");

        foreach ([[40, now()], [60, now()->subMonthsNoOverflow(2)]] as [$amount, $at]) {
            $id = $this->copyRow($table, $values + ['store_amount' => $amount] + ($booking ? ['booking_id' => $booking()] : []), $from);
            DB::table($table)->where('id', $id)->update(['created_at' => $at, 'updated_at' => $at]);
        }
    }

    private function assertEarning(int $store): void
    {
        $content = $this->getJson('/api/v1/vendor/profile', [
            'Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner',
            'Accept' => 'application/json', StoreContext::HEADER => (string) $store,
        ])->assertOk()->json('content');

        $this->assertEquals(['today' => 40, 'this_week' => 40, 'this_month' => 40], $content['earning']);
        $this->assertEquals(100, $content['total_earning']);
        $this->assertEquals([$content['todays_earning'], $content['this_week_earning'], $content['this_month_earning']], array_values($content['earning']));
    }

    private function copyStore(string $moduleType): int
    {
        $template = Store::withoutGlobalScopes()->approved()->withModuleType($moduleType)->orderBy('id')->first()
            ?? $this->markTestSkipped("dataset needs an approved {$moduleType} store");

        return $this->copyRow('stores', [
            'vendor_id' => $this->vendor->id, 'name' => ucfirst($moduleType).' earning '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999), 'email' => $moduleType.'-earning-'.Str::random(6).'@example.test',
            'slug' => $moduleType.'-earning-'.Str::random(8), 'approval_status' => Store::APPROVAL_APPROVED, 'status' => 1,
            'store_business_model' => 'commission',
        ], $template->id);
    }

    private function copyRow(string $table, array $values, mixed $fromId): int
    {
        $row = (array) DB::table($table)->where('id', $fromId)->first();
        unset($row['id']);

        return DB::table($table)->insertGetId(array_merge($row, ['created_at' => now(), 'updated_at' => now()], $values));
    }
}
