<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\Store;
use App\Models\StoreSchedule;
use App\Models\Vendor;
use App\Models\StoreConfig;
use App\Models\VendorConfig;
use App\Models\VendorSchedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 3, admin side: Vendor Details › Settings, and the store screens that used to own those
 * switches and hours (Documentation/multi-store/multi-store-implementation.md §2.3).
 */
class VendorSettingsAdminTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    private Store $first;

    private Store $second;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Admin::where('role_id', 1)->first();
        $template = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->approved()->orderBy('id')->first();

        if (! $admin || ! $template) {
            $this->markTestSkipped('dataset needs the master admin and an approved grocery/food/pharmacy store');
        }

        $this->admin = $admin;
        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Settings', 'l_name' => 'Admin', 'email' => 'settings-admin-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $template->zone_id,
        ]);
        $this->first = $this->copyStore($template);
        $this->second = $this->copyStore($template);
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_the_settings_tab_renders_with_the_common_hours(): void
    {
        VendorSchedule::create(['vendor_id' => $this->vendor->id, 'day' => 1, 'opening_time' => '09:00:00', 'closing_time' => '17:00:00']);

        $this->asAdmin()->get(route('admin.users.vendor.view', [$this->vendor->id, 'tab' => 'settings']))
            ->assertOk()
            ->assertSee(route('admin.users.vendor.settings.update', $this->vendor->id), false)
            ->assertSee('js-remove-slot', false);

        $this->asAdmin()->get(route('admin.store.view', [$this->first->id, 'tab' => 'settings', 'module_id' => $this->first->module_id]))
            ->assertOk()
            ->assertSee(route('admin.users.vendor.view', [$this->vendor->id, 'tab' => 'settings']), false);
    }

    public function test_saving_the_website_builder_switch_writes_it_to_every_store(): void
    {
        $this->asAdmin()->post(route('admin.users.vendor.settings.update', $this->vendor->id), [
            'website_builder_status' => 1,
        ])->assertRedirect(route('admin.users.vendor.view', [$this->vendor->id, 'tab' => 'settings']));

        $this->assertSame(1, (int) VendorConfig::where('vendor_id', $this->vendor->id)->value('website_builder_status'));
        foreach ([$this->first, $this->second] as $store) {
            $this->assertSame(1, (int) DB::table((new StoreConfig)->getTable())
                ->where('store_id', $store->id)->value('website_builder_status'));
        }
    }

    /** Since 2026-10-08 these five are the store's own again, so one store's toggle stays there. */
    public function test_a_store_switch_flipped_on_a_store_screen_stays_with_that_store(): void
    {
        DB::table('stores')->whereIn('id', [$this->first->id, $this->second->id])->update(['pos_system' => 0]);

        $this->asAdmin()->get(route('admin.store.toggle-settings', [$this->first->id, 1, 'pos_system']))->assertRedirect();

        $this->assertSame(1, (int) DB::table('stores')->where('id', $this->first->id)->value('pos_system'));
        $this->assertSame(0, (int) DB::table('stores')->where('id', $this->second->id)->value('pos_system'),
            'the vendor\'s other store is untouched');
    }

    public function test_slots_are_added_and_removed_over_ajax(): void
    {
        $this->asAdmin()->post(route('admin.users.vendor.settings.add-slot', $this->vendor->id), ['day' => 2, 'start_time' => '08:00', 'end_time' => '12:00'])
            ->assertOk()->assertJsonStructure(['view']);

        $slot = VendorSchedule::where('vendor_id', $this->vendor->id)->firstOrFail();
        $this->assertSame([2], StoreSchedule::where('store_id', $this->second->id)->pluck('day')->all());

        $this->asAdmin()->post(route('admin.users.vendor.settings.add-slot', $this->vendor->id), ['day' => 2, 'start_time' => '11:00', 'end_time' => '13:00'])
            ->assertOk()->assertJsonStructure(['errors']);
        $this->asAdmin()->post(route('admin.users.vendor.settings.add-slot', $this->vendor->id), ['day' => 3, 'start_time' => '13:00', 'end_time' => '12:00'])
            ->assertOk()->assertJsonStructure(['errors']);

        $this->asAdmin()->get(route('admin.users.vendor.settings.remove-slot', $slot->id))->assertOk()->assertJsonStructure(['view']);
        $this->assertSame(0, StoreSchedule::where('store_id', $this->second->id)->count());
    }

    public function test_a_store_takes_its_own_hours_only_once_the_vendor_allows_it(): void
    {
        $this->asAdmin()->post(route('admin.store.schedule-source', [$this->first->id, 0]))->assertRedirect();
        $this->assertSame(1, (int) DB::table('stores')->where('id', $this->first->id)->value('follows_vendor_schedule'));

        $this->asAdmin()->post(route('admin.users.vendor.settings.hours-mode', $this->vendor->id), ['store_specific_hours' => 1])->assertRedirect();
        $this->asAdmin()->post(route('admin.store.schedule-source', [$this->first->id, 0]))->assertRedirect();
        $this->assertSame(0, (int) DB::table('stores')->where('id', $this->first->id)->value('follows_vendor_schedule'));

        $this->asAdmin()->post(route('admin.users.vendor.settings.hours-mode', $this->vendor->id), ['store_specific_hours' => 0])->assertRedirect();
        $this->assertSame(1, (int) DB::table('stores')->where('id', $this->first->id)->value('follows_vendor_schedule'));
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token]);
    }

    private function copyStore(Store $from): Store
    {
        $raw = (array) DB::table('stores')->where('id', $from->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Settings admin store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'slug' => 'settings-admin-store-'.Str::random(8),
            'follows_vendor_schedule' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
