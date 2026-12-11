<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Admin\StoreDisbursementController;
use App\Models\Admin;
use App\Models\Disbursement;
use App\Models\DisbursementDetails;
use App\Models\DisbursementWithdrawalMethod;
use App\Models\Store;
use App\Models\StoreWallet;
use App\Models\Vendor;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawRequest;
use App\Models\OrderTransaction;
use App\Models\StoreSubscription;
use App\Models\SubscriptionBillingAndRefundHistory;
use App\Models\SubscriptionPackage;
use App\Models\SubscriptionTransaction;
use App\Services\Order\OrderTransactionService;
use App\Services\Payment\AccountTransactionService;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\Store\StoreApprovalService;
use App\Services\Vendor\VendorApprovalService;
use App\Services\Vendor\VendorCashLimitService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 4 of the multi-store plan: one wallet per vendor, so payout methods, payouts and the
 * cash-in-hand limit are the vendor's, while plans are per store
 * (Documentation/multi-store/multi-store-implementation.md §2.4).
 */
class VendorFinanceTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $first;

    private Store $second;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->approved()->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved grocery/food/pharmacy store');
        }

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Finance', 'l_name' => 'Probe', 'email' => 'finance-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $template->zone_id,
            'login_remember_token' => Str::random(40),
        ]);
        $this->first = $this->copyStore($template);
        $this->second = $this->copyStore($template);
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_a_payout_method_saved_in_one_store_is_the_vendors(): void
    {
        $method = WithdrawalMethod::ofStatus(1)->first();

        if (! $method) {
            $this->markTestSkipped('no active withdrawal method');
        }

        $fields = collect($method->method_fields)->pluck('input_name')->mapWithKeys(fn ($name) => [$name => 'x'])->all();
        $this->asVendor($this->first)->post(route('vendor.wallet-method.store'), ['withdraw_method' => $method->id] + $fields)->assertRedirect();

        $row = DisbursementWithdrawalMethod::where('vendor_id', $this->vendor->id)->firstOrFail();
        $this->assertNull($row->store_id);

        // Seen, and made default, from the other store.
        $this->asVendor($this->second)->get(route('vendor.wallet-method.index'))->assertOk()->assertSee($row->method_name);
        $this->asVendor($this->second)->get(route('vendor.wallet-method.default', ['id' => $row->id, 'default' => 1]))->assertRedirect();
        $this->assertTrue((bool) $row->fresh()->is_default);
    }

    public function test_a_vendor_with_two_stores_is_paid_once(): void
    {
        $method = $this->defaultMethod();
        StoreWallet::create(['vendor_id' => $this->vendor->id, 'total_earning' => 1000, 'total_withdrawn' => 100, 'pending_withdraw' => 0, 'collected_cash' => 50]);
        Helpers::clearBusinessSettingsCache();

        app(StoreDisbursementController::class)->generate_disbursement();

        $lines = DisbursementDetails::where('vendor_id', $this->vendor->id)->get();
        $this->assertCount(1, $lines);
        $this->assertEquals(850, $lines[0]->disbursement_amount);
        $this->assertSame($method->id, $lines[0]->payment_method);
        $this->assertNull($lines[0]->store_id);
        $this->assertEquals(850, StoreWallet::where('vendor_id', $this->vendor->id)->value('pending_withdraw'));

        // A second run finds nothing left to pay.
        app(StoreDisbursementController::class)->generate_disbursement();
        $this->assertSame(1, DisbursementDetails::where('vendor_id', $this->vendor->id)->count());
    }

    public function test_completing_a_payout_moves_it_from_pending_to_withdrawn(): void
    {
        $this->defaultMethod();
        StoreWallet::create(['vendor_id' => $this->vendor->id, 'total_earning' => 500, 'total_withdrawn' => 0, 'pending_withdraw' => 0, 'collected_cash' => 0]);
        app(StoreDisbursementController::class)->generate_disbursement();
        $line = DisbursementDetails::where('vendor_id', $this->vendor->id)->firstOrFail();

        $admin = Admin::where('role_id', 1)->firstOrFail();
        $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token])
            ->get(route('admin.transactions.store-disbursement.status', ['disbursement_id' => $line->disbursement_id, 'vendor_ids' => [$this->vendor->id], 'status' => 'completed']))
            ->assertOk()->assertJson(['status' => 'success']);

        $wallet = StoreWallet::where('vendor_id', $this->vendor->id)->first();
        $this->assertEquals(0, $wallet->pending_withdraw);
        $this->assertEquals(500, $wallet->total_withdrawn);

        foreach ([
            route('admin.transactions.store-disbursement.view', $line->disbursement_id),
            route('admin.transactions.store-disbursement.view', [$line->disbursement_id, 'store_id' => $this->second->id]),
            route('admin.store.view', [$this->second->id, 'tab' => 'disbursements', 'module_id' => $this->second->module_id]),
            route('admin.transactions.report.disbursement_report', ['tab' => 'store', 'store_id' => $this->first->id]),
        ] as $url) {
            $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token])
                ->get($url)->assertOk()->assertSee($this->vendor->email !== '' ? 'Finance' : '');
        }

        $this->asVendor($this->second)->get(route('vendor.wallet.getDisbursementList'))->assertOk()->assertSee('#'.$line->disbursement_id, false);
    }

    public function test_over_the_cash_limit_every_store_is_suspended_and_paying_restores_them(): void
    {
        $this->setting('cash_in_hand_overflow_store', '1');
        $this->setting('cash_in_hand_overflow_store_amount', '100');
        $wallet = StoreWallet::create(['vendor_id' => $this->vendor->id, 'total_earning' => 10, 'total_withdrawn' => 0, 'pending_withdraw' => 0, 'collected_cash' => 500]);

        app(AccountTransactionService::class)->recordCashCollection(450, 'store', $this->vendor->id, 50, 'order');
        $this->assertStores(status: 0, suspended: 1);

        // Switching the vendor off and on does not bring them back while the cash is owed.
        app(VendorApprovalService::class)->setActive($this->vendor->fresh(), false);
        app(VendorApprovalService::class)->setActive($this->vendor->fresh(), true);
        $this->assertStores(status: 0, suspended: 1);

        $wallet->update(['collected_cash' => 0]);
        app(VendorCashLimitService::class)->enforce($this->vendor->id);
        $this->assertStores(status: 1, suspended: 0);
    }

    public function test_the_raw_cash_limit_applies_even_with_withdrawable_balance_remaining(): void
    {
        $this->setting('cash_in_hand_overflow_store', '1');
        $this->setting('cash_in_hand_overflow_store_amount', '100');
        $wallet = StoreWallet::create([
            'vendor_id' => $this->vendor->id,
            'total_earning' => 500,
            'total_withdrawn' => 0,
            'pending_withdraw' => 0,
            'collected_cash' => 150,
        ]);

        $this->assertGreaterThan(0, $wallet->balance, 'the vendor still has withdrawable balance');

        app(VendorCashLimitService::class)->enforce($this->vendor->id);
        $this->assertStores(status: 0, suspended: 1);

        $wallet->update(['collected_cash' => 50]);
        app(VendorCashLimitService::class)->enforce($this->vendor->id);
        $this->assertStores(status: 1, suspended: 0);
    }

    public function test_paying_while_the_vendor_is_off_hands_the_stores_to_the_vendor_switch(): void
    {
        $this->setting('cash_in_hand_overflow_store', '1');
        $this->setting('cash_in_hand_overflow_store_amount', '100');
        $wallet = StoreWallet::create(['vendor_id' => $this->vendor->id, 'total_earning' => 10, 'total_withdrawn' => 0, 'pending_withdraw' => 0, 'collected_cash' => 500]);
        app(VendorCashLimitService::class)->enforce($this->vendor->id);
        app(VendorApprovalService::class)->setActive($this->vendor->fresh(), false);

        $wallet->update(['collected_cash' => 0]);
        app(VendorCashLimitService::class)->enforce($this->vendor->id);
        $this->assertStores(status: 0, suspended: 0);

        app(VendorApprovalService::class)->setActive($this->vendor->fresh(), true);
        $this->assertStores(status: 1, suspended: 0);
    }

    public function test_a_denied_store_gets_its_paid_plan_back_once(): void
    {
        [$pending, $plan] = $this->pendingStoreWithPaidPlan(300);

        app(StoreApprovalService::class)->deny($pending, 'no');
        app(StoreApprovalService::class)->deny($pending->fresh(), 'still no');

        $this->assertEquals(300, StoreWallet::where('vendor_id', $this->vendor->id)->value('total_earning'));
        $this->assertSame(1, (int) $plan->fresh()->is_canceled);
        $this->assertSame(1, SubscriptionBillingAndRefundHistory::where('store_id', $pending->id)->where('transaction_type', 'refund')->count());
    }

    public function test_deleting_an_approved_store_does_not_refund_an_old_plan(): void
    {
        [$store, $plan] = $this->pendingStoreWithPaidPlan(300);
        $plan->update(['expiry_date' => now()->subMonth()->format('Y-m-d')]);
        DB::table('stores')->where('id', $store->id)->update(['approval_status' => Store::APPROVAL_APPROVED, 'status' => 1, 'store_business_model' => 'commission']);

        app(StoreSubscriptionService::class)->refundOnRemoval(Store::withoutGlobalScopes()->findOrFail($store->id));

        $this->assertNull(StoreWallet::where('vendor_id', $this->vendor->id)->value('total_earning'));
    }

    /**
     * The public sign-up's plan steps are gone: registration creates the account and nothing else
     * (multi-store plan, decision #1), and `restaurant.business_plan` / `.payment` went with the
     * rest of that flow — which is why this case used to die on an undefined route. Both halves
     * are worth holding: those routes stay gone, and the plan step the panel has instead refuses a
     * store this vendor does not own. Whether the refusal comes from route binding or from
     * StoreController::authorizeStore, the store must be unchanged.
     */
    public function test_the_plan_steps_cannot_change_someone_elses_store(): void
    {
        $routes = app('router')->getRoutes();
        $this->assertFalse($routes->hasNamedRoute('restaurant.business_plan'), 'the public plan step must stay gone');
        $this->assertFalse($routes->hasNamedRoute('restaurant.payment'), 'the public payment step must stay gone');

        $foreign = Store::withoutGlobalScopes()->where('vendor_id', '!=', $this->vendor->id)->orderBy('id')->first();

        if (! $foreign) {
            $this->markTestSkipped('dataset needs a store owned by another vendor');
        }

        $before = DB::table('stores')->where('id', $foreign->id)->value('store_business_model');

        $this->asVendor($this->first)
            ->post(route('vendor.business.stores.save-plan', $foreign->id), ['business_plan' => 'commission'])
            ->assertNotFound();

        $this->assertSame($before, DB::table('stores')->where('id', $foreign->id)->value('store_business_model'));
    }

    public function test_the_plan_period_starts_at_approval(): void
    {
        [$pending, $plan] = $this->pendingStoreWithPaidPlan(300);
        $this->assertNull($plan->expiry_date_parsed);

        app(StoreApprovalService::class)->approve($pending->fresh());

        $plan->refresh();
        $this->assertSame(1, (int) $plan->status);
        $this->assertSame(now()->addDays(30)->format('Y-m-d'), $plan->expiry_date_parsed->format('Y-m-d'));
        $this->assertSame(1, (int) DB::table('stores')->where('id', $pending->id)->value('status'));
    }

    public function test_buying_a_plan_for_a_store_awaiting_approval_holds_it(): void
    {
        $package = SubscriptionPackage::withoutGlobalScopes()->where('status', 1)->first();

        if (! $package) {
            $this->markTestSkipped('no subscription package');
        }

        $pending = $this->copyStore($this->first, ['approval_status' => Store::APPROVAL_PENDING, 'status' => 0]);
        app(StoreSubscriptionService::class)->applyPlan($pending->id, $package->id, 'manual_payment_by_admin', reference: 'manual_payment_by_admin', type: 'renew');

        $plan = StoreSubscription::where('store_id', $pending->id)->latest('id')->firstOrFail();
        $this->assertNull($plan->expiry_date);
        $this->assertSame(0, (int) $plan->status);
        $this->assertSame(0, (int) DB::table('stores')->where('id', $pending->id)->value('status'), 'not switched on before approval');
    }

    public function test_each_store_has_its_own_share_of_the_wallet(): void
    {
        $storeId = DB::table('order_transactions')->whereNotNull('store_id')->value('store_id');

        if (! $storeId) {
            $this->markTestSkipped('no store order transactions');
        }

        $expected = (float) OrderTransaction::NotRefunded()->where('store_id', $storeId)->sum('store_amount');
        $this->assertEqualsWithDelta($expected, app(OrderTransactionService::class)->storeWalletSummary($storeId)['total_earning'], 0.01);

        $this->asVendor($this->second)->get(route('vendor.wallet.index'))->assertOk()->assertSee($this->second->name);
        $admin = Admin::where('role_id', 1)->firstOrFail();
        $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token])
            ->get(route('admin.store.view', [$this->second->id, 'module_id' => $this->second->module_id]))->assertOk();
    }

    private function pendingStoreWithPaidPlan(float $paid): array
    {
        $package = SubscriptionPackage::withoutGlobalScopes()->first();

        if (! $package) {
            $this->markTestSkipped('no subscription package');
        }

        $pending = $this->copyStore($this->first, ['approval_status' => Store::APPROVAL_PENDING, 'status' => 0, 'store_business_model' => 'subscription']);
        $plan = StoreSubscription::create([
            'store_id' => $pending->id, 'package_id' => $package->id, 'expiry_date' => null, 'validity' => 30,
            'max_order' => 'unlimited', 'max_product' => 'unlimited', 'pos' => 1, 'mobile_app' => 1, 'chat' => 1,
            'review' => 1, 'self_delivery' => 1, 'status' => 0, 'is_trial' => 0, 'is_canceled' => 0, 'total_package_renewed' => 0,
        ]);
        SubscriptionTransaction::create([
            'store_id' => $pending->id, 'package_id' => $package->id, 'store_subscription_id' => $plan->id, 'price' => $paid,
            'validity' => 30, 'paid_amount' => $paid, 'payment_status' => 'success', 'payment_method' => 'wallet_payment_by_vendor',
            'reference' => 'wallet_payment_by_vendor', 'created_by' => 'Store', 'package_details' => [],
        ]);

        return [Store::withoutGlobalScopes()->findOrFail($pending->id), $plan];
    }

    private function assertStores(int $status, int $suspended): void
    {
        foreach ([$this->first, $this->second] as $store) {
            $row = DB::table('stores')->where('id', $store->id)->first();
            $this->assertSame([$status, $suspended], [(int) $row->status, (int) $row->suspended_for_cash], 'store '.$store->id);
        }
    }

    private function setting(string $key, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        Helpers::clearBusinessSettingsCache();
    }

    private function defaultMethod(): DisbursementWithdrawalMethod
    {
        $method = WithdrawalMethod::query()->first();

        if (! $method) {
            $this->markTestSkipped('no withdrawal method');
        }

        return DisbursementWithdrawalMethod::create([
            'vendor_id' => $this->vendor->id, 'withdrawal_method_id' => $method->id, 'method_name' => $method->method_name,
            'method_fields' => json_encode([]), 'is_default' => 1,
        ]);
    }

    /**
     * A pending request holds its amount, so the next one cannot claim it again.
     *
     * `StoreWallet::balance` is an ACCESSOR, not a column —
     * total_earning - (total_withdrawn + pending_withdraw + collected_cash) — so the request check
     * nets off both pending requests and cash in hand on its own. This pins that, because nothing
     * covered it and the accessor is easy to mistake for a stored figure.
     */
    public function test_a_second_withdraw_request_cannot_claim_the_held_amount(): void
    {
        $method = WithdrawalMethod::ofStatus(1)->first();

        if (! $method) {
            $this->markTestSkipped('no active withdrawal method');
        }

        // No 'balance' key: it is computed, not stored.
        $wallet = StoreWallet::create([
            'vendor_id' => $this->vendor->id,
            'total_earning' => 100, 'total_withdrawn' => 0, 'pending_withdraw' => 0,
            'collected_cash' => 0,
        ]);
        $this->assertEquals(100, $wallet->balance, 'the accessor starts at the full earnings');

        $fields = collect($method->method_fields)->pluck('input_name')->mapWithKeys(fn ($name) => [$name => 'x'])->all();
        $request = fn () => $this->asVendor($this->first)->post(
            route('vendor.wallet.withdraw-request'),
            ['withdraw_method' => $method->id, 'amount' => 100] + $fields
        );

        $request()->assertRedirect();
        $this->assertSame(1, WithdrawRequest::where('vendor_id', $this->vendor->id)->count());
        $this->assertEquals(100, $wallet->fresh()->pending_withdraw);

        // The whole withdrawable amount is already waiting on a decision, so there is none left.
        $request()->assertRedirect();
        $this->assertSame(1, WithdrawRequest::where('vendor_id', $this->vendor->id)->count(), 'the held amount must not be claimed twice');
        $this->assertEquals(100, $wallet->fresh()->pending_withdraw);
    }

    public function test_vendor_can_enter_a_partial_cash_payment_from_the_configured_minimum(): void
    {
        $this->setting('min_amount_to_pay_store', '20');
        StoreWallet::create([
            'vendor_id' => $this->vendor->id,
            'total_earning' => 200,
            'total_withdrawn' => 0,
            'pending_withdraw' => 0,
            'collected_cash' => 100,
        ]);

        $this->asVendor($this->first)
            ->get(route('vendor.wallet.index'))
            ->assertOk()
            ->assertSee('id="cash-payment-amount"', false)
            ->assertSee('name="amount"', false)
            ->assertSee('min="20"', false)
            ->assertSee('max="100"', false);
    }

    public function test_cash_payment_amount_must_stay_between_the_minimum_and_cash_in_hand(): void
    {
        $this->setting('min_amount_to_pay_store', '20');
        StoreWallet::create([
            'vendor_id' => $this->vendor->id,
            'total_earning' => 200,
            'total_withdrawn' => 0,
            'pending_withdraw' => 0,
            'collected_cash' => 100,
        ]);

        $route = route('vendor.wallet.wallet_make_payment');
        $payload = ['payment_gateway' => 'ssl_commerz'];

        $this->asVendor($this->first)->post($route, $payload + ['amount' => 19])
            ->assertStatus(403)->assertJsonPath('errors.0.code', 'amount');
        $this->asVendor($this->first)->post($route, $payload + ['amount' => 101])
            ->assertStatus(403)->assertJsonPath('errors.0.code', 'amount');
    }

    /**
     * A refused request has to say what refused it.
     *
     * `WithdrawRequestService::createForVendor` returns a translated reason — "Insufficient
     * balance", "No data found" — and the panel dropped it for one hardcoded, untranslated
     * "invalid request.!", so a vendor asking for more than their balance was told nothing they
     * could act on.
     */
    public function test_a_refused_withdraw_request_says_why(): void
    {
        $method = WithdrawalMethod::ofStatus(1)->first();

        if (! $method) {
            $this->markTestSkipped('no active withdrawal method');
        }

        StoreWallet::create([
            'vendor_id' => $this->vendor->id,
            'total_earning' => 10, 'total_withdrawn' => 0, 'pending_withdraw' => 0,
            'collected_cash' => 0,
        ]);

        $fields = collect($method->method_fields)->pluck('input_name')->mapWithKeys(fn ($name) => [$name => 'x'])->all();

        $this->asVendor($this->first)->post(
            route('vendor.wallet.withdraw-request'),
            ['withdraw_method' => $method->id, 'amount' => 100] + $fields
        )->assertRedirect();

        $this->assertSame(0, WithdrawRequest::where('vendor_id', $this->vendor->id)->count());

        $notes = collect((array) session('toastr::messages'));
        $this->assertContains('error', $notes->pluck('type')->all());
        $this->assertStringContainsString(
            'Insufficient balance',
            implode(' ', $notes->pluck('message')->all()),
            'the vendor must be told it was the balance that refused it'
        );
    }

    private function asVendor(Store $store): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $store->id]);
    }

    private function copyStore(Store $from, array $overrides = []): Store
    {
        $raw = (array) DB::table('stores')->where('id', $from->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Finance store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'slug' => 'finance-store-'.Str::random(8),
            'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);

        $copy = Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
        $this->copyLivePlan($copy, $from);

        return $copy;
    }

    /**
     * The copy inherits `store_business_model = 'subscription'` and the template's package id, so
     * it needs the plan row that goes with them. `store_sub` is the subscription whose status is 1,
     * and the Subscription middleware turns away a subscription store whose `store_sub` is null —
     * "You are not subscribed to any package" — so every page behind `subscription:` answered 302
     * instead of rendering. Where the template has no live plan, the copy trades on commission
     * instead, which the middleware lets straight through.
     */
    private function copyLivePlan(Store $copy, Store $from): void
    {
        $live = DB::table('store_subscriptions')
            ->where('store_id', $from->id)->where('status', 1)->orderByDesc('id')->first();

        if (! $live) {
            Store::withoutGlobalScopes()->whereKey($copy->id)->update(['store_business_model' => 'commission']);

            return;
        }

        $row = (array) $live;
        unset($row['id']);

        DB::table('store_subscriptions')->insert(array_merge($row, [
            'store_id' => $copy->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }
}
