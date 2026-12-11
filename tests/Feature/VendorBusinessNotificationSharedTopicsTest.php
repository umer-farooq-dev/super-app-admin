<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreNotificationSetting;
use App\Models\Vendor;
use App\Services\Vendor\VendorSettingsService;
use App\Support\Notification\StoreNotificationSettings;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The Business notification page lists the topics every store kind shares (account, withdraw,
 * subscription) once, in 'general', and a change reaches every kind (2026-11-18). Before, each kind
 * repeated them, and the withdraw notice read only the first store's kind, so the other kinds'
 * withdraw switches did nothing.
 */
class VendorBusinessNotificationSharedTopicsTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $grocery;

    private Store $rental;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Shared', 'l_name' => 'Topics', 'email' => 'shared-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'auth_token' => Str::random(40), 'login_remember_token' => Str::random(40),
        ]);
        $this->grocery = $this->copyStore('grocery', 'core');
        $this->rental = $this->copyStore('rental', 'rental');
    }

    public function test_shared_topics_are_listed_once_and_kinds_keep_only_their_own(): void
    {
        $list = app(VendorSettingsService::class)->notificationList($this->vendor);

        $this->assertSame(['general', 'all', 'rental'], $list->keys()->all());
        $this->assertEqualsCanonicalizing([
            'account_block', 'account_unblock', 'withdraw_approve', 'withdraw_rejaction', 'subscription_cancel',
            'subscription_plan_update', 'subscription_renew', 'subscription_shift', 'subscription_success',
        ], $list->get('general')->pluck('key')->all());

        $this->assertContains('provider_trip_notification', $list->get('rental')->pluck('key')->all());
        $this->assertNotContains('provider_withdraw_approve', $list->get('rental')->pluck('key')->all());
        $this->assertContains('store_order_notification', $list->get('all')->pluck('key')->all());
        $this->assertNotContains('store_withdraw_approve', $list->get('all')->pluck('key')->all());
    }

    public function test_a_shared_topic_shows_on_when_any_kind_has_it_on_and_one_flip_sets_every_kind(): void
    {
        // Seeded defaults differ: plan-update push is on for stores, off for rental providers.
        $this->assertSame('active', $this->pushOf($this->grocery, 'store_subscription_plan_update'));
        $this->assertSame('inactive', $this->pushOf($this->rental, 'provider_subscription_plan_update'));
        $service = app(VendorSettingsService::class);
        $this->assertSame('active', $service->notificationList($this->vendor)->get('general')->firstWhere('key', 'subscription_plan_update')->push_notification_status);

        $this->assertTrue($service->toggleNotification($this->vendor, 'general', 'subscription_plan_update', 'push_notification_status'));

        $this->assertSame('inactive', $this->pushOf($this->grocery, 'store_subscription_plan_update'));
        $this->assertSame('inactive', $this->pushOf($this->rental, 'provider_subscription_plan_update'));
    }

    public function test_an_older_app_build_sending_a_kind_and_prefixed_key_flips_every_kind(): void
    {
        $this->getJson('/api/v1/vendor/business/config/notifications', $this->appHeaders())->assertOk();

        $this->putJson('/api/v1/vendor/business/config/notifications', [
            'type' => 'rental', 'key' => 'provider_withdraw_approve', 'channel' => 'push_notification_status',
        ], $this->appHeaders())->assertOk()->assertJsonPath('content.groups.general.2.key', 'withdraw_approve');

        $this->assertSame('inactive', $this->pushOf($this->grocery, 'store_withdraw_approve'));
        $this->assertSame('inactive', $this->pushOf($this->rental, 'provider_withdraw_approve'));
    }

    public function test_a_kind_topic_flips_that_kind_only_and_general_refuses_it(): void
    {
        $service = app(VendorSettingsService::class);

        $this->assertFalse($service->toggleNotification($this->vendor, 'general', 'store_order_notification', 'push_notification_status'));
        $this->assertTrue($service->toggleNotification($this->vendor, 'rental', 'provider_trip_notification', 'push_notification_status'));

        $this->assertSame('inactive', $this->pushOf($this->rental, 'provider_trip_notification'));
        $this->assertSame('active', $this->pushOf($this->grocery, 'store_order_notification'));
    }

    public function test_the_panel_page_shows_the_shared_card_with_each_topic_once(): void
    {
        $html = $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ])->get(route('vendor.business.settings.notifications'))->assertOk()
            ->assertSee('Account, wallet and subscription')
            ->assertSee(route('vendor.business.settings.notification-toggle', ['general', 'withdraw_approve', 'mail_status']))
            ->getContent();

        $this->assertStringNotContainsString('provider_withdraw_approve', $html);
        $this->assertStringNotContainsString('store_withdraw_approve', $html);
    }

    private function pushOf(Store $store, string $key): ?string
    {
        return StoreNotificationSetting::where('store_id', $store->id)->where('key', $key)->value('push_notification_status');
    }

    private function appHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }

    private function copyStore(string $moduleType, string $seedAs): Store
    {
        $template = Store::withoutGlobalScopes()->approved()->withModuleType($moduleType)->orderBy('id')->first()
            ?? $this->markTestSkipped("dataset needs an approved {$moduleType} store");

        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $id = DB::table('stores')->insertGetId(array_merge($raw, [
            'vendor_id' => $this->vendor->id, 'name' => ucfirst($moduleType).' shared '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999), 'email' => $moduleType.'-shared-'.Str::random(6).'@example.test',
            'slug' => $moduleType.'-shared-'.Str::random(8), 'approval_status' => Store::APPROVAL_APPROVED, 'status' => 1,
            'store_business_model' => 'commission', 'created_at' => now(), 'updated_at' => now(),
        ]));
        StoreNotificationSettings::install(storeId: $id, moduleType: $seedAs);

        return Store::withoutGlobalScopes()->findOrFail($id);
    }
}
