<?php

namespace App\Support\Notification;

use App\Models\Store;
use App\Models\VendorEmployee;

/**
 * Who a vendor-side notification is about and who else should get it (multi-store plan, Phase 6).
 *
 * A vendor can run several stores, so a push or feed row about one of them says which — the app
 * opens that store on tap (decision #33) — and also reaches the employees working in it. Static,
 * no state: the App\Support style without the memo, as nothing here is reused within a request.
 */
class VendorAudience
{
    /** Adds the store to a notification's data: `store_id` and `store_name` travel in the payload. */
    public static function tag(array $data, mixed $store): array
    {
        if (! $store instanceof Store) {
            $store = $store ? Store::withoutGlobalScopes()->with('translations')->find($store) : null;
        }

        // Overwrites: a listener looping over stores re-tags the same array for each.
        return $store ? array_merge($data, ['store_id' => $store->id, 'store_name' => $store->name]) : $data;
    }

    /**
     * The vendor's employees who work in this store, as [employee id => FCM token].
     *
     * That is every employee the owning vendor has: an employee is the vendor's, not a store's
     * (decision #25), so there is no assignment to check and no Business permission to exempt.
     *
     * Keyed by id so NotificationRouter::fanOut() can presence-route each one, and tokenless staff
     * are kept: they are still reachable over the socket.
     *
     * @return array<int, string|null>
     */
    public static function employeeTargets(mixed $storeId): array
    {
        $vendorId = Store::withoutGlobalScopes()->whereKey($storeId)->value('vendor_id');

        if (! $vendorId) {
            return [];
        }

        return VendorEmployee::where('vendor_id', $vendorId)->pluck('firebase_token', 'id')->all();
    }

    /** @return string[] the FCM tokens among employeeTargets() */
    public static function employeeTokens(mixed $storeId): array
    {
        return array_values(array_unique(array_filter(self::employeeTargets($storeId))));
    }
}
