<?php

namespace App\Services\Store;

use App\CentralLogics\Helpers;
use App\Events\Store\StoreApplicationReviewed;
use App\Models\Store;
use App\Models\SubscriptionTransaction;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\BaseService;
use App\Services\Vendor\VendorApprovalService;
use App\Services\Vendor\VendorCashLimitService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Approval of a single store
 * (Documentation/multi-store/multi-store-implementation.md §2.1, decisions #3, #5, #6, #7, #15).
 *
 * Invariant kept here: stores.status is 1 only for an approved store, so customer-facing
 * queries that filter on status alone never show a pending or denied store.
 *
 * Bridge for applications made before vendors and stores were approved separately: such a
 * vendor registered together with their one store, so both are pending. Deciding that store
 * decides the vendor too — exactly what the single approval did before.
 */
class StoreApprovalService extends BaseService
{
    public function __construct(private readonly VendorApprovalService $vendorApproval) {}

    public function approve(Store $store): Store
    {
        $store->loadMissing(['vendor', 'store_sub_update_application']);

        if ($store->vendor && ! $store->vendor->isApproved() && $this->isVendorsOnlyStore($store)) {
            $this->vendorApproval->approve($store->vendor, notify: false);
        }

        $store->forceFill([
            'approval_status' => Store::APPROVAL_APPROVED,
            'approved_at' => now(),
            'denied_at' => null,
            'rejection_note' => null,
            'status' => 1,
        ]);

        $this->holdIfVendorOff($store);

        $this->startSubscriptionPeriod($store);
        $store->save();

        // So does a vendor over the cash-in-hand limit (decision #19).
        app(VendorCashLimitService::class)->enforce($store->vendor_id);

        $this->announce($store, approved: true);

        return $store;
    }

    public function deny(Store $store, ?string $note): Store
    {
        $store->loadMissing('vendor');

        if ($store->vendor && $store->vendor->isPendingApproval() && $this->isVendorsOnlyStore($store)) {
            $this->vendorApproval->deny($store->vendor, $note, notify: false);
        }

        $store->forceFill([
            'approval_status' => Store::APPROVAL_DENIED,
            'denied_at' => now(),
            'rejection_note' => $note,
            'status' => 0,
        ])->save();

        // A paid plan bought for the store goes back to the vendor's wallet (decision #14).
        app(StoreSubscriptionService::class)->refundHeldPlan($store);

        $this->announce($store, approved: false);

        return $store;
    }

    /** A denied store the vendor has corrected goes back for review (decision #5). */
    public function resubmit(Store $store): Store
    {
        if ($store->isDenied()) {
            $store->forceFill([
                'approval_status' => Store::APPROVAL_PENDING,
                'denied_at' => null,
                'rejection_note' => null,
                'status' => 0,
            ])->save();
        }

        return $store;
    }

    /**
     * A store under a switched-off vendor stays hidden.
     *
     * `VendorApprovalService::setActive(false)` sets every store the vendor owns to `status = 0`
     * and latches `paused_by_vendor`, so switching them back on brings back exactly those
     * (decision #8). A store that arrives while they are off has to join them, or it would be the
     * one live store on a paused account -- and no switch would ever reconcile it, since the on
     * branch only restores the stores the latch names.
     */
    public function holdIfVendorOff(Store $store): void
    {
        if ($store->vendor && (int) $store->vendor->status !== 1) {
            $store->forceFill(['status' => 0, 'paused_by_vendor' => true]);
        }
    }

    /** A store the admin creates needs no review (decision #7). */
    public function markCreatedByAdmin(Store $store): void
    {
        $store->forceFill([
            'approval_status' => Store::APPROVAL_APPROVED,
            'approved_at' => now(),
        ]);
    }

    /** A store a vendor creates waits for the admin. */
    public function markCreatedByVendor(Store $store): void
    {
        $store->forceFill([
            'approval_status' => Store::APPROVAL_PENDING,
            'status' => 0,
        ]);
    }

    /**
     * A plan chosen while the store waited starts counting on approval, not on payment
     * (decision #15). Only on approval: this used to run on a denial as well and switched a
     * rejected store onto its subscription.
     */
    private function startSubscriptionPeriod(Store $store): void
    {
        $application = $store->store_sub_update_application;

        // Only a plan that is waiting for this approval: not one the vendor dropped for commission,
        // cancelled (refunded on a deny), or still awaiting an offline payment.
        if (! $application || $store->store_business_model !== 'subscription' || (int) $application->status === 1
            || (int) $application->is_canceled === 1
            || SubscriptionTransaction::where('store_subscription_id', $application->id)->latest()->value('payment_status') === 'on_hold') {
            return;
        }

        $days = $application->is_trial == 1
            ? (Helpers::get_business_settings('subscription_free_trial_days', false) ?? 1)
            : $application->validity;

        $application->update([
            'expiry_date' => Carbon::now()->addDays((int) ($days ?: 1))->format('Y-m-d'),
            'status' => 1,
        ]);

    }

    private function isVendorsOnlyStore(Store $store): bool
    {
        return Store::withoutGlobalScopes()->where('vendor_id', $store->vendor_id)->count() === 1;
    }

    private function announce(Store $store, bool $approved): void
    {
        try {
            StoreApplicationReviewed::dispatch($store, approved: $approved);
        } catch (\Exception $ex) {
            Log::error('store_approval.announce_failed', [
                'store_id' => $store->id,
                'error' => $ex->getMessage(),
            ]);
        }
    }
}
