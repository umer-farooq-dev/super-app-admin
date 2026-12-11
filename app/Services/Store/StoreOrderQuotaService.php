<?php

namespace App\Services\Store;

use App\Services\BaseService;

/**
 * Counts an order against a subscription store's order quota.
 *
 * Moved here verbatim from `Helpers::increment_order_count()` (doc section 123), which now
 * delegates to it. Five call sites in three files still use the helper, and all three are a service or an
 * entity (`OrderService` twice, Rental's `TripService` twice, `ServiceBooking` once), so a service layer
 * was reaching into `CentralLogics` for this.
 *
 * It takes the store, or the provider of a rental trip or service booking, which are `Store` rows too.
 * Reads `store_sub`, which is **null when the store's newest subscription row is inactive** even if an
 * older row is active (it is a `latestOfMany` with a `where`, doc section 121), and in that case
 * nothing is counted.
 */
class StoreOrderQuotaService extends BaseService
{
    /** Always answers true; the return value is not a signal that anything was counted. */
    public function increment($store)
    {
        $store_sub = $store->store_sub;
        if ($store->store_business_model == 'subscription' && isset($store_sub) && $store_sub->max_order != 'unlimited') {
            $store_sub->increment('max_order', 1);
        }

        return true;
    }
}
