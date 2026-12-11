<?php

namespace Tests\Feature;

use App\Models\StoreWallet;
use App\Models\SubscriptionPackage;
use App\Models\Vendor;
use App\Services\Payment\StoreSubscriptionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * Buying or renewing a plan must not move the vendor wallet's "Total earning" (QA: "subscribed for the first
 * time and the amount is added to total earning"). Changing to another plan DOES credit the old plan's unused
 * value there today -- see wallet-earning-definitions; that is deliberately not pinned here.
 */
class StorePlanWalletCreditTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    private Vendor $vendor;

    private $store;

    /** @var \Illuminate\Support\Collection */
    private $packages;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Mail::fake();

        $template = $this->storeTemplateOrSkip('grocery');
        $this->vendor = $this->makeVendor($template->zone_id);
        $this->store = $this->copyStoreTo($this->vendor, $template, ['zone_id' => $template->zone_id]);
        $this->packages = SubscriptionPackage::where('status', 1)->orderBy('price')->limit(2)->get();

        if ($this->packages->count() < 2) {
            $this->markTestSkipped('needs two active subscription packages');
        }

        StoreWallet::updateOrCreate(['vendor_id' => $this->vendor->id], ['total_earning' => 100, 'total_withdrawn' => 0, 'pending_withdraw' => 0, 'collected_cash' => 0]);
    }

    private function earning(): float
    {
        return (float) StoreWallet::where('vendor_id', $this->vendor->id)->value('total_earning');
    }

    private function buy($package, string $type): void
    {
        app(StoreSubscriptionService::class)->applyPlan(
            store_id: $this->store->id, package_id: $package->id, payment_method: 'ssl_commerz',
            discount: 0, pending_bill: 0, reference: 'test', type: $type,
        );
        $this->store->refresh();
    }

    public function test_a_first_purchase_does_not_touch_total_earning(): void
    {
        $this->buy($this->packages[0], 'first_purchased');

        $this->assertSame(100.0, $this->earning());
    }

    public function test_renewing_the_same_plan_does_not_touch_total_earning(): void
    {
        $this->buy($this->packages[0], 'first_purchased');
        $this->buy($this->packages[0], 'renew');

        $this->assertSame(100.0, $this->earning());
    }
}
