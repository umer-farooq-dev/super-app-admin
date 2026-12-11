<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPackage;
use App\Models\Vendor;
use App\Services\Payment\StoreSubscriptionService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A vendor choosing another plan was answered with a TypeError.
 *
 * Opening the plan picker asks `StoreSubscriptionService::calculateRefundAmount()` what the old plan
 * is still worth. It only answers with figures while the old plan has been used for less than the
 * allowed share of its validity; every other time it fell off the end and returned `true`, and
 * `PackageController::cashBacks(): array` threw on it. So the picker worked on a fresh plan and
 * broke from about halfway through it, or at once on a one-day plan -- which is what QA's test
 * packages are, so the second change/renew after any change always failed.
 */
class VendorPlanChangeCashbackTest extends TestCase
{
    use DatabaseTransactions;

    private Store $store;

    private StoreSubscription $subscription;

    private SubscriptionPackage $other;

    protected function setUp(): void
    {
        parent::setUp();

        $subscription = StoreSubscription::where('status', 1)->where('is_canceled', 0)->where('is_trial', 0)
            ->whereHas('store', fn ($store) => $store->withoutGlobalScopes()->where('store_business_model', 'subscription')
                ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1)))
            ->latest('id')->first();

        if (! $subscription) {
            $this->markTestSkipped('dataset needs a store on a live, paid subscription');
        }

        $other = SubscriptionPackage::where('id', '!=', $subscription->package_id)->where('status', 1)->first();

        if (! $other) {
            $this->markTestSkipped('dataset needs a second active package to change to');
        }

        // Ten days, one left: used far past the share that earns a credit, whatever the setting.
        $subscription->forceFill(['validity' => 10, 'expiry_date' => now()->addDay()->toDateString()])->save();

        $this->subscription = $subscription;
        $this->store = Store::withoutGlobalScopes()->findOrFail($subscription->store_id);
        $this->other = $other;
    }

    public function test_asked_for_figures_an_used_up_plan_answers_with_an_empty_array(): void
    {
        $answer = app(StoreSubscriptionService::class)->calculateRefundAmount($this->store, true);

        $this->assertSame([], $answer, 'nothing to credit is an empty answer, not true');
    }

    /** The three callers that apply the credit pass no flag and ignore the result; that stays as it was. */
    public function test_applying_the_credit_still_answers_true_when_there_is_none(): void
    {
        $this->assertTrue(app(StoreSubscriptionService::class)->calculateRefundAmount($this->store));
    }

    public function test_the_plan_picker_opens_for_a_plan_that_is_nearly_used_up(): void
    {
        $vendor = Vendor::findOrFail($this->store->vendor_id);
        $vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        StoreContext::forget();
        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            StoreContext::SESSION_KEY => $this->store->id,
        ])->getJson(route('vendor.subscriptionackage.packageView', [$this->other->id, $this->store->id]));

        $response->assertOk();
        $view = $response->json('view');
        $this->assertNotEmpty($view, 'the picker must come back with its markup');
        $this->assertStringContainsString('spm-plan is-current', $view);
        $this->assertStringContainsString('spm-plan is-selected', $view);
        $this->assertStringContainsString('spm-plan__features', $view);
        $this->assertStringContainsString((string) $this->subscription->package->package_name, $view);
        $this->assertStringContainsString((string) $this->other->package_name, $view);
        $this->assertStringNotContainsString('__plan-item', $view);
    }
}
