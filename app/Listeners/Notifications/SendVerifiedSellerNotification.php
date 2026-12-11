<?php

namespace App\Listeners\Notifications;

use App\Events\Store\StoreVerifiedBadgeChanged;
use App\Jobs\Notification\SendPushNotification;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationLinks;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendVerifiedSellerNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(StoreVerifiedBadgeChanged $event): void
    {
        $store = $event->store;
        $vendor = $store->vendor;
        $name = (string) $store->name;

        $data = VendorAudience::tag(
            $event->verified ? NotificationMessages::verifiedSeller($name) : NotificationMessages::verifiedSellerRemoved($name),
            $store,
        );
        // Each toggle is its own notification (see StoreVerifiedBadgeChanged::$occurrence).
        $context = ['occurrence' => $event->occurrence];

        // The store's panel: its own topic, as for a store approval -- NotificationRouter only
        // uses a web topic when the app is offline, and the panel has no socket.
        SendPushNotification::toTopic(
            data: $data,
            topic: "store_panel_{$store->id}_message",
            type: 'verified_badge',
            webPushLink: NotificationLinks::vendorPanel(''),
            context: $context,
        );

        if (NotificationRouter::canReachVendor($vendor?->firebase_token, $vendor?->id)) {
            NotificationRouter::toVendor($vendor->firebase_token, $vendor->id, $data, $context);
        }

        // Saved whether or not the app could be reached: a vendor who only uses the web panel
        // still finds it in the notification list.
        $this->userNotifications->recordForVendor($vendor?->id, $data, null, $event->occurrence);
    }
}
