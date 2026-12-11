<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\SubscriptionPackage;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\Store\StorePlanService;
use App\Services\System\BusinessSettingService;
use App\Support\Cache\ApiCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\TestCase;

/**
 * The free trial is how a package is paid for, not a plan of its own: the vendor picks the
 * package they want and takes it free for the trial period.
 *
 * And it is **once per store** (settled 2026-10-15). The platform setting says whether trials
 * are offered at all; this says a store that has had one does not get another -- not from the
 * panel's plan step, and not from the app's renew endpoint, which is the one that could be
 * reached again after a trial ran out.
 */
class StorePlanFreeTrialTest extends TestCase
{
    use DatabaseTransactions;

    private Store $store;

    private SubscriptionPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        $store = Store::withoutGlobalScopes()->whereNotNull('module_id')->orderBy('id')->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs a store');
        }

        $package = SubscriptionPackage::where('status', 1)
            ->where('module_type', Helpers::subscriptionPackageType($store))
            ->orderBy('price')->first();

        if (! $package) {
            $this->markTestSkipped('dataset needs a published package for this store’s module type');
        }

        $this->store = $store;
        $this->package = $package;

        // A clean slate: this store has never been on a plan.
        DB::table('subscription_transactions')->where('store_id', $store->id)->delete();
        DB::table('store_subscriptions')->where('store_id', $store->id)->delete();
        $this->store->forceFill([
            'store_business_model' => 'none',
            'approval_status' => Store::APPROVAL_APPROVED,
        ])->saveQuietly();

        $this->setTrialStatus('1');
    }

    /** Settings are memoised in statics and a cache, so a row change needs both cleared. */
    private function setTrialStatus(string $value): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['key' => 'subscription_free_trial_status'], ['value' => $value]
        );

        ApiCache::forget('business_settings', 'all_data');

        $reflection = new ReflectionClass(BusinessSettingService::class);

        foreach (['memo' => [], 'allSettings' => null] as $name => $empty) {
            if ($reflection->hasProperty($name)) {
                $property = $reflection->getProperty($name);
                $property->setAccessible(true);
                $property->setValue(null, $empty);
            }
        }
    }

    private function plans(): StorePlanService
    {
        return app(StorePlanService::class);
    }

    /** Takes the trial, then puts the store back on no plan so it can try again. */
    private function takeTheTrial(): void
    {
        $this->plans()->choose($this->store, 'subscription', $this->package->id, 'free_trial', 'http://callback.test');
        $this->store->refresh();
        $this->store->forceFill(['store_business_model' => 'none'])->saveQuietly();
    }

    public function test_the_trial_pays_for_the_package_the_vendor_picked(): void
    {
        $this->assertNull(
            $this->plans()->validateChoice($this->store, 'subscription', $this->package->id, 'free_trial')
        );

        $this->assertSame(
            ['done' => true],
            $this->plans()->choose($this->store, 'subscription', $this->package->id, 'free_trial', 'http://callback.test')
        );

        $subscription = DB::table('store_subscriptions')->where('store_id', $this->store->id)->latest('id')->first();

        $this->assertSame((int) $this->package->id, (int) $subscription->package_id, 'the trial runs on the chosen package');
        $this->assertSame(1, (int) $subscription->is_trial);
    }

    public function test_the_option_is_gone_once_the_store_has_used_it(): void
    {
        $this->assertSame(1, $this->plans()->options($this->store)['free_trial']['status']);

        $this->takeTheTrial();

        $offer = $this->plans()->options($this->store)['free_trial'];
        $this->assertSame(0, $offer['status'], 'the form must not draw the option again');
        $this->assertTrue($offer['used'], 'and a screen can say why it is missing');
    }

    public function test_a_second_trial_is_refused_even_when_posted_anyway(): void
    {
        $this->takeTheTrial();

        $this->assertIsString(
            $this->plans()->validateChoice($this->store, 'subscription', $this->package->id, 'free_trial')
        );
        $this->assertArrayHasKey(
            'error',
            $this->plans()->choose($this->store, 'subscription', $this->package->id, 'free_trial', 'http://callback.test')
        );
    }

    /**
     * The renew endpoint is the one a store comes back to after a trial has run out, so it is
     * where a second trial would actually be claimed.
     */
    public function test_the_app_renew_endpoint_refuses_a_second_trial(): void
    {
        $this->takeTheTrial();

        $result = app(StoreSubscriptionService::class)->choosePlan($this->store, [
            'business_plan' => 'subscription',
            'package_id' => $this->package->id,
            'payment_gateway' => 'free_trial',
        ]);

        $this->assertTrue($result['free_trial_already_used'] ?? false);
    }

    /** Having spent the trial must not block paying for a plan. */
    public function test_a_paid_plan_still_works_afterwards(): void
    {
        $this->takeTheTrial();

        $this->assertNull(
            $this->plans()->validateChoice($this->store, 'subscription', $this->package->id, 'wallet'),
            'only the trial is spent, not the store’s ability to subscribe'
        );
    }

    public function test_the_trial_is_refused_when_the_admin_switched_it_off(): void
    {
        $this->setTrialStatus('0');

        $this->assertSame(0, $this->plans()->options($this->store)['free_trial']['status']);
        $this->assertIsString(
            $this->plans()->validateChoice($this->store, 'subscription', $this->package->id, 'free_trial')
        );
    }
}
