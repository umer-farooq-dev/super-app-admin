<?php

namespace App\Services\Vendor;

use App\Events\Store\VendorAccountReviewed;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\BaseService;
use App\Support\Cache\ApiCache;

/**
 * Approval of a vendor ACCOUNT (Documentation/multi-store/multi-store-implementation.md §2.1,
 * decision #3). Stores are approved separately by StoreApprovalService.
 *
 * Invariant kept here: vendors.status is 1 only for an approved vendor. The many existing
 * "vendor.status = 1" checks therefore keep meaning "approved and not switched off".
 */
class VendorApprovalService extends BaseService
{
    /**
     * $notify is false when a store's review decides its vendor too (the legacy single
     * application) — the store's own review mail already tells them.
     */
    public function approve(Vendor $vendor, bool $notify = true): Vendor
    {
        $vendor->forceFill([
            'approval_status' => Vendor::APPROVAL_APPROVED,
            'status' => 1,
            'rejection_note' => null,
            'denied_at' => null,
        ])->save();

        if ($notify) {
            VendorAccountReviewed::dispatch($vendor, approved: true);
        }

        return $vendor;
    }

    public function deny(Vendor $vendor, ?string $note, bool $notify = true): Vendor
    {
        $vendor->forceFill([
            'approval_status' => Vendor::APPROVAL_DENIED,
            'status' => 0,
            'rejection_note' => $note,
            'denied_at' => now(),
        ])->save();

        if ($notify) {
            VendorAccountReviewed::dispatch($vendor, approved: false);
        }

        return $vendor;
    }

    /**
     * The store a vendor lands on at sign-in: their first approved store, else their first
     * store at all (so a pending or unpaid one still produces its own message). Null when the
     * vendor has no store.
     */
    public function loginStore(Vendor $vendor): ?Store
    {
        return Store::withoutGlobalScopes()->with('module')->where('vendor_id', $vendor->id)
            ->orderByRaw('approval_status = ? DESC', [Store::APPROVAL_APPROVED])
            ->orderBy('id')
            ->first();
    }

    /**
     * Why this vendor may not sign in yet, or null when they may. Shared by the panel and the
     * app so both refuse for the same reasons.
     *
     * The web panel has a Business level (multi-store plan, Phase 5), so an approved vendor gets in
     * with no approved store yet — to add one, or to watch one under review — and the store gate
     * inside the panel takes it from there: $storeRequired false. The app keeps needing an
     * approved store until its own Business level ships (Phase 7).
     */
    public function loginRefusal(Vendor $vendor, ?Store $store, bool $storeRequired = true): ?string
    {
        if ($vendor->isPendingApproval()) {
            return translate('messages.Admin did not approve your registration yet.');
        }

        if ($vendor->isDenied()) {
            return trim(translate('messages.Your registration was denied').' '.($vendor->rejection_note ?? ''));
        }

        if (! $vendor->status) {
            return translate('messages.Your account is suspended');
        }

        if (! $storeRequired) {
            return null;
        }

        if (! $store) {
            return translate('messages.No store is associated with this account');
        }

        if ($store->isPendingApproval()) {
            return translate('messages.Admin did not approve your store yet.');
        }

        if ($store->isDenied()) {
            return trim(translate('messages.Your store request was denied').' '.($store->rejection_note ?? ''));
        }

        return null;
    }

    /**
     * The admin's on/off switch. Only an approved vendor can be switched on — a pending or
     * denied one is decided through approve()/deny().
     */
    public function setActive(Vendor $vendor, bool $active): bool
    {
        if ($active && ! $vendor->isApproved()) {
            return false;
        }

        $vendor->forceFill(['status' => $active ? 1 : 0])->save();

        // Off hides every store the vendor owns (decision #8). Customer queries filter on
        // stores.status in many places, so the stores themselves go to 0; paused_by_vendor
        // remembers which ones this switch turned off, so on brings back only those.
        if ($active) {
            // A store the cash-in-hand limit is still holding stays off (VendorCashLimitService).
            $paused = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->where('paused_by_vendor', true);
            (clone $paused)->where('suspended_for_cash', false)->where('approval_status', Store::APPROVAL_APPROVED)
                ->update(['status' => 1, 'paused_by_vendor' => false]);
            $paused->update(['paused_by_vendor' => false]);
        } else {
            Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->where('status', 1)
                ->update(['status' => 0, 'paused_by_vendor' => true]);
            $vendor->forceFill(['auth_token' => null])->save();
            VendorEmployee::where('vendor_id', $vendor->id)->update(['auth_token' => null]);
        }

        // The bulk update skips Store's own cache-busting model events.
        ApiCache::bust('store');

        return true;
    }
}
