<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\Store\StoreApprovalService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A new store's plan is held unstarted until the admin approves the store
 * (StoreApprovalService::startSubscriptionPeriod). Reported 2026-10-18: a store created on a free
 * trial opened on "Your free trial has been ended" -- the held plan (status 0, no expiry) read as
 * no subscription -- and its item pages, open during review (decision #32), refused it as
 * "not subscribed".
 */
class HeldPlanUnderReviewTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()->approved()
            ->whereHas('module', fn ($module) => $module->where('module_type', 'grocery'))
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->orderBy('id')->first();
        $packageId = DB::table('subscription_packages')->value('id');

        if (! $template || ! $packageId) {
            $this->markTestSkipped('dataset needs an approved grocery store and a subscription package');
        }

        $this->vendor = Vendor::findOrFail($template->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        $store = $template->replicate(['slug']);
        $store->name = 'Held Plan Probe '.Str::random(6);
        $store->slug = 'held-plan-probe-'.Str::random(8);
        $store->email = 'held-plan-'.Str::random(8).'@example.test';
        $store->phone = '+8801'.random_int(100000000, 999999999);
        $store->store_business_model = 'subscription';
        $store->package_id = $packageId;
        $store->approval_status = Store::APPROVAL_PENDING;
        $store->status = 0;
        $store->save();
        $this->store = $store;

        DB::table('store_subscriptions')->insert([
            'package_id' => $packageId, 'store_id' => $store->id, 'expiry_date' => null, 'validity' => 7,
            'max_order' => 'unlimited', 'max_product' => 'unlimited', 'pos' => 1, 'mobile_app' => 1,
            'chat' => 1, 'review' => 1, 'self_delivery' => 1, 'status' => 0, 'is_trial' => 1,
            'total_package_renewed' => 0, 'renewed_at' => now(), 'is_canceled' => 0, 'canceled_by' => 'none',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_store_under_review_shows_the_review_notice_not_an_ended_trial(): void
    {
        $this->onStore()->get('/vendor-panel')
            ->assertOk()
            ->assertSee('Your Store Is Under Review')
            ->assertDontSee('Your free trial has been ended');
    }

    public function test_a_store_under_review_can_open_its_item_pages_on_the_held_plan(): void
    {
        $this->onStore()->get('/vendor-panel/item/list')->assertOk();
    }

    public function test_approval_starts_the_held_trial(): void
    {
        app(StoreApprovalService::class)->approve($this->store->fresh());

        $plan = DB::table('store_subscriptions')->where('store_id', $this->store->id)->first();
        $this->assertSame(1, (int) $plan->status);
        $this->assertNotNull($plan->expiry_date);

        $this->onStore()->get('/vendor-panel')->assertOk()->assertDontSee('Your free trial has been ended');
    }

    /** An approved store whose trial really ran out still gets the notice. */
    public function test_an_approved_store_whose_trial_ran_out_still_sees_it_ended(): void
    {
        $this->store->forceFill(['approval_status' => Store::APPROVAL_APPROVED, 'status' => 1])->saveQuietly();
        DB::table('store_subscriptions')->where('store_id', $this->store->id)->update(['expiry_date' => now()->subDay()]);

        $this->onStore()->get('/vendor-panel')->assertSee('Your free trial has been ended');
    }

    private function onStore(): static
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            StoreContext::SESSION_KEY => $this->store->id,
        ]);
    }
}
