<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\Payment\WithdrawRequestService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The panel wallet's history lists subscription packages paid from the wallet beside the withdraw
 * requests (settled 2026-11-12), so the approved rows add up to "Total withdrawn".
 */
class VendorWalletHistoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_wallet_paid_subscriptions_are_listed_and_the_approved_rows_add_up_to_total_withdrawn(): void
    {
        $template = Store::withoutGlobalScopes()->approved()->orderBy('id')->first()
            ?? $this->markTestSkipped('dataset needs an approved store');
        $package = DB::table('subscription_packages')->orderBy('id')->first()
            ?? $this->markTestSkipped('dataset needs a subscription package');

        $vendor = Vendor::forceCreate([
            'f_name' => 'Wallet', 'l_name' => 'History', 'email' => 'wallet-history-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'login_remember_token' => Str::random(40),
        ]);
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $storeId = DB::table('stores')->insertGetId(array_merge($raw, [
            'vendor_id' => $vendor->id, 'name' => 'Wallet history store', 'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'wallet-history-store-'.Str::random(6).'@example.test', 'slug' => 'wallet-history-'.Str::random(8),
            'created_at' => now(), 'updated_at' => now(),
        ]));

        // 100 withdrawn and approved, 40 still pending, 300 paid for a package from the wallet.
        DB::table('store_wallets')->insert(['vendor_id' => $vendor->id, 'total_earning' => 1000, 'total_withdrawn' => 400,
            'pending_withdraw' => 40, 'collected_cash' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[100, 1], [40, 0]] as [$amount, $approved]) {
            DB::table('withdraw_requests')->insert(['vendor_id' => $vendor->id, 'amount' => $amount, 'approved' => $approved,
                'type' => 'manual', 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);
        }
        $subscription = [
            'package_id' => $package->id, 'store_id' => $storeId, 'price' => 300, 'previous_due' => 0, 'validity' => 30,
            'payment_method' => 'wallet_payment_by_vendor', 'payment_status' => 'success', 'reference' => 'wallet_payment_by_vendor',
            'paid_amount' => 300, 'discount' => 0, 'package_details' => '[]', 'created_by' => 'vendor', 'is_trial' => 0,
            'transaction_status' => 1, 'plan_type' => 'renew', 'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('subscription_transactions')->insert($subscription);
        // Paid by card: not from the wallet, so not in the history.
        DB::table('subscription_transactions')->insert(['payment_method' => 'ssl_commerz', 'reference' => 'card'] + $subscription);

        $history = collect(app(WithdrawRequestService::class)->getVendorWalletHistory($vendor->id, ['per_page' => 50, 'page' => 1])->items());

        $this->assertSame(['subscription', 'manual', 'manual'], $history->pluck('type')->all());
        $this->assertSame(400.0, (float) $history->where('approved', 1)->sum('amount'));

        $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ])->get(route('vendor.wallet.index'))->assertOk()
            ->assertSee($package->package_name.' (Wallet history store)')
            ->assertDontSee('Store deleted');

        // The store is deleted: its payment is kept, only the vendor's notification still names it.
        DB::table('user_notifications')->insert(['data' => '{}', 'status' => 1, 'vendor_id' => $vendor->id,
            'store_id' => $storeId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stores')->where('id', $storeId)->delete();

        $history = collect(app(WithdrawRequestService::class)->getVendorWalletHistory($vendor->id, ['per_page' => 50, 'page' => 1])->items());

        $this->assertSame(400.0, (float) $history->where('approved', 1)->sum('amount'));
        $this->assertSame('Store deleted', $history->firstWhere('type', 'subscription')->warning);

        // The vendor app's list is the same history, and both kinds of row have the same keys.
        $vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();
        $rows = collect($this->getJson('/api/v1/vendor/get-withdraw-list?limit=50&offset=1', [
            'Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner',
        ])->assertOk()->json('content.data'));

        $this->assertSame(['subscription', 'manual', 'manual'], $rows->pluck('type')->all());
        $this->assertSame(400.0, (float) $rows->where('status', 'Approved')->sum('amount'));
        $this->assertSame(['Store deleted', null, null], $rows->pluck('warning')->all());
        $this->assertSame('Wallet', $rows->first()['bank_name']);
        $this->assertEqualsCanonicalizing(array_keys($rows->last()), array_keys($rows->first()));
    }
}
