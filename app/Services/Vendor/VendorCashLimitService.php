<?php

namespace App\Services\Vendor;

use App\Models\Store;
use App\Models\StoreWallet;
use App\Models\Vendor;
use App\Services\BaseService;
use App\Services\System\BusinessSettingService;
use App\Support\Cache\ApiCache;

/**
 * The cash-in-hand limit is the vendor's: one wallet, so going over it suspends all their stores
 * and paying it down restores all of them (multi-store plan, decision #19). Before, both ends
 * touched only the vendor's first store, and the admin's "collect cash" restored none.
 */
class VendorCashLimitService extends BaseService
{
    /** Same test the cash-collection trait has always used, now in one place. */
    public function isOverLimit(?StoreWallet $wallet): bool
    {
        $settings = app(BusinessSettingService::class);

        return $wallet
            && $wallet->collected_cash > 0
            && $settings->value('cash_in_hand_overflow_store', false)
            && $settings->value('cash_in_hand_overflow_store_amount', false) <= abs($wallet->collected_cash);
    }

    /** Re-apply a changed limit immediately to vendors already holding cash or held by the limit. */
    public function enforceAll(): void
    {
        $vendorIds = StoreWallet::query()
            ->where('collected_cash', '>', 0)
            ->pluck('vendor_id')
            ->merge(
                Store::withoutGlobalScopes()
                    ->where('suspended_for_cash', true)
                    ->pluck('vendor_id')
            )
            ->filter()
            ->unique();

        foreach ($vendorIds as $vendorId) {
            $this->enforce($vendorId);
        }
    }

    /** Suspends or restores the vendor's stores to match where their wallet now stands. */
    public function enforce(mixed $vendorId): void
    {
        if (! $vendorId) {
            return;
        }

        $this->isOverLimit(StoreWallet::where('vendor_id', $vendorId)->first())
            ? $this->suspend($vendorId)
            : $this->restore($vendorId);
    }

    private function suspend(mixed $vendorId): void
    {
        $stores = Store::withoutGlobalScopes()->where('vendor_id', $vendorId)->where('suspended_for_cash', false);

        // A store the vendor switch already paused is marked too, so switching the vendor back on
        // does not bring it back while the cash is still owed.
        $changed = (clone $stores)->where('status', 1)->update(['status' => 0, 'suspended_for_cash' => true])
            + (clone $stores)->where('paused_by_vendor', true)->update(['suspended_for_cash' => true]);

        if ($changed) {
            ApiCache::bust('store');
        }
    }

    private function restore(mixed $vendorId): void
    {
        $held = Store::withoutGlobalScopes()->where('vendor_id', $vendorId)->where('suspended_for_cash', true);

        if (! (clone $held)->exists()) {
            return;
        }

        // With the vendor switched off, the stores wait for that switch instead of coming back now.
        $vendorOn = (int) Vendor::whereKey($vendorId)->value('status') === 1;
        (clone $held)->where('paused_by_vendor', false)->where('approval_status', Store::APPROVAL_APPROVED)
            ->update($vendorOn ? ['status' => 1] : ['paused_by_vendor' => true]);
        $held->update(['suspended_for_cash' => false]);

        ApiCache::bust('store');
    }
}
