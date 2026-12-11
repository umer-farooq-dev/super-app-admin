<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Services\Item\PharmacyStoreItemService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * A store under review holds its plan -- a free trial too -- with `status = 0` until approval, so
 * `store_sub` is empty. The pharmacy add check read `store_sub` and told such a store "You are not
 * subscribed to any package"; it must read the held plan, as the ordinary item check does.
 */
class PendingStoreHeldPlanItemLimitTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    public function test_a_pending_pharmacy_on_a_held_free_trial_may_add_items(): void
    {
        $template = $this->storeTemplateOrSkip('pharmacy');
        $package = DB::table('subscription_packages')->where('max_product', 'unlimited')->first()
            ?? $this->markTestSkipped('needs an unlimited subscription package');
        $vendor = $this->makeVendor($template->zone_id);
        $store = $this->copyStoreTo($vendor, $template, [
            'zone_id' => $template->zone_id, 'approval_status' => Store::APPROVAL_PENDING,
            'store_business_model' => 'subscription', 'item_section' => 1, 'package_id' => $package->id,
        ]);

        $held = (array) (DB::table('store_subscriptions')->first() ?? $this->markTestSkipped('needs a store_subscriptions row to copy'));
        unset($held['id']);
        DB::table('store_subscriptions')->insert(array_merge($held, [
            'store_id' => $store->id, 'package_id' => $package->id, 'status' => 0, 'is_trial' => 1, 'max_product' => 'unlimited',
        ]));

        $store = Store::withoutGlobalScopes()->findOrFail($store->id);
        $this->assertNull($store->store_sub, 'the held plan is not active yet');

        $this->assertNull(app(PharmacyStoreItemService::class)->storeLimitError($store, adding: true));
    }
}
