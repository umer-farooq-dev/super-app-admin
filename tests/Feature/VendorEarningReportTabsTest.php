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
 * The vendor panel's earning report, split by module the way the admin's
 * `admin/transactions/report/store-earning-report?tab=` is (settled 2026-10-29).
 *
 * Business level: an Order modules tab, plus a Rental and a Service tab when the addon is
 * published and the vendor has an approved provider of that kind. Each tab covers only the
 * vendor's own stores of that kind -- the module reports read `all` as every provider on the
 * platform, which is what a Business-level rental report used to show. Store level: the store's
 * module decides the report.
 */
class VendorEarningReportTabsTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $food;

    private Store $rental;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon is not published');
        }

        $food = Store::withoutGlobalScopes()->approved()->withModuleType('food')->orderBy('id')->first();
        $rental = Store::withoutGlobalScopes()->approved()->withModuleType('rental')->orderBy('id')->first();

        if (! $food || ! $rental) {
            $this->markTestSkipped('dataset needs an approved food store and an approved rental provider');
        }

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Report', 'l_name' => 'Owner', 'email' => 'report-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $food->zone_id,
            'login_remember_token' => Str::random(40),
        ]);
        $this->food = $this->copyStore($food);
        $this->rental = $this->copyStore($rental);
    }

    public function test_the_business_level_offers_an_order_and_a_rental_tab(): void
    {
        $this->asVendor()->get(route('vendor.report.store-earning-report'))
            ->assertOk()->assertSee('Order modules')->assertSee('Rental module')->assertDontSee('Service module');

        $this->asVendor()->get(route('vendor.report.store-earning-report', ['tab' => 'rental']))
            ->assertOk()->assertSee('rental-provider-earning-report', false);
    }

    public function test_a_tab_the_vendor_does_not_have_falls_back_to_the_order_report(): void
    {
        $this->asVendor()->get(route('vendor.report.store-earning-report', ['tab' => 'service']))
            ->assertOk()->assertDontSee('service-provider-earning-report', false)->assertSee('store_id', false);
    }

    public function test_a_pending_provider_gets_no_tab(): void
    {
        $this->rental->forceFill(['approval_status' => Store::APPROVAL_PENDING])->saveQuietly();

        $this->asVendor()->get(route('vendor.report.store-earning-report'))
            ->assertOk()->assertDontSee('Rental module');
    }

    public function test_the_business_level_rental_report_covers_only_the_vendors_providers(): void
    {
        $foreign = DB::table('trip_transactions')->where('provider_id', '!=', $this->rental->id)->count();

        if (! $foreign) {
            $this->markTestSkipped('dataset needs trip transactions of another provider');
        }

        $total = $this->asVendor()->getJson(route('vendor.report.earning-transactions', ['store_id' => 'all', 'filter' => 'all_time', 'type' => 'order']))
            ->assertOk()->json('transactions.total');

        $this->assertSame(0, (int) $total, 'a new vendor\'s provider has no trips; the platform\'s must not show');
    }

    public function test_the_rental_filter_lists_the_vendors_providers_only(): void
    {
        $second = $this->copyStore($this->rental);

        $this->asVendor()->get(route('vendor.report.store-earning-report', ['tab' => 'rental']))
            ->assertOk()->assertSee('All my providers')
            ->assertSee('value="'.$this->rental->id.'"', false)->assertSee('value="'.$second->id.'"', false)
            ->assertDontSee('value="'.$this->food->id.'"', false);
    }

    public function test_picking_a_provider_narrows_the_rental_report_to_it(): void
    {
        $second = $this->copyStore($this->rental);
        $tripId = DB::table('trips')->value('id');

        if (! $tripId) {
            $this->markTestSkipped('dataset needs a trip');
        }

        $row = (array) DB::table('trip_transactions')->first();
        unset($row['id']);
        DB::table('trip_transactions')->insert(array_merge($row, ['provider_id' => $second->id, 'created_at' => now(), 'updated_at' => now()]));

        $total = fn (mixed $storeId) => (int) $this->asVendor()
            ->getJson(route('vendor.report.earning-transactions', ['store_id' => $storeId, 'filter' => 'all_time', 'type' => 'order']))
            ->assertOk()->json('transactions.total');

        $this->assertSame(1, $total('all'));
        $this->assertSame(1, $total($second->id));
        $this->assertSame(0, $total($this->rental->id));
        // Another vendor's provider is not a pick: it falls back to the vendor's own.
        $this->assertSame(1, $total(DB::table('stores')->whereNotIn('vendor_id', [$this->vendor->id])->value('id')));
    }

    public function test_the_order_report_leaves_rental_providers_to_their_tab(): void
    {
        $ids = app(\App\Services\Vendor\VendorEarningReportService::class)->orderStoreIds([$this->food->id, $this->rental->id]);

        $this->assertSame([$this->food->id], $ids);
    }

    public function test_a_rental_store_opens_its_own_report_at_the_store_level(): void
    {
        $this->asVendor([StoreContext::SESSION_KEY => $this->rental->id])
            ->get(route('vendor.report.store-earning-report', ['filter' => 'this_year']))
            ->assertRedirect(route('vendor.report.earning-report', ['filter' => 'this_year']));
    }

    public function test_a_food_store_keeps_the_order_report_at_the_store_level(): void
    {
        $this->asVendor([StoreContext::SESSION_KEY => $this->food->id])
            ->get(route('vendor.report.store-earning-report'))
            ->assertOk()->assertDontSee('Rental module');
    }

    private function asVendor(array $session = []): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession($session + ['login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS]);
    }

    private function copyStore(Store $template): Store
    {
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Report store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'report-store-'.Str::random(6).'@example.test',
            'slug' => 'report-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            // A copied subscription store would have no plan row, and the plan check would turn it away.
            'store_business_model' => 'commission',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
