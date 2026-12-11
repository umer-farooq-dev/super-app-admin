<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Notification\StoreNotificationSettings;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A store's notification setup carries the store's own topics only (settled 2026-11-11): the
 * vendor's -- account blocked / unblocked, withdrawal approved / rejected -- are set at the
 * Business level, and prescription requests show for a pharmacy only, at either level.
 */
class VendorStoreNotificationScopeTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $grocery;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Notify', 'l_name' => 'Owner', 'email' => 'notify-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'auth_token' => Str::random(40), 'login_remember_token' => Str::random(40),
        ]);
        $this->grocery = $this->copyStore('grocery');
    }

    public function test_a_store_page_has_no_vendor_topics_and_no_prescriptions_outside_a_pharmacy(): void
    {
        $this->asOwner($this->grocery->id)->get(route('vendor.business-settings.notification-setup'))->assertOk()
            ->assertDontSee('Account blocked')->assertDontSee('Account unblocked')
            ->assertDontSee('Withdrawal approved')->assertDontSee('Withdrawal rejected')
            ->assertDontSee('Prescription Request')
            ->assertSee('Item approved');
    }

    public function test_a_pharmacy_page_has_prescription_requests(): void
    {
        $pharmacy = $this->copyStore('pharmacy');

        $this->asOwner($pharmacy->id)->get(route('vendor.business-settings.notification-setup'))->assertOk()
            ->assertSee('Prescription Request')->assertDontSee('Withdrawal approved');
    }

    public function test_a_store_cannot_flip_a_topic_it_does_not_offer(): void
    {
        foreach (['store_account_block', 'store_withdraw_approve', 'store_prescription_request'] as $key) {
            $this->asOwner($this->grocery->id)
                ->get(route('vendor.business-settings.notification_status_change', [$key, 'push_notification']))
                ->assertNotFound();
        }
    }

    public function test_the_business_level_keeps_the_vendor_topics_and_lists_prescriptions_for_a_pharmacy_only(): void
    {
        $business = fn () => $this->asOwner(StoreContext::BUSINESS)->get(route('vendor.business.settings.notifications'))->assertOk();

        $business()->assertSee('Account block')->assertSee('Withdraw approve')->assertDontSee('Prescription Request');
        $this->assertNotContains('store_prescription_request', $this->appKeys());

        $this->copyStore('pharmacy');

        $business()->assertSee('Prescription Request');
        $this->assertContains('store_prescription_request', $this->appKeys());
    }

    private function appKeys(): array
    {
        $groups = $this->getJson('/api/v1/vendor/business/config/notifications', [
            'Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json',
        ])->assertOk()->json('content.groups');

        return collect($groups)->flatten(1)->pluck('key')->all();
    }

    private function asOwner(int|string $level): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $level,
        ]);
    }

    private function copyStore(string $moduleType): Store
    {
        $template = Store::withoutGlobalScopes()->approved()->withModuleType($moduleType)->orderBy('id')->first()
            ?? $this->markTestSkipped("dataset needs an approved {$moduleType} store");

        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $id = DB::table('stores')->insertGetId(array_merge($raw, [
            'vendor_id' => $this->vendor->id, 'name' => ucfirst($moduleType).' notify '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999), 'email' => $moduleType.'-notify-'.Str::random(6).'@example.test',
            'slug' => $moduleType.'-notify-'.Str::random(8), 'approval_status' => Store::APPROVAL_APPROVED, 'status' => 1,
            'store_business_model' => 'commission', 'created_at' => now(), 'updated_at' => now(),
        ]));
        StoreNotificationSettings::install(storeId: $id, moduleType: $moduleType);

        return Store::withoutGlobalScopes()->findOrFail($id);
    }
}
