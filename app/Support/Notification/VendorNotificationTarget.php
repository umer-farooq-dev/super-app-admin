<?php

namespace App\Support\Notification;

use App\Models\UserNotification;

/**
 * Where a vendor's notification should take them when they act on it.
 *
 * Only the destination. Selecting the store is the caller's job, because the scope
 * switch has to happen whether or not the type is mapped here.
 *
 * Deliberately small: a type nobody has mapped yet falls back to the store's own
 * dashboard, which is always correct after the scope switch and never a dead link.
 * Add a type here when its page is worth landing on directly, not before.
 */
class VendorNotificationTarget
{
    /**
     * `[route name, parameters]`, ready for `redirect()->route(...)`.
     */
    public static function for(UserNotification $notification): array
    {
        $data = self::data($notification);
        $type = (string) ($data['type'] ?? '');
        $orderId = $data['order_id'] ?? null;

        // An order notification names its order, so it can land on the order itself.
        // `order_id` is written as '' rather than null when there is no order, hence
        // filled() instead of a null check.
        if (in_array($type, ['new_order', 'order_status'], true) && filled($orderId)) {
            return ['vendor.order.details', ['id' => $orderId]];
        }

        return match ($type) {
            'new_order', 'order_status' => ['vendor.order.list', ['status' => 'all']],
            'bogo_offer' => ['vendor.bogo-offer.list', []],
            'happy_hour' => ['vendor.happy-hour.list', []],
            'bundle' => ['vendor.bundle.list', []],
            default => ['vendor.dashboard', []],
        };
    }

    /**
     * The store this notification is about, or null when it is about the business.
     *
     * The column is the authority rather than `data['store_id']`: the column is what
     * the feed filters on, so a row the store feed would show must switch to the same
     * store the feed used.
     */
    public static function storeId(UserNotification $notification): ?int
    {
        return $notification->store_id === null ? null : (int) $notification->store_id;
    }

    /**
     * `data` is a JSON column on some rows and an already-decoded array on others,
     * depending on how it was written. Normalised here so callers never guess.
     */
    public static function data(UserNotification $notification): array
    {
        $data = $notification->data;

        if (is_array($data)) {
            return $data;
        }

        return json_decode((string) $data, true) ?: [];
    }
}
