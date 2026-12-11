<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Scopes\StoreScope;
use App\Services\Item\ItemService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The plan's item cap while a store is still waiting for approval (VR-VP-029, F-28).
 *
 * `applyPlan` saves a pending store's plan with `status = 0` and no expiry; approval starts the
 * period (decision #15). `store_sub` only sees status-1 rows, so every reader that wants "the plan
 * governing this store" has to fall back to `store_sub_update_application` -- which is what
 * `Store::effective_subscription` now names, and what the `Subscription` middleware already did.
 */
class StorePendingPlanItemCapTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_pending_store_reads_the_plan_it_is_holding(): void
    {
        $store = $this->planStore(approved: false, maxProduct: (string) ($this->activeItems($this->anyPlanStore()) + 5));

        $this->assertNotNull($store->effective_subscription, 'a pending store must still resolve its held plan');
        $this->assertSame(-5, (int) $store->product_uploaad_check, 'the cap must be a number while pending, not commission');
    }

    public function test_a_pending_store_out_of_room_cannot_activate_another_item(): void
    {
        $base = $this->anyPlanStore();
        $full = $this->planStore(approved: false, maxProduct: (string) $this->activeItems($base));
        $this->assertTrue(
            app(ItemService::class)->storePackageBlocksActivation($full, 1),
            'a pending store at its cap must refuse activation'
        );

        $room = $this->planStore(approved: false, maxProduct: (string) ($this->activeItems($base) + 1));
        $this->assertFalse(
            app(ItemService::class)->storePackageBlocksActivation($room, 1),
            'a pending store with room must allow activation'
        );
    }

    public function test_a_pending_store_is_no_longer_refused_as_unsubscribed_when_it_adds_an_item(): void
    {
        $store = $this->planStore(approved: false, maxProduct: (string) ($this->activeItems($this->anyPlanStore()) + 5));

        // guardSubscription is private because it is a guard, not an API; this reaches it directly
        // rather than driving a whole item insert just to read which branch it took.
        $guard = new ReflectionMethod(ItemService::class, 'guardSubscription');
        $guard->setAccessible(true);

        $this->assertNull(
            $guard->invoke(app(ItemService::class), $store),
            'a pending store holding a plan with room must not be told it is unsubscribed'
        );
    }

    public function test_an_approved_store_still_reads_its_running_plan(): void
    {
        $store = $this->planStore(approved: true, maxProduct: (string) ($this->activeItems($this->anyPlanStore()) + 3));

        $this->assertNotNull($store->store_sub, 'the running plan is still the one that counts once approved');
        $this->assertSame(-3, (int) $store->product_uploaad_check);
    }

    public function test_a_commission_store_has_no_plan_and_no_cap(): void
    {
        $store = $this->planStore(approved: true, maxProduct: '5');
        $store->forceFill(['store_business_model' => 'commission'])->save();

        $this->assertSame('commission', Store::findOrFail($store->id)->product_uploaad_check);
    }

    public function test_the_upload_refusal_names_the_plan_on_a_subscription_store(): void
    {
        $message = new ReflectionMethod(ItemService::class, 'uploadLimitMessage');
        $message->setAccessible(true);

        $store = $this->planStore(approved: true, maxProduct: '5');

        $this->assertSame(
            translate('You have reached the maximum limit of item uploads allowed in your subscription package'),
            $message->invoke(app(ItemService::class), $store),
            'a full plan must say so, not "Permission denied"'
        );

        $store->forceFill(['store_business_model' => 'commission'])->save();

        $this->assertNull(
            $message->invoke(app(ItemService::class), Store::findOrFail($store->id)),
            'the admin switch on a commission store keeps the generic refusal'
        );
    }

    private function anyPlanStore(): Store
    {
        $store = Store::whereHas('store_subs')->first();

        if (! $store) {
            $this->markTestSkipped('dataset has no store with a subscription row');
        }

        return $store;
    }

    private function activeItems(Store $store): int
    {
        return (int) $store->items()->where('status', 1)->withoutGlobalScope(StoreScope::class)->count();
    }

    /** A store on a plan, either held for approval (`status = 0`) or running (`status = 1`). */
    private function planStore(bool $approved, string $maxProduct): Store
    {
        $store = $this->anyPlanStore();

        $store->store_subs()->latest('id')->first()
            ->forceFill(['max_product' => $maxProduct, 'status' => $approved ? 1 : 0])->save();

        $store->forceFill([
            'store_business_model' => 'subscription',
            'approval_status' => $approved ? Store::APPROVAL_APPROVED : Store::APPROVAL_PENDING,
        ])->save();

        return Store::findOrFail($store->id);
    }
}
