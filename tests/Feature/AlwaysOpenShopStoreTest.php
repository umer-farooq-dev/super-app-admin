<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Models\StoreSchedule;
use App\Models\Vendor;
use App\Models\VendorConfig;
use App\Services\Store\StoreScheduleService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * An online shop (a store of an `always_open` module: ecommerce) is open round the clock
 * (settled 2026-11-11). Every open check counts it open whatever its schedule rows say, no screen
 * or endpoint edits its hours, and a vendor with only shops gets no Opening hours section --
 * in the vendor panel's Business settings, the admin's vendor settings, or the app's config.
 */
class AlwaysOpenShopStoreTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()->approved()->withModuleType('ecommerce')->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved ecommerce store');
        }

        $this->vendor = $this->makeVendor();
        $this->shop = $this->copyStore($template);
    }

    public function test_a_shop_with_no_schedule_rows_is_still_open(): void
    {
        StoreSchedule::where('store_id', $this->shop->id)->delete();

        $this->assertTrue(app(StoreScheduleService::class)->isOpenNow($this->shop->fresh()));
        $this->assertSame(1, (int) Store::withoutGlobalScopes()->withOpen(0, 0)->whereKey($this->shop->id)->value('open'));
        $this->assertTrue(Store::withoutGlobalScopes()->openNow()->whereKey($this->shop->id)->exists());

        // A store of another module with no hours stays closed.
        $food = Store::withoutGlobalScopes()->approved()->withModuleType('food')->orderBy('id')->first();
        if ($food) {
            $closed = $this->copyStore($food);
            StoreSchedule::where('store_id', $closed->id)->delete();

            $this->assertFalse(app(StoreScheduleService::class)->isOpenNow($closed->fresh()));
            $this->assertSame(0, (int) Store::withoutGlobalScopes()->withOpen(0, 0)->whereKey($closed->id)->value('open'));
        }
    }

    public function test_the_apis_show_a_shop_with_no_schedule_rows_open_all_week(): void
    {
        StoreSchedule::where('store_id', $this->shop->id)->delete();

        // The vendor app's store payload (StoreDetailResource).
        $this->getJson('api/v1/vendor/profile', $this->apiHeaders() + [StoreContext::HEADER => (string) $this->shop->id])
            ->assertOk()->assertJsonPath('content.stores.current_opening_time', '00:00:00');

        // The customer's store page (StoreShowResource).
        $page = $this->getJson("api/v1/stores/details/{$this->shop->id}", [
            'zoneId' => json_encode([$this->shop->zone_id]), 'moduleId' => (string) $this->shop->module_id, 'Accept' => 'application/json',
        ])->assertOk();

        $this->assertSame(1, (int) $page->json('content.open'));
        $this->assertSame(
            array_map(fn ($day) => [$day, '00:00:00', '23:59:59'], range(0, 6)),
            array_map(fn ($row) => [$row['day'], $row['opening_time'], $row['closing_time']], $page->json('content.schedules'))
        );
    }

    public function test_any_api_that_sends_a_shops_schedules_sends_them_all_day(): void
    {
        // A store serialised with its schedules loaded -- the advertisement API sends it this way.
        StoreSchedule::where('store_id', $this->shop->id)->delete();
        StoreSchedule::create(['store_id' => $this->shop->id, 'day' => 1, 'opening_time' => '09:00:00', 'closing_time' => '10:00:00']);

        $schedules = Store::withoutGlobalScopes()->with('schedules')->findOrFail($this->shop->id)->toArray()['schedules'];

        $this->assertSame(Store::allDaySchedule($this->shop->id), $schedules);
    }

    public function test_the_builder_checkout_offers_a_shop_slots_every_day(): void
    {
        StoreSchedule::where('store_id', $this->shop->id)->delete();

        $slots = (fn (int $storeId) => $this->buildScheduleSlots($storeId, 60))
            ->call(app(\App\Builder\CheckoutProvider::class), $this->shop->id);

        $this->assertCount(7, $slots);
        // Today keeps only the hours still ahead; every later day has a full 24 hours of slots.
        foreach (array_slice($slots, 1) as $day) {
            $this->assertCount(23, $day['slots'], 'one-hour slots from 00:00 to 23:00 fit before 23:59:59');
        }
    }

    public function test_a_shop_closed_by_its_vendor_stays_closed(): void
    {
        $this->shop->forceFill(['active' => 0])->saveQuietly();

        $this->assertFalse(app(StoreScheduleService::class)->isOpenNow($this->shop->fresh()));
    }

    public function test_a_shop_cannot_edit_its_hours_from_the_app(): void
    {
        VendorConfig::updateOrCreate(['vendor_id' => $this->vendor->id], ['store_specific_hours' => true]);
        $headers = $this->apiHeaders() + [StoreContext::HEADER => (string) $this->shop->id];

        $this->getJson('api/v1/vendor/profile', $headers)->assertOk()->assertJsonPath('content.stores.can_edit_opening_hours', false);
        $this->postJson('api/v1/vendor/schedule/store', ['day' => 2, 'opening_time' => '09:00:00', 'closing_time' => '12:00:00'], $headers)
            ->assertForbidden();
    }

    public function test_a_vendor_with_only_shops_gets_no_opening_hours_section(): void
    {
        $this->asVendor()->get(route('vendor.business.settings.index'))
            ->assertOk()->assertDontSee('id="hours-mode-form"', false)
            ->assertSee('Online shops are always open, so there are no opening hours to set.');

        $this->asAdmin()->get(route('admin.users.vendor.view', ['id' => $this->vendor->id, 'tab' => 'settings']))
            ->assertOk()->assertDontSee('id="store_specific_hours_form"', false);

        $this->getJson('api/v1/vendor/business/config', $this->apiHeaders())
            ->assertOk()->assertJsonPath('content.show_opening_hours', false);
    }

    public function test_a_vendor_with_another_kind_of_store_keeps_the_section(): void
    {
        $food = Store::withoutGlobalScopes()->approved()->withModuleType('food')->orderBy('id')->first()
            ?? $this->markTestSkipped('dataset needs an approved food store');
        $this->copyStore($food, ['approval_status' => Store::APPROVAL_PENDING, 'status' => 0]);

        $this->asVendor()->get(route('vendor.business.settings.index'))
            ->assertOk()->assertSee('id="hours-mode-form"', false);

        $this->asAdmin()->get(route('admin.users.vendor.view', ['id' => $this->vendor->id, 'tab' => 'settings']))
            ->assertOk()->assertSee('id="store_specific_hours_form"', false);

        $this->getJson('api/v1/vendor/business/config', $this->apiHeaders())
            ->assertOk()->assertJsonPath('content.show_opening_hours', true);
    }

    public function test_a_vendor_with_no_store_yet_keeps_the_section(): void
    {
        $this->vendor = $this->makeVendor();

        $this->getJson('api/v1/vendor/business/config', $this->apiHeaders())
            ->assertOk()->assertJsonPath('content.show_opening_hours', true);
    }

    private function makeVendor(): Vendor
    {
        return Vendor::forceCreate([
            'f_name' => 'Shop', 'l_name' => 'Owner', 'email' => 'shop-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'auth_token' => Str::random(40), 'login_remember_token' => Str::random(40),
        ]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ]);
    }

    private function asAdmin(): self
    {
        $admin = Admin::where('role_id', 1)->orderBy('id')->firstOrFail();

        return $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token]);
    }

    private function apiHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }

    private function copyStore(Store $template, array $overrides = []): Store
    {
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Shop test '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'shop-store-'.Str::random(6).'@example.test',
            'slug' => 'shop-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'active' => 1,
            'off_day' => '',
            'store_business_model' => 'commission',
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
