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
 * The wallet is the vendor's, one for all their stores, so the panel shows it at the Business
 * level only (settled 2026-11-11): no store's menu links to it, and opening a wallet page from
 * inside a store -- a bookmark, the back button, a search hit -- moves the panel to the Business
 * level first.
 */
class VendorWalletBusinessOnlyTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()->approved()->withModuleType('grocery')->orderBy('id')->first()
            ?? $this->markTestSkipped('dataset needs an approved grocery store');

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Wallet', 'l_name' => 'Owner', 'email' => 'wallet-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'login_remember_token' => Str::random(40),
        ]);

        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $this->store = Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId(array_merge($raw, [
            'vendor_id' => $this->vendor->id, 'name' => 'Wallet store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999), 'email' => 'wallet-store-'.Str::random(6).'@example.test',
            'slug' => 'wallet-store-'.Str::random(8), 'approval_status' => Store::APPROVAL_APPROVED, 'status' => 1,
            'store_business_model' => 'commission', 'created_at' => now(), 'updated_at' => now(),
        ])));
    }

    public function test_no_store_menu_links_to_the_wallet(): void
    {
        $page = $this->asOwner($this->store->id)->get(route('vendor.dashboard'))->assertOk();

        $page->assertDontSee('href="'.route('vendor.wallet.index').'"', false)
            ->assertDontSee('href="'.route('vendor.wallet-method.index').'"', false);
    }

    public function test_the_business_menu_does(): void
    {
        $this->asOwner(StoreContext::BUSINESS)->get(route('vendor.business.dashboard'))->assertOk()
            ->assertSee(route('vendor.wallet.index'), false)
            ->assertSee(route('vendor.wallet-method.index'), false);
    }

    public function test_opening_a_wallet_page_inside_a_store_moves_to_the_business_level(): void
    {
        foreach (['vendor.wallet.index', 'vendor.wallet-method.index'] as $route) {
            $this->asOwner($this->store->id)->get(route($route))->assertOk()
                ->assertSessionHas(StoreContext::SESSION_KEY, StoreContext::BUSINESS);
        }
    }

    public function test_an_employee_without_business_access_is_not_sent_round_in_circles(): void
    {
        // Wallet access but neither the Business level nor the dashboard: the wallet used to be
        // their landing page at the store level, which would now bounce straight back.
        // `wallet` is the grant key older roles carry, and the one the store-level landing checks.
        $role = EmployeeRole::forceCreate(['name' => 'wallet only', 'modules' => json_encode(['wallet']), 'status' => 1, 'store_id' => $this->store->id]);
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'Wallet', 'l_name' => 'Clerk', 'email' => 'wallet-clerk-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#1234'),
            'employee_role_id' => $role->id, 'vendor_id' => $this->vendor->id, 'store_id' => $this->store->id,
            'status' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(40),
        ]);
        $as = fn () => $this->actingAs($employee, 'vendor_employee')->withSession([
            'login_remember_token' => $employee->login_remember_token, StoreContext::SESSION_KEY => $this->store->id,
        ]);

        $as()->get(route('vendor.wallet.index'))->assertRedirect(route('vendor.dashboard'));

        $landing = $as()->get(route('vendor.dashboard'));
        $this->assertNotSame(route('vendor.wallet.index'), $landing->headers->get('Location'));
    }

    private function asOwner(int|string $level): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $level,
        ]);
    }
}
