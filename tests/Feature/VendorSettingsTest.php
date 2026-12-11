<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Module;
use App\Models\Store;
use App\Models\StoreConfig;
use App\Models\StoreNotificationSetting;
use App\Models\StoreSchedule;
use App\Models\Vendor;
use App\Models\VendorSchedule;
use App\Services\Vendor\VendorSettingsService;
use App\Support\Vendor\VendorSettingsMap;
use App\Support\Notification\StoreNotificationSettings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 3: settings decided once per vendor and copied onto every store
 * (Documentation/multi-store/multi-store-implementation.md §2.3).
 */
class VendorSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $grocery;

    private Store $second;

    private VendorSettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->approved()->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved grocery/food/pharmacy store');
        }

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Settings', 'l_name' => 'Probe', 'email' => 'settings-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
        ]);
        $this->grocery = $this->copyStore($template, $this->vendor);
        $this->second = $this->copyStore($template, $this->vendor);
        $this->settings = app(VendorSettingsService::class);
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_the_website_builder_switch_lands_on_every_store(): void
    {
        $this->settings->updateSwitches($this->vendor, ['website_builder_status' => 1]);

        foreach ([$this->grocery, $this->second] as $store) {
            $this->assertSame(1, (int) DB::table((new StoreConfig)->getTable())
                ->where('store_id', $store->id)->value('website_builder_status'));
        }
    }

    /**
     * Item setup, reviews, POS, store-managed delivery and edit-order went back to the store on
     * 2026-10-08: one shop of a vendor may have a POS terminal while another does not.
     */
    public function test_the_store_level_switches_are_no_longer_the_vendors(): void
    {
        $this->assertSame(['website_builder_status'], VendorSettingsMap::SWITCHES);

        foreach (['item_section', 'reviews_section', 'pos_system', 'self_delivery_system', 'can_edit_order'] as $switch) {
            $this->assertFalse(VendorSettingsMap::isSwitch($switch), "$switch is the store's own again");
        }

        Store::withoutGlobalScopes()->whereKey($this->grocery->id)->update(['pos_system' => 1]);
        Store::withoutGlobalScopes()->whereKey($this->second->id)->update(['pos_system' => 0]);

        $this->settings->updateSwitches($this->vendor, ['pos_system' => 1, 'website_builder_status' => 1]);

        $this->assertSame(1, (int) DB::table('stores')->where('id', $this->grocery->id)->value('pos_system'));
        $this->assertSame(0, (int) DB::table('stores')->where('id', $this->second->id)->value('pos_system'),
            'the vendor switch no longer reaches a store that chose otherwise');
    }

    public function test_the_common_hours_reach_every_store_that_follows_them(): void
    {
        $this->assertNull($this->settings->addSlot($this->vendor, 1, '09:00:00', '17:00:00'));

        foreach ([$this->grocery, $this->second] as $store) {
            $slots = StoreSchedule::where('store_id', $store->id)->get();
            $this->assertCount(1, $slots);
            $this->assertSame(1, (int) $slots[0]->day);
        }

        $this->assertNotNull($this->settings->addSlot($this->vendor, 1, '10:00:00', '12:00:00'), 'an overlapping slot is refused');
    }

    /**
     * A store may keep its own hours, but editing the common hours resets every store — the panels
     * warn with "Continue anyway" before they get here (2026-10-08).
     */
    public function test_a_common_hours_edit_resets_even_a_store_keeping_its_own(): void
    {
        $this->settings->addSlot($this->vendor, 2, '09:00:00', '17:00:00');

        $this->assertFalse($this->settings->setStoreFollows($this->grocery, false), 'not allowed while store-specific hours are off');

        $this->settings->setStoreSpecificHours($this->vendor, true);
        $this->assertTrue($this->settings->setStoreFollows($this->grocery, false));
        StoreSchedule::where('store_id', $this->grocery->id)->delete();
        StoreSchedule::create(['store_id' => $this->grocery->id, 'day' => 5, 'opening_time' => '06:00:00', 'closing_time' => '08:00:00']);

        $this->settings->addSlot($this->vendor, 3, '09:00:00', '17:00:00');

        $this->assertEqualsCanonicalizing([2, 3], StoreSchedule::where('store_id', $this->grocery->id)->pluck('day')->all(),
            'its own hours are replaced by the common ones');
        $this->assertEqualsCanonicalizing([2, 3], StoreSchedule::where('store_id', $this->second->id)->pluck('day')->all());

        $this->assertSame(2, $this->settings->storesAffectedByCommonHours($this->vendor), 'what the warning counts');

        // The override flag survives, so the store can diverge again without being re-allowed.
        $this->assertSame(0, (int) DB::table('stores')->where('id', $this->grocery->id)->value('follows_vendor_schedule'));
    }

    public function test_an_always_open_store_never_follows_the_vendor_schedule(): void
    {
        $ecommerce = Module::where('module_type', 'ecommerce')->first();

        if (! $ecommerce) {
            $this->markTestSkipped('dataset has no ecommerce module');
        }

        $shop = $this->copyStore($this->grocery, $this->vendor, ['module_id' => $ecommerce->id]);
        StoreSchedule::create(['store_id' => $shop->id, 'day' => 0, 'opening_time' => '00:00:00', 'closing_time' => '23:59:59']);

        $this->settings->applyToStore($shop->fresh());
        $this->settings->addSlot($this->vendor, 4, '09:00:00', '17:00:00');

        $this->assertSame(0, (int) DB::table('stores')->where('id', $shop->id)->value('follows_vendor_schedule'));
        $this->assertSame([0], StoreSchedule::where('store_id', $shop->id)->pluck('day')->all());
        $this->assertFalse($this->settings->setStoreFollows($shop->fresh(), true));
    }

    public function test_a_notification_choice_reaches_every_store_and_a_freshly_seeded_one(): void
    {
        StoreNotificationSettings::install($this->grocery->id);
        $row = StoreNotificationSetting::where('store_id', $this->grocery->id)->where('push_notification_status', 'active')->first();

        if (! $row) {
            $this->markTestSkipped('no active push setting is seeded for stores');
        }

        $this->settings->setNotification($this->vendor, $row->module_type, $row->key, 'push_notification_status', 'inactive');

        $this->assertSame('inactive', StoreNotificationSetting::where('store_id', $this->grocery->id)->where('key', $row->key)->value('push_notification_status'));

        // The second store had no rows yet: seeding them applies the vendor's choice.
        StoreNotificationSettings::install($this->second->id);
        $this->assertSame('inactive', StoreNotificationSetting::where('store_id', $this->second->id)->where('key', $row->key)->value('push_notification_status'));
    }

    public function test_a_new_store_takes_the_vendor_settings_and_hours(): void
    {
        $this->settings->updateSwitches($this->vendor, ['website_builder_status' => 1]);
        $this->settings->addSlot($this->vendor, 6, '08:00:00', '20:00:00');

        $new = $this->copyStore($this->grocery, $this->vendor, ['pos_system' => 0]);
        $this->settings->applyToStore($new);

        $this->assertSame(1, (int) DB::table((new StoreConfig)->getTable())
            ->where('store_id', $new->id)->value('website_builder_status'));
        $this->assertSame(0, (int) DB::table('stores')->where('id', $new->id)->value('pos_system'),
            'the store keeps the POS setting it was created with');
        $this->assertSame([6], StoreSchedule::where('store_id', $new->id)->pluck('day')->all());
    }

    /**
     * A store's own screen edits that store only (settled 2026-10-19): never the common hours, never
     * another store. A store that was following the common hours stops following them.
     */
    public function test_a_slot_added_or_removed_on_a_store_stays_in_that_store(): void
    {
        $this->assertNull($this->settings->addStoreSlot($this->grocery, 1, '09:00:00', '12:00:00'));
        $this->assertSame([1], StoreSchedule::where('store_id', $this->grocery->id)->pluck('day')->all());
        $this->assertSame(0, StoreSchedule::where('store_id', $this->second->id)->count(), 'a sibling store is untouched');
        $this->assertSame(0, VendorSchedule::where('vendor_id', $this->vendor->id)->count(), 'the common hours are untouched');
        $this->assertFalse((bool) $this->grocery->fresh()->follows_vendor_schedule, 'the store now keeps its own hours');
        $this->assertNotNull($this->settings->addStoreSlot($this->grocery, 1, '11:00:00', '13:00:00'), 'an overlap is still refused');

        $own = StoreSchedule::where('store_id', $this->grocery->id)->value('id');
        $this->assertFalse($this->settings->removeStoreSlot($this->second, $own), 'another store\'s row is not found');
        $this->assertTrue($this->settings->removeStoreSlot($this->grocery, $own));
        $this->assertSame(0, StoreSchedule::where('store_id', $this->grocery->id)->count());
    }

    private function copyStore(Store $from, Vendor $vendor, array $overrides = []): Store
    {
        $raw = (array) DB::table('stores')->where('id', $from->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $vendor->id,
            'name' => 'Settings store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'slug' => 'settings-store-'.Str::random(8),
            'follows_vendor_schedule' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
