<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A store is created before its plan is paid for (StoreController::saveDraftPlan): when the
 * gateway payment is abandoned, the store is left with `store_business_model = none`. Reported
 * 2026-10-18 ("Anytime Rental"): once approved, every plan-gated page only said "choose a
 * business plan first" and sent the vendor back, with no way to the plan step. The header's
 * no-plan bar and the store page now link to it.
 */
class StoreWithoutPlanTest extends TestCase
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

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved grocery store of an active vendor');
        }

        $this->vendor = Vendor::findOrFail($template->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        $store = $template->replicate(['slug']);
        $store->name = 'No Plan Probe '.Str::random(6);
        $store->slug = 'no-plan-probe-'.Str::random(8);
        $store->email = 'no-plan-'.Str::random(8).'@example.test';
        $store->phone = '+8801'.random_int(100000000, 999999999);
        $store->store_business_model = 'none';
        $store->package_id = null;
        $store->approval_status = Store::APPROVAL_APPROVED;
        $store->status = 1;
        $store->save();
        $this->store = $store;
    }

    /** Every page of the store says why and links the owner to the plan step. */
    public function test_the_store_pages_show_the_no_plan_bar_with_the_plan_link(): void
    {
        $this->onStore()->get(route('vendor.dashboard'))->assertOk()
            ->assertSee('No business plan is active yet')
            ->assertSee(route('vendor.business.stores.plan', $this->store->id), false);
    }

    /**
     * A refused page goes back rather than to the plan step: a Business page would switch the
     * panel out of the store, and the next store page would land on the Business dashboard.
     */
    public function test_a_plan_gated_page_keeps_the_vendor_in_the_store(): void
    {
        $this->onStore()->from(route('vendor.dashboard'))->get(route('vendor.shop.view'))
            ->assertRedirect(route('vendor.dashboard'));
    }

    public function test_the_store_page_offers_the_plan_step(): void
    {
        $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS])
            ->get(route('vendor.business.stores.show', $this->store->id))->assertOk()
            ->assertSee(route('vendor.business.stores.plan', $this->store->id), false)
            ->assertSee('Choose business plan');
    }

    private function onStore(): static
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            StoreContext::SESSION_KEY => $this->store->id,
        ]);
    }
}
