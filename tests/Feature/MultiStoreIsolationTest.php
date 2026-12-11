<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\EmployeeRole;
use App\Models\Item;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\Order\OrderTransactionService;
use App\Services\Vendor\BusinessOverviewService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 8 of the multi-store plan: a vendor sees only their own stores, an employee only the stores
 * they are assigned to, and the Business level's figures are exactly the sum of the stores'.
 */
class MultiStoreIsolationTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $first;

    private Store $second;

    private Store $template;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->approved()->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved grocery/food/pharmacy store');
        }

        $this->template = $template;
        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Iso', 'l_name' => 'Owner', 'email' => 'iso-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $template->zone_id,
            'login_remember_token' => Str::random(40), 'auth_token' => Str::random(40),
        ]);
        $this->first = $this->copyStore();
        $this->second = $this->copyStore();
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_another_vendors_store_cannot_be_chosen_by_session_switch_or_header(): void
    {
        // A tampered session falls back to the vendor's own store.
        $this->asVendor([StoreContext::SESSION_KEY => $this->template->id])->get(route('vendor.dashboard'))->assertOk();
        $this->actingAs($this->vendor, 'vendor');
        session()->put(StoreContext::SESSION_KEY, $this->template->id);
        StoreContext::forget();
        $this->assertNotSame($this->template->id, StoreContext::id());

        // Switching to it is refused and leaves the vendor's choice as it was.
        $this->asVendor([StoreContext::SESSION_KEY => $this->first->id])->get(route('vendor.switch', $this->template->id))->assertRedirect();
        $this->assertSame($this->first->id, session(StoreContext::SESSION_KEY));

        $this->asVendor()->post(route('vendor.business.stores.active', $this->template->id))->assertNotFound();
        $this->asVendor()->delete(route('vendor.business.stores.destroy', $this->template->id))->assertNotFound();
        $this->assertNotNull(DB::table('stores')->where('id', $this->template->id)->first());

        $this->getJson('/api/v1/vendor/current-orders', $this->apiHeaders() + [StoreContext::HEADER => $this->template->id])
            ->assertForbidden()->assertJsonPath('errors.0.code', 'store');
        $this->deleteJson('/api/v1/vendor/business/stores', ['store_id' => $this->template->id], $this->apiHeaders())->assertNotFound();
    }

    public function test_an_employee_reaches_every_store_of_their_vendor_and_no_others(): void
    {
        $role = EmployeeRole::forceCreate(['name' => 'Iso '.Str::random(4), 'modules' => json_encode(['order', 'item']), 'store_id' => $this->first->id, 'vendor_id' => $this->vendor->id]);
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'Iso', 'l_name' => 'Emp', 'email' => 'iso-emp-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'), 'employee_role_id' => $role->id, 'vendor_id' => $this->vendor->id, 'store_id' => $this->first->id,
            'is_logged_in' => 1, 'login_remember_token' => Str::random(40), 'auth_token' => Str::random(40),
        ]);
        $this->actingAs($employee, 'vendor_employee');
        StoreContext::forget();

        // Every store of their own vendor (decision #25) and nothing beyond it.
        $reachable = StoreContext::accessibleStoreIds();
        $this->assertContains($this->first->id, $reachable);
        $this->assertContains($this->second->id, $reachable);
        $this->assertNotContains($this->template->id, $reachable, 'another vendor’s store is never reachable');

        $this->assertTrue(StoreContext::select($this->second->id));
        $this->assertFalse(StoreContext::select($this->template->id));

        // Reaching every store is not the same as working above them: the Business level is still
        // a role permission, and this role does not carry it (decision #26).
        $this->assertFalse(StoreContext::selectBusiness());

        $headers = ['Authorization' => 'Bearer '.$employee->auth_token, 'vendorType' => 'employee', 'Accept' => 'application/json'];
        $this->getJson('/api/v1/vendor/current-orders', $headers + [StoreContext::HEADER => $this->second->id])->assertOk();
        $this->getJson('/api/v1/vendor/current-orders', $headers + [StoreContext::HEADER => $this->first->id])->assertOk();
        $this->getJson('/api/v1/vendor/current-orders', $headers + [StoreContext::HEADER => $this->template->id])->assertForbidden();
        $this->getJson('/api/v1/vendor/business/analytics', $headers)->assertForbidden()->assertJsonPath('errors.0.code', 'business');
    }

    public function test_the_business_figures_are_the_sum_of_the_stores(): void
    {
        $orders = DB::table('orders')->whereNotNull('store_id')->orderByDesc('id')->limit(6)->pluck('id');

        if ($orders->count() < 2) {
            $this->markTestSkipped('needs a few orders to borrow');
        }

        // Half the borrowed orders (and their transactions) to each store.
        foreach ($orders->values() as $i => $orderId) {
            $store = $i % 2 ? $this->second : $this->first;
            DB::table('orders')->where('id', $orderId)->update(['store_id' => $store->id]);
            DB::table('order_transactions')->where('order_id', $orderId)->update(['store_id' => $store->id, 'vendor_id' => $this->vendor->id]);
        }
        foreach (Item::withoutGlobalScopes()->orderBy('id')->limit(3)->pluck('id') as $i => $itemId) {
            DB::table('items')->where('id', $itemId)->update(['store_id' => $i % 2 ? $this->second->id : $this->first->id]);
        }

        $overview = app(BusinessOverviewService::class);
        $counters = $overview->counters($this->vendor, 'overall');
        $perStore = fn ($table, $storeId) => DB::table($table)->where('store_id', $storeId)->count();

        $this->assertSame(2, $counters['stores']);
        $this->assertSame($perStore('orders', $this->first->id) + $perStore('orders', $this->second->id), $counters['orders']);
        $this->assertSame($perStore('items', $this->first->id) + $perStore('items', $this->second->id), $counters['items']);

        $wallets = app(OrderTransactionService::class);
        $sum = $wallets->storeWalletSummary($this->first->id)['total_earning'] + $wallets->storeWalletSummary($this->second->id)['total_earning'];
        $this->assertEqualsWithDelta($sum, $overview->earningChart($this->vendor, 'overall')['total'], 0.01);
        $this->assertEqualsWithDelta($sum, $overview->storeWiseEarning($this->vendor, 'overall')->sum('earning'), 0.05);
    }

    private function asVendor(array $session = []): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token] + $session);
    }

    private function apiHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }

    private function copyStore(): Store
    {
        $raw = (array) DB::table('stores')->where('id', $this->template->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Iso store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'iso-store-'.Str::random(6).'@example.test',
            'slug' => 'iso-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
