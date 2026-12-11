<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\StoreNotificationSetting;
use App\Models\StoreSchedule;
use App\Models\Vendor;
use App\Models\VendorConfig;
use App\Support\Notification\StoreNotificationSettings;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 3, vendor panel: a store's settings screen edits the vendor-level hours, notification
 * choices and website-builder switch, so a change made in one store reaches all of them.
 */
class VendorSettingsPanelTest extends TestCase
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
            'f_name' => 'Settings', 'l_name' => 'Panel', 'email' => 'settings-panel-'.Str::random(8).'@example.test',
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

    /** A store's own hours are its own (settled 2026-10-19): the other store is never touched. */
    public function test_hours_added_and_removed_in_one_store_stay_in_that_store(): void
    {
        $this->allowStoreSpecificHours();

        $this->asVendor()->post(route('vendor.business-settings.add-schedule'), ['day' => 3, 'start_time' => '10:00', 'end_time' => '14:00'])
            ->assertOk()->assertJsonStructure(['view']);

        $this->assertSame([3], StoreSchedule::where('store_id', $this->first->id)->pluck('day')->all());
        $this->assertSame(0, StoreSchedule::where('store_id', $this->second->id)->count());

        $slot = StoreSchedule::where('store_id', $this->first->id)->value('id');
        $this->asVendor()->get(route('vendor.business-settings.remove-schedule', $slot))->assertOk();

        $this->assertSame(0, StoreSchedule::where('store_id', $this->first->id)->count());
    }

    /**
     * With store-specific hours off every store runs on the vendor's common hours: the store page
     * has no Opening hours card and its add / remove endpoints refuse. Switched on, both come back.
     */
    public function test_the_store_page_offers_its_own_hours_only_while_the_vendor_allows_them(): void
    {
        $page = route('vendor.business-settings.store-setup');
        $card = translate('The hours customers can order from you. A day with no hours is closed.');

        $this->asVendor()->get($page)->assertOk()->assertDontSee($card);
        $this->asVendor()->post(route('vendor.business-settings.add-schedule'), ['day' => 3, 'start_time' => '10:00', 'end_time' => '14:00'])
            ->assertForbidden();
        $this->assertSame(0, StoreSchedule::where('store_id', $this->first->id)->count());

        $slot = StoreSchedule::insertGetId(['store_id' => $this->first->id, 'day' => 4, 'opening_time' => '09:00', 'closing_time' => '17:00']);
        $this->asVendor()->get(route('vendor.business-settings.remove-schedule', $slot))->assertForbidden();
        $this->assertTrue(StoreSchedule::whereKey($slot)->exists());

        $this->allowStoreSpecificHours();
        $this->asVendor()->get($page)->assertOk()->assertSee($card);
    }

    /** A store's own switch is its own (settled 2026-10-19): the vendor's and the other store's stay put. */
    public function test_the_store_pages_website_builder_switch_is_that_stores_only(): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->first->id], ['website_builder_status' => 0]);
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->second->id], ['website_builder_status' => 0]);
        $vendorBefore = VendorConfig::where('vendor_id', $this->vendor->id)->value('website_builder_status');

        $this->asVendor()->get(route('vendor.business-settings.website-builder-status', [$this->first->id, 1]))->assertRedirect();

        $this->assertSame(1, (int) DB::table('store_configs')->where('store_id', $this->first->id)->value('website_builder_status'));
        $this->assertSame(0, (int) DB::table('store_configs')->where('store_id', $this->second->id)->value('website_builder_status'));
        $this->assertSame($vendorBefore, VendorConfig::where('vendor_id', $this->vendor->id)->value('website_builder_status'));
    }

    /** A store's notification choices are its own (settled 2026-10-19): the other store is untouched. */
    public function test_a_notification_flip_on_a_store_is_that_stores_only(): void
    {
        StoreNotificationSettings::install($this->first->id);
        StoreNotificationSettings::install($this->second->id);
        // A store's own topic: the vendor's (account, wallet) are flipped at the Business level only.
        $row = StoreNotificationSetting::where('store_id', $this->first->id)->where('module_type', 'all')->where('mail_status', 'active')
            ->get()->first(fn ($setting) => app(\App\Services\Vendor\VendorSettingsService::class)->isStoreTopic($setting->key, 'grocery'));

        if (! $row) {
            $this->markTestSkipped('no active mail setting is seeded for stores');
        }

        StoreNotificationSetting::where('store_id', $this->second->id)->where('key', $row->key)->where('module_type', 'all')->update(['mail_status' => 'active']);

        $this->asVendor()->get(route('vendor.business-settings.notification_status_change', [$row->key, 'Mail']))->assertRedirect();

        $this->assertSame('inactive', StoreNotificationSetting::where('store_id', $this->first->id)->where('key', $row->key)->where('module_type', 'all')->value('mail_status'));
        $this->assertSame('active', StoreNotificationSetting::where('store_id', $this->second->id)->where('key', $row->key)->where('module_type', 'all')->value('mail_status'));
    }

    private function allowStoreSpecificHours(): void
    {
        VendorConfig::updateOrCreate(['vendor_id' => $this->vendor->id], ['store_specific_hours' => true]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $this->first->id]);
    }

    private function copyStore(Store $from): Store
    {
        $raw = (array) DB::table('stores')->where('id', $from->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Settings panel store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'slug' => 'settings-panel-store-'.Str::random(8),
            'follows_vendor_schedule' => 1,
            // Copying a row inherits every column, and `store_business_model` decides whether the
            // Subscription middleware lets these requests through at all: on `subscription` it
            // looks for a plan, the copy has none, and every request below becomes a redirect
            // before it reaches the controller. The template is "the first approved
            // grocery/food/pharmacy store", so which model it carries is whatever the dataset
            // happens to hold — it was `commission` when this test was written and is
            // `subscription` now. Pinned, because this test is about settings isolation and not
            // about plans.
            'store_business_model' => 'commission',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
