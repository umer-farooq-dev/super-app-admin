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
 * The vendor panel's "Build your website" button: only for a store whose module can run a
 * website (grocery, food, pharmacy, ecommerce -- the `website_builder` capability in
 * config/module.php), and only while that store's website builder setting is on.
 */
class VendorWebsiteBuilderButtonTest extends TestCase
{
    use DatabaseTransactions;

    private const BUTTON = 'id="vendor-dashboard-builder-button"';

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Builder') || DB::table('business_settings')->where('key', 'admin_website_builder_status')->value('value') != 1) {
            $this->markTestSkipped('needs the Builder addon and the admin website builder switch on');
        }
    }

    public function test_a_grocery_store_with_the_builder_on_shows_the_button(): void
    {
        $store = $this->storeOf('grocery');
        $this->builderSetting($store, 1);

        $this->dashboard($store)->assertSee(self::BUTTON, false);
    }

    public function test_the_button_hides_when_the_stores_builder_setting_is_off(): void
    {
        $store = $this->storeOf('grocery');
        $this->builderSetting($store, 0);

        $this->dashboard($store)->assertDontSee(self::BUTTON, false);
    }

    public function test_a_service_store_never_shows_the_button_even_with_the_setting_on(): void
    {
        $store = $this->storeOf('service');
        $this->builderSetting($store, 1);

        $this->dashboard($store, 'vendor.service.dashboard')->assertDontSee(self::BUTTON, false);
    }

    public function test_only_the_four_store_modules_can_run_a_website(): void
    {
        $allowed = array_values(array_filter(config('module.module_type'), fn ($type) => config('module.'.$type.'.website_builder')));

        $this->assertEqualsCanonicalizing(['grocery', 'food', 'pharmacy', 'ecommerce'], $allowed);
    }

    private function storeOf(string $moduleType): Store
    {
        $store = Store::withoutGlobalScopes()->approved()->withModuleType($moduleType)
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->whereIn('store_business_model', ['commission', 'subscription'])
            ->orderBy('id')->first();

        if (! $store || ($moduleType === 'service' && ! service_addon_active())) {
            $this->markTestSkipped("dataset needs an approved {$moduleType} store");
        }

        return $store;
    }

    private function builderSetting(Store $store, int $status): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $store->id], ['website_builder_status' => $status]);
    }

    private function dashboard(Store $store, string $route = 'vendor.dashboard'): \Illuminate\Testing\TestResponse
    {
        $vendor = Vendor::findOrFail($store->vendor_id);
        $vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        return $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, StoreContext::SESSION_KEY => $store->id])
            ->get(route($route))->assertOk();
    }
}
