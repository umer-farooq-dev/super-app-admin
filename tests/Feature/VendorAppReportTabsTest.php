<?php

namespace Tests\Feature;

use App\Models\EmployeeRole;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The vendor app's reports, tab for tab as the panel's Business-level Earning, Expense and VAT
 * reports (settled 2026-11-11): `business/report-tabs` lists Order modules, plus Rental and
 * Service when the addon is published and the vendor has an approved provider of that kind, and
 * `earning-report`, `get-expense` and `get-tax-report` take `?tab=`. A Rental or Service tab
 * covers only the vendor's own providers -- the module reports read `all` as every provider on
 * the platform -- and with no `storeId` header the app is at the Business level, though
 * StoreContext still resolves the owner's first approved store there.
 */
class VendorAppReportTabsTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $food;

    private Store $rental;

    private Store $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental') || ! addon_published_status('Service')) {
            $this->markTestSkipped('the Rental and Service addons must be published');
        }

        $templates = collect(['food', 'rental', 'service'])->mapWithKeys(fn ($type) => [
            $type => Store::withoutGlobalScopes()->approved()->withModuleType($type)->orderBy('id')->first(),
        ]);

        if ($templates->contains(null)) {
            $this->markTestSkipped('dataset needs an approved food store, rental provider and service provider');
        }

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Report', 'l_name' => 'App', 'email' => 'report-app-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $templates['food']->zone_id,
            'auth_token' => Str::random(40),
        ]);
        $this->food = $this->copyStore($templates['food']);
        $this->rental = $this->copyStore($templates['rental']);
        $this->service = $this->copyStore($templates['service']);
    }

    public function test_the_tabs_list_each_kind_with_its_own_stores(): void
    {
        $tabs = collect($this->getJson('/api/v1/vendor/business/report-tabs', $this->headers())->assertOk()->json('content.tabs'))
            ->mapWithKeys(fn ($tab) => [$tab['key'] => array_column($tab['stores'], 'id')]);

        $this->assertSame([
            'order' => [$this->food->id],
            'rental' => [$this->rental->id],
            'service' => [$this->service->id],
        ], $tabs->all());
    }

    public function test_a_pending_provider_gets_no_tab_and_its_report_is_refused(): void
    {
        $this->service->forceFill(['approval_status' => Store::APPROVAL_PENDING])->saveQuietly();

        $keys = array_column($this->getJson('/api/v1/vendor/business/report-tabs', $this->headers())->json('content.tabs'), 'key');
        $this->assertSame(['order', 'rental'], $keys);

        foreach (['earning-report?tab=service', 'get-expense?tab=service&from=2020-01-01&to=2030-01-01', 'get-tax-report?tab=service&from=01/01/2020&to=01/01/2030'] as $path) {
            $this->getJson('/api/v1/vendor/'.$path, $this->headers())
                ->assertForbidden()->assertJsonPath('errors.0.code', 'tab');
        }
    }

    public function test_the_business_level_rental_and_service_earning_cover_the_vendors_providers_only(): void
    {
        if (! DB::table('trip_transactions')->exists() || ! DB::table('booking_transactions')->exists()) {
            $this->markTestSkipped('dataset needs trip and booking transactions of other providers');
        }

        foreach (['rental', 'service'] as $tab) {
            $report = $this->getJson("/api/v1/vendor/earning-report?tab={$tab}&filter=all_time", $this->headers())->assertOk();

            $this->assertArrayHasKey('earning_breakdown', $report->json('content'), "{$tab} answers with its module's report");
            $this->assertSame(0, (int) $report->json('content.total_size'), "a new vendor's {$tab} provider has no transactions; the platform's must not show");
        }
    }

    public function test_the_rental_earning_narrows_to_the_picked_provider(): void
    {
        $second = $this->copyStore($this->rental);
        $row = (array) DB::table('trip_transactions')->first() ?: $this->markTestSkipped('dataset needs a trip transaction');
        unset($row['id']);
        DB::table('trip_transactions')->insert(array_merge($row, ['provider_id' => $second->id, 'created_at' => now(), 'updated_at' => now()]));

        $total = fn (mixed $storeId) => (int) $this->getJson("/api/v1/vendor/earning-report?tab=rental&filter=all_time&store_id={$storeId}", $this->headers())
            ->assertOk()->json('content.total_size');

        $this->assertSame(1, $total('all'));
        $this->assertSame(1, $total($second->id));
        $this->assertSame(0, $total($this->rental->id));
        // Another vendor's provider is not a pick: it falls back to the vendor's own.
        $this->assertSame(1, $total(DB::table('stores')->where('vendor_id', '!=', $this->vendor->id)->value('id')));
    }

    public function test_each_expense_tab_holds_its_own_stores_rows(): void
    {
        $ids = [];
        foreach (['order' => $this->food, 'rental' => $this->rental, 'service' => $this->service] as $tab => $store) {
            $ids[$tab] = DB::table('expenses')->insertGetId([
                'type' => 'coupon_discount', 'amount' => 10, 'created_by' => 'vendor', 'store_id' => $store->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach ($ids as $tab => $id) {
            $rows = $this->getJson("/api/v1/vendor/get-expense?tab={$tab}&from=2020-01-01&to=2030-01-01", $this->headers())
                ->assertOk()->json('content.data');

            $this->assertSame([$id], array_column($rows, 'id'), "the {$tab} tab");
        }
    }

    public function test_the_business_level_rental_and_service_vat_reports_answer(): void
    {
        // A new vendor's providers have no trips or bookings; the platform's must not count.
        foreach (['rental', 'service'] as $tab) {
            $report = $this->getJson("/api/v1/vendor/get-tax-report?tab={$tab}&from=01/01/2020&to=01/01/2030", $this->headers())->assertOk();

            $this->assertSame([0, 0.0], [$report->json('content.totalOrders'), (float) $report->json('content.totalTax')], "the {$tab} tab");
        }
    }

    public function test_with_no_tab_an_older_app_keeps_the_report_it_had(): void
    {
        foreach ([$this->food, $this->rental, $this->service] as $store) {
            $ids[] = DB::table('expenses')->insertGetId([
                'type' => 'coupon_discount', 'amount' => 10, 'created_by' => 'vendor', 'store_id' => $store->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $rows = $this->getJson('/api/v1/vendor/get-expense?from=2020-01-01&to=2030-01-01', $this->headers())->assertOk()->json('content.data');
        $this->assertEqualsCanonicalizing($ids, array_column($rows, 'id'), 'every store, as before the tabs');

        $this->getJson('/api/v1/vendor/earning-report?filter=all_time', $this->headers())
            ->assertOk()->assertJsonStructure(['content' => ['summary', 'data', 'pagination']]);
    }

    public function test_the_order_vat_tab_narrowed_to_a_provider_reports_nothing(): void
    {
        // The pick is the vendor's own, so it passes; the Order tab then drops it, leaving no store.
        $this->getJson("/api/v1/vendor/get-tax-report?tab=order&from=01/01/2020&to=01/01/2030&store_id={$this->rental->id}", $this->headers())
            ->assertOk()->assertJsonPath('content.pagination.total', 0);
    }

    public function test_the_rental_endpoint_itself_covers_the_vendors_providers_with_no_header(): void
    {
        $row = (array) DB::table('trip_transactions')->first() ?: $this->markTestSkipped('dataset needs a trip transaction');
        unset($row['id']);
        DB::table('trip_transactions')->insert(array_merge($row, ['provider_id' => $this->rental->id, 'created_at' => now(), 'updated_at' => now()]));

        // Without the header the request still resolves a store -- the vendor's first, the food one.
        $this->getJson('/api/v1/rental/vendor/get-earning-report?filter=all_time', $this->headers())
            ->assertOk()->assertJsonPath('content.total_size', 1);
    }

    public function test_an_employee_without_report_access_gets_no_rental_report(): void
    {
        $role = EmployeeRole::forceCreate(['name' => 'no reports', 'modules' => '[]', 'status' => 1, 'store_id' => $this->food->id]);
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'No', 'l_name' => 'Reports', 'email' => 'no-reports-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#1234'),
            'employee_role_id' => $role->id, 'vendor_id' => $this->vendor->id, 'store_id' => $this->food->id,
            'status' => 1, 'is_logged_in' => 1, 'auth_token' => Str::random(40),
        ]);
        $headers = ['Authorization' => 'Bearer '.$employee->auth_token, 'vendorType' => 'employee', 'Accept' => 'application/json'];

        // The same answer its own route gives, which checks `report` permission.
        $this->getJson('/api/v1/rental/vendor/get-earning-report?filter=all_time', $headers)->assertForbidden();
        $this->getJson('/api/v1/vendor/earning-report?tab=rental&filter=all_time', $headers)
            ->assertForbidden()->assertJsonPath('errors.0.code', 'permission');
    }

    public function test_a_rental_store_gets_its_own_report_at_the_store_level(): void
    {
        $this->getJson('/api/v1/vendor/earning-report?filter=all_time', $this->headers() + [StoreContext::HEADER => $this->rental->id])
            ->assertOk()->assertJsonStructure(['content' => ['earning_breakdown', 'total_size']]);

        $this->getJson('/api/v1/vendor/earning-report?filter=all_time', $this->headers() + [StoreContext::HEADER => $this->food->id])
            ->assertOk()->assertJsonStructure(['content' => ['summary', 'data', 'pagination']]);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }

    private function copyStore(Store $template): Store
    {
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Report app store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'report-app-store-'.Str::random(6).'@example.test',
            'slug' => 'report-app-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'store_business_model' => 'commission',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
