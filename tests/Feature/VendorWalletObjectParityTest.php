<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreWallet;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/** `vendor/profile` and `vendor/business/profile` send the same `wallet` object, key for key. */
class VendorWalletObjectParityTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    private Vendor $vendor;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $template = $this->storeTemplateOrSkip('grocery');
        $this->vendor = $this->makeVendor($template->zone_id);
        $this->vendor->forceFill(['auth_token' => Str::random(40)])->save();
        $this->store = $this->copyStoreTo($this->vendor, $template, ['zone_id' => $template->zone_id]);
    }

    private function headers(array $extra = []): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'] + $extra;
    }

    private function wallet(array $figures): void
    {
        StoreWallet::updateOrCreate(['vendor_id' => $this->vendor->id], $figures + ['pending_withdraw' => 0, 'collected_cash' => 0, 'total_withdrawn' => 0]);
    }

    public static function walletStates(): array
    {
        return [
            'nothing held back: withdrawable' => [['total_earning' => 1000, 'total_withdrawn' => 100], 900.0, 'Withdrawable balance'],
            'cash in hand to settle: balance unadjusted' => [['total_earning' => 1000, 'total_withdrawn' => 100, 'collected_cash' => 250], 900.0, 'Balance Unadjusted'],
            'owes more than earned: payable' => [['total_earning' => 100, 'total_withdrawn' => 0, 'collected_cash' => 300], 300.0, 'Payable balance'],
        ];
    }

    private function walletObjects(): array
    {
        $business = $this->getJson('/api/v1/vendor/business/profile', $this->headers())->assertOk()->json('content.wallet');
        $profile = $this->getJson('/api/v1/vendor/profile', $this->headers([StoreContext::HEADER => $this->store->id]))->assertOk()->json('content.wallet');

        return [$business, $profile];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('walletStates')]
    public function test_both_endpoints_send_the_same_wallet_object(array $figures, float $amount, string $type): void
    {
        $this->wallet($figures);

        [$business, $profile] = $this->walletObjects();

        $this->assertSame($profile, $business, 'identical wallet object');
        $this->assertEqualsWithDelta($amount, $business['dynamic_balance'], 0.001);
        $this->assertSame($type, $business['dynamic_balance_type']);
    }

    public function test_the_wallet_object_has_every_documented_key(): void
    {
        $this->wallet(['total_earning' => 1000, 'total_withdrawn' => 100]);

        [$business] = $this->walletObjects();

        $keys = ['balance', 'cash_in_hands', 'total_earning', 'pending_withdraw', 'total_withdrawn', 'payable_balance', 'withdraw_able_balance',
            'adjust_able', 'show_pay_now_button', 'dynamic_balance', 'dynamic_balance_type', 'over_flow_warning', 'over_flow_block_warning'];

        $this->assertSame($keys, array_keys($business));
    }

    public function test_a_vendor_with_no_wallet_row_gets_a_zero_wallet_in_both(): void
    {
        StoreWallet::where('vendor_id', $this->vendor->id)->delete();

        [$business, $profile] = $this->walletObjects();

        $this->assertSame($profile, $business);
        $this->assertEquals(0, $business['balance']);
        $this->assertEquals(0, $business['total_earning']);
        $this->assertSame('Payable balance', $business['dynamic_balance_type']);
    }

    public function test_the_legacy_top_level_keys_on_vendor_profile_still_match_the_wallet_object(): void
    {
        $this->wallet(['total_earning' => 100, 'total_withdrawn' => 0, 'collected_cash' => 300]);

        $content = $this->getJson('/api/v1/vendor/profile', $this->headers([StoreContext::HEADER => $this->store->id]))->assertOk()->json('content');
        $wallet = $content['wallet'];

        $this->assertEquals($wallet['payable_balance'], $content['Payable_Balance']);
        $this->assertEquals($wallet['cash_in_hands'], $content['cash_in_hands']);
        $this->assertEquals($wallet['balance'], $content['balance']);
        $this->assertEquals($wallet['withdraw_able_balance'], $content['withdraw_able_balance']);
        $this->assertSame($wallet['dynamic_balance_type'], $content['dynamic_balance_type']);
        $this->assertSame($wallet['adjust_able'], $content['adjust_able']);
    }
}
