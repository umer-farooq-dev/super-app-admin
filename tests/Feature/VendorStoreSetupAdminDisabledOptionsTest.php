<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The vendor's Store setup page offered Scheduled order, Home delivery and Take away even when the
 * admin had turned them off for the whole platform; flipping one only answered with a warning.
 * They are now left off the page. Settings are restored after each case.
 */
class VendorStoreSetupAdminDisabledOptionsTest extends TestCase
{
    use DatabaseTransactions;

    private const SETTINGS = ['schedule_order', 'home_delivery_status', 'takeaway_status'];

    private const SWITCH_FOR = ['schedule_order' => 'schedule_order', 'home_delivery_status' => 'delivery', 'takeaway_status' => 'take_away'];

    public function test_an_option_the_admin_turned_off_is_not_offered(): void
    {
        $store = Store::withoutGlobalScopes()->where('status', 1)->whereHas('vendor')->first() ?? $this->markTestSkipped('needs an active store');
        $vendor = Vendor::find($store->vendor_id);
        $settings = app(BusinessSettingService::class);
        $original = collect(self::SETTINGS)->mapWithKeys(fn ($key) => [$key => $settings->value($key)])->all();

        $page = fn () => $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => $store->id])
            ->get(route('vendor.business-settings.store-setup'))->assertStatus(200);

        try {
            foreach (self::SETTINGS as $key) {
                $settings->saveValue($key, 1);
            }
            $html = $page()->getContent();
            foreach (self::SWITCH_FOR as $switch) {
                $this->assertStringContainsString('id="'.$switch.'"', $html, "$switch is offered while the admin allows it");
            }

            foreach (self::SETTINGS as $key) {
                $settings->saveValue($key, 0);
            }
            $html = $page()->getContent();
            foreach (self::SWITCH_FOR as $key => $switch) {
                $this->assertStringNotContainsString('id="'.$switch.'"', $html, "$key is off, so $switch is hidden");
            }
        } finally {
            foreach ($original as $key => $value) {
                $settings->saveValue($key, $value);
            }
        }
    }
}
