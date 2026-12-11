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
 * Wallet adjustment sets the cash in hand against the earning left over (total earning -
 * withdrawn - pending). With none left -- a refund taken back after the money was already
 * withdrawn or requested -- there is nothing to adjust (settled 2026-11-14). It used to post a
 * negative adjustment that lowered "Total withdrawn" and raised "Cash in hand" (QA: two -37.24
 * rows, and a preview of cash in hand going from 57.24 to 157.29).
 */
class WalletAdjustNegativeEarningTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()->approved()->orderBy('id')->first()
            ?? $this->markTestSkipped('dataset needs an approved store');

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Adjust', 'l_name' => 'Probe', 'email' => 'adjust-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'auth_token' => Str::random(40), 'login_remember_token' => Str::random(40),
        ]);
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        DB::table('stores')->insert(array_merge($raw, [
            'vendor_id' => $this->vendor->id, 'name' => 'Adjust probe', 'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'adjust-store-'.Str::random(6).'@example.test', 'slug' => 'adjust-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED, 'status' => 1, 'store_business_model' => 'commission',
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_a_negative_earning_is_not_adjusted_on_the_panel_or_in_the_app(): void
    {
        // The QA wallet after the refund: 4,429.11 earned, 2,132.17 withdrawn, 2,396.99 pending
        // (earning left: -100.05), 57.24 cash in hand.
        $this->wallet(4429.11, 2132.17, 2396.99, 57.24);

        $panel = $this->asVendor();
        $panel->get(route('vendor.wallet.index'))->assertOk()->assertDontSee('id="Adjust_wallet"', false);
        $panel->post(route('vendor.wallet.make_wallet_adjustment'));

        $headers = ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
        $this->getJson('/api/v1/vendor/profile', $headers)->assertOk()->assertJsonPath('content.adjust_able', false);
        $this->postJson('/api/v1/vendor/make-wallet-adjustment', [], $headers);

        $this->assertWallet(2132.17, 57.24);
        $this->assertSame(0, DB::table('withdraw_requests')->where('vendor_id', $this->vendor->id)->count());
    }

    public function test_a_positive_earning_is_still_adjusted(): void
    {
        // 100 of earning left, 57.24 cash in hand: all the cash is set against it.
        $this->wallet(1000, 500, 400, 57.24);

        $this->asVendor()->post(route('vendor.wallet.make_wallet_adjustment'));

        $this->assertWallet(557.24, 0.0);
        $this->assertSame(57.24, (float) DB::table('withdraw_requests')->where('vendor_id', $this->vendor->id)->value('amount'));
    }

    private function wallet(float $earned, float $withdrawn, float $pending, float $cash): void
    {
        DB::table('store_wallets')->updateOrInsert(['vendor_id' => $this->vendor->id], [
            'total_earning' => $earned, 'total_withdrawn' => $withdrawn, 'pending_withdraw' => $pending,
            'collected_cash' => $cash, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assertWallet(float $withdrawn, float $cash): void
    {
        $wallet = DB::table('store_wallets')->where('vendor_id', $this->vendor->id)->first();

        $this->assertSame([$withdrawn, $cash], [round((float) $wallet->total_withdrawn, 2), round((float) $wallet->collected_cash, 2)]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ]);
    }
}
