<?php

namespace Modules\Rental\Listeners\Concerns;

use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationLinks;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;
use Modules\Rental\Entities\Trips;

/**
 * Customer / provider delivery for trip notifications, as the trip booked / status listeners do it:
 * gated by customer_trip_notification / provider_trip_notification, pushed through the router and
 * recorded in the in-app notification list.
 */
trait NotifiesTripParties
{
    protected function notifyCustomer(Trips $trip, array $data): void
    {
        $trip->loadMissing($trip->is_guest ? ['guest'] : ['customer']);
        $token = $trip->is_guest ? $trip->guest?->fcm_token : $trip->customer?->cm_firebase_token;
        $userId = $trip->is_guest ? null : $trip->user_id;

        if (! NotificationRouter::canReachCustomer($token, $userId)
            || ! NotificationGate::allowsForRental('customer', 'customer_trip_notification', 'push_notification_status')) {
            return;
        }

        NotificationRouter::toCustomer($token, $userId, $data);

        if ($userId) {
            app(UserNotificationService::class)->record($userId, $data, 'trip');
        }
    }

    protected function notifyProvider(Trips $trip, array $data): void
    {
        if (! NotificationGate::allowsForRental('provider', 'provider_trip_notification', 'push_notification_status', storeId: $trip->provider_id)) {
            return;
        }

        $trip->loadMissing('provider.vendor');
        $vendor = $trip->provider?->vendor;
        if (! $vendor) {
            return;
        }

        $data = VendorAudience::tag($data, $trip->provider);
        NotificationRouter::toVendor(
            $vendor->firebase_token,
            $vendor->id,
            $data,
            webTopic: "store_panel_{$trip->provider_id}_message",
            webTopicLink: NotificationLinks::vendorTrips(),
        );

        if (NotificationRouter::canReachVendor($vendor->firebase_token, $vendor->id)) {
            app(UserNotificationService::class)->recordForVendor($vendor->id, $data, 'trip');
        }
    }

    protected function money(float $amount): string
    {
        return app(\App\Services\System\CurrencyService::class)->format($amount);
    }
}
