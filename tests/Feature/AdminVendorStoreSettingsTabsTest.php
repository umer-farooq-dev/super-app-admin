<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\Store;
use App\Models\StoreWallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Business settings split the old Vendor tab in two (settled 2026-10-29):
 *
 *  - Vendor (`business-setup/vendor`, saved by `update-vendor`): self registration, the website
 *    builder switch, cash in hand controls.
 *  - Store (`business-setup/store`, saved by `update-store`): general setup, product approval,
 *    reels.
 *
 * Each form now carries only its own fields, so each save must touch only its own keys --
 * otherwise saving one tab would switch off every toggle on the other.
 */
class AdminVendorStoreSettingsTabsTest extends TestCase
{
    use DatabaseTransactions;

    private const VENDOR_KEYS = ['toggle_store_registration', 'cash_in_hand_overflow_store', 'cash_in_hand_overflow_store_amount', 'min_amount_to_pay_store'];

    private const STORE_KEYS = ['canceled_by_store', 'product_gallery', 'review_section', 'can_vendor_edit_order'];

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_the_vendor_tab_shows_the_vendor_settings_only(): void
    {
        $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'vendor']))
            ->assertOk()
            ->assertSee('name="store_self_registration"', false)
            ->assertSee('name="cash_in_hand_overflow_store"', false)
            ->assertDontSee('name="canceled_by_store"', false)
            ->assertDontSee('name="product_approval"', false);
    }

    public function test_the_store_tab_shows_the_store_settings_only(): void
    {
        $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'store']))
            ->assertOk()
            ->assertSee('name="canceled_by_store"', false)
            ->assertSee('name="product_approval"', false)
            ->assertDontSee('name="store_self_registration"', false)
            ->assertDontSee('name="cash_in_hand_overflow_store"', false)
            ->assertDontSee('name="admin_website_builder_status"', false);
    }

    public function test_saving_the_vendor_tab_leaves_the_store_settings_alone(): void
    {
        $this->setAll(self::STORE_KEYS, '1');

        $this->asAdmin()->post(route('admin.business-settings.update-vendor'), [
            'store_self_registration' => 1,
            'cash_in_hand_overflow_store' => 1,
            'cash_in_hand_overflow_store_amount' => 900,
            'min_amount_to_pay_store' => 100,
        ])->assertRedirect();

        $this->assertSame(['1', '1', '900', '100'], $this->values(self::VENDOR_KEYS));
        $this->assertSame(['1', '1', '1', '1'], $this->values(self::STORE_KEYS));
    }

    public function test_saving_the_store_tab_leaves_the_vendor_settings_alone(): void
    {
        $this->setAll(['toggle_store_registration', 'cash_in_hand_overflow_store', 'admin_website_builder_status'], '1');
        $this->setAll(['cash_in_hand_overflow_store_amount'], '900');

        $this->asAdmin()->post(route('admin.business-settings.update-store'), [
            'canceled_by_store' => 1,
        ])->assertRedirect();

        $this->assertSame(['1', '1', '1', '900'], $this->values(['toggle_store_registration', 'cash_in_hand_overflow_store', 'admin_website_builder_status', 'cash_in_hand_overflow_store_amount']));
        $this->assertSame('1', $this->values(['canceled_by_store'])[0]);
    }

    public function test_the_cash_limit_must_be_above_the_minimum_payable_amount(): void
    {
        $this->asAdmin()->post(route('admin.business-settings.update-vendor'), [
            'cash_in_hand_overflow_store' => 1,
            'cash_in_hand_overflow_store_amount' => 100,
            'min_amount_to_pay_store' => 500,
        ])->assertSessionHasErrors('cash_in_hand_overflow_store_amount');
    }

    public function test_lowering_the_limit_immediately_suspends_a_vendor_already_holding_too_much_cash(): void
    {
        $store = Store::withoutGlobalScopes()
            ->where('status', 1)
            ->where('paused_by_vendor', false)
            ->whereNotNull('vendor_id')
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->firstOrFail();

        StoreWallet::updateOrCreate(['vendor_id' => $store->vendor_id], [
            'total_earning' => 500,
            'total_withdrawn' => 0,
            'pending_withdraw' => 0,
            'collected_cash' => 150,
        ]);

        $this->asAdmin()->post(route('admin.business-settings.update-vendor'), [
            'cash_in_hand_overflow_store' => 1,
            'cash_in_hand_overflow_store_amount' => 100,
            'min_amount_to_pay_store' => 50,
        ])->assertRedirect();

        $store->refresh();
        $this->assertSame(0, (int) $store->status);
        $this->assertSame(1, (int) $store->suspended_for_cash);
    }

    private function asAdmin(): self
    {
        $admin = Admin::where('role_id', 1)->orderBy('id')->firstOrFail();

        return $this->actingAs($admin, 'admin')
            ->withSession(['login_remember_token' => $admin->login_remember_token]);
    }

    private function setAll(array $keys, string $value): void
    {
        foreach ($keys as $key) {
            DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        }
        Helpers::clearBusinessSettingsCache();
    }

    private function values(array $keys): array
    {
        $rows = DB::table('business_settings')->whereIn('key', $keys)->pluck('value', 'key');

        return array_map(fn ($key) => (string) $rows[$key], $keys);
    }
}
