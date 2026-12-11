<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\EmployeeRole;
use App\Models\Store;
use App\Models\StoreWallet;
use App\Models\SubscriptionPackage;
use App\Models\SubscriptionTransaction;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Models\WithdrawRequest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 0 of the multi-store plan (Documentation/multi-store/multi-store-implementation.md):
 * every vendor route that takes a store, withdraw request or transaction id from the request
 * must refuse one that is not the panel's own. Each case here was reachable with a crafted id before the fix.
 */
class VendorOwnershipGuardTest extends TestCase
{
    use DatabaseTransactions;

    private Store $store;

    private Vendor $vendor;

    private Store $foreignStore;

    protected function setUp(): void
    {
        parent::setUp();

        $store = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereNotIn('module_type', ['rental', 'service', 'parcel', 'ride-share']))
            ->whereHas('vendor', fn ($q) => $q->where('status', 1))
            ->where('status', 1)
            ->where('store_business_model', 'commission')
            ->first();

        if (! $store) {
            $this->markTestSkipped('dataset has no active commission store with an approved vendor');
        }

        $foreign = Store::withoutGlobalScopes()
            ->where('vendor_id', '!=', $store->vendor_id)
            ->where('store_business_model', '!=', 'none')
            // Live: an unapproved commission store may legitimately re-send commission without a
            // token (SubscriptionController::mayChoosePlan), which is not the takeover tested here.
            ->where('status', 1)
            ->first();

        if (! $foreign) {
            $this->markTestSkipped('dataset has no second vendor');
        }

        $this->store = $store;
        $this->vendor = Vendor::findOrFail($store->vendor_id);
        $this->foreignStore = $foreign;
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_switch_to_commission_refuses_a_foreign_store(): void
    {
        $before = $this->foreignStore->store_business_model;

        $this->asVendor()
            ->post(route('vendor.subscriptionackage.switchToCommission', $this->foreignStore->id))
            ->assertNotFound();

        $this->assertSame($before, $this->foreignStore->fresh()->store_business_model);
    }

    public function test_package_view_refuses_a_foreign_store(): void
    {
        $package = SubscriptionPackage::query()->first();

        if (! $package) {
            $this->markTestSkipped('dataset has no subscription package');
        }

        $this->asVendor()
            ->get(route('vendor.subscriptionackage.packageView', [$package->id, $this->foreignStore->id]))
            ->assertNotFound();
    }

    public function test_package_buy_refuses_a_foreign_store(): void
    {
        $this->asVendor()
            ->post(route('vendor.subscriptionackage.packageBuy'), [
                'package_id' => 1,
                'store_id' => $this->foreignStore->id,
                'payment_gateway' => 'wallet',
            ])
            ->assertNotFound();
    }

    public function test_invoice_refuses_a_foreign_transaction(): void
    {
        $transaction = SubscriptionTransaction::query()->where('store_id', '!=', $this->store->id)->first();

        if (! $transaction) {
            $this->markTestSkipped('dataset has no subscription transaction of another store');
        }

        $this->asVendor()
            ->get(route('vendor.subscriptionackage.invoice', $transaction->id))
            ->assertNotFound();
    }

    public function test_store_bound_settings_routes_refuse_a_foreign_store(): void
    {
        $foreign = $this->foreignStore->id;

        $this->asVendor()->post(route('vendor.business-settings.update-setup', $foreign), ['minimum_order' => 5])->assertNotFound();
        $this->asVendor()->post(route('vendor.business-settings.update-stock-setup', $foreign))->assertNotFound();
        $this->asVendor()->post(route('vendor.business-settings.update-meta-data', $foreign), ['meta_title' => 'x'])->assertNotFound();
        $this->asVendor()->get(route('vendor.business-settings.toggle-settings', [$foreign, 1, 'take_away']))->assertNotFound();
        $this->asVendor()->get(route('vendor.business-settings.website-builder-status', [$foreign, 1]))->assertNotFound();
    }

    public function test_toggle_settings_refuses_a_column_the_panel_does_not_offer(): void
    {
        $before = $this->store->comission;

        $this->asVendor()
            ->get(route('vendor.business-settings.toggle-settings', [$this->store->id, 0, 'comission']))
            ->assertNotFound();

        $this->assertEquals($before, $this->store->fresh()->comission);
    }

    public function test_toggle_settings_still_works_for_an_offered_switch(): void
    {
        $this->store->forceFill(['delivery' => 1, 'take_away' => 1])->saveQuietly();

        $this->asVendor()
            ->get(route('vendor.business-settings.toggle-settings', [$this->store->id, 0, 'take_away']))
            ->assertRedirect();

        $this->assertSame(0, (int) $this->store->fresh()->take_away);
    }

    public function test_close_request_refuses_a_foreign_withdraw_request(): void
    {
        $request = $this->makeWithdrawRequest($this->foreignStore->vendor_id, approved: 0);

        $this->asVendor()->delete(route('vendor.wallet.close-request', $request->id))->assertNotFound();

        $this->assertNotNull(WithdrawRequest::find($request->id));
    }

    public function test_close_request_refuses_an_already_decided_request(): void
    {
        $request = $this->makeWithdrawRequest($this->vendor->id, approved: 1);

        $this->asVendor()->delete(route('vendor.wallet.close-request', $request->id))->assertNotFound();

        $this->assertNotNull(WithdrawRequest::find($request->id));
    }

    public function test_collected_cash_payment_is_always_for_the_signed_in_vendor(): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'min_amount_to_pay_store'], ['value' => '1']);
        Helpers::clearBusinessSettingsCache();
        StoreWallet::updateOrCreate(['vendor_id' => $this->vendor->id], [
            'total_earning' => 100,
            'total_withdrawn' => 0,
            'pending_withdraw' => 0,
            'collected_cash' => 50,
        ]);

        // Cash in hand is the vendor's (multi-store plan, decision #17): a store id in the form
        // is ignored, so naming someone else's store cannot pay toward their wallet.
        $this->asVendor()
            ->post(route('vendor.wallet.wallet_make_payment'), [
                'store_id' => $this->foreignStore->id,
                'payment_gateway' => 'ssl_commerz',
                'amount' => 10,
            ]);

        $payment = \App\Models\PaymentRequest::where('attribute', 'store_collect_cash_payments')->latest()->first();
        $this->assertNotNull($payment);
        $this->assertSame((string) $this->vendor->id, (string) $payment->attribute_id);
    }

    public function test_api_business_plan_refuses_a_live_store_without_a_token(): void
    {
        $before = $this->foreignStore->store_business_model;

        $this->postJson('/api/v1/vendor/business_plan', [
            'store_id' => $this->foreignStore->id,
            'business_plan' => 'commission',
        ], ['Accept' => 'application/json'])->assertNotFound();

        $this->assertSame($before, $this->foreignStore->fresh()->store_business_model);
    }

    public function test_api_business_plan_refuses_another_vendors_store_with_a_token(): void
    {
        $this->ensureToken();
        $before = $this->foreignStore->store_business_model;

        $this->postJson('/api/v1/vendor/business_plan', [
            'store_id' => $this->foreignStore->id,
            'business_plan' => 'commission',
        ], $this->ownerHeaders())->assertNotFound();

        $this->assertSame($before, $this->foreignStore->fresh()->store_business_model);
    }

    public function test_api_business_plan_still_serves_a_store_awaiting_its_first_plan(): void
    {
        $this->foreignStore->forceFill(['store_business_model' => 'none'])->saveQuietly();

        $this->postJson('/api/v1/vendor/business_plan', [
            'store_id' => $this->foreignStore->id,
            'business_plan' => 'commission',
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame('commission', $this->foreignStore->fresh()->store_business_model);
    }

    public function test_api_employee_cannot_edit_or_delete_the_owner_account(): void
    {
        $role = EmployeeRole::forceCreate(['name' => 'guard probe', 'modules' => '[]', 'status' => 1, 'store_id' => $this->store->id]);
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'Guard', 'l_name' => 'Probe',
            'email' => 'guard-probe-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#1234'),
            'employee_role_id' => $role->id,
            'vendor_id' => $this->vendor->id,
            'store_id' => $this->store->id,
            'status' => 1,
            'is_logged_in' => 1,
            'auth_token' => Str::random(40),
        ]);
        $ownerName = $this->vendor->f_name;

        $headers = ['Authorization' => 'Bearer '.$employee->auth_token, 'vendorType' => 'employee', 'Accept' => 'application/json'];

        $this->putJson('/api/v1/vendor/update-profile', ['f_name' => 'Hijacked', 'l_name' => 'Owner', 'phone' => $this->vendor->phone], $headers)
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'permission');
        $this->deleteJson('/api/v1/vendor/remove-account', [], $headers)
            ->assertForbidden();

        $this->assertSame($ownerName, $this->vendor->fresh()->f_name);
        $this->assertNotNull(Vendor::find($this->vendor->id));
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token]);
    }

    private function ensureToken(): void
    {
        if (! $this->vendor->auth_token) {
            $this->vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();
        }
    }

    private function ownerHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }

    private function makeWithdrawRequest(int $vendorId, int $approved): WithdrawRequest
    {
        return WithdrawRequest::forceCreate([
            'vendor_id' => $vendorId,
            'amount' => 1,
            'approved' => $approved,
            'transaction_note' => 'guard probe',
        ]);
    }
}
