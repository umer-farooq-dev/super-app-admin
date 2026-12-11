<?php

namespace App\Listeners\Notifications;

use App\Events\Promotion\BundleCreatedByAdmin;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendBundleCreatedByAdminNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(BundleCreatedByAdmin $event): void
    {
        $vendor = $event->bundle->loadMissing('store.vendor')->store?->vendor;

        if (! $vendor || ! NotificationRouter::canReachVendor($vendor->firebase_token, $vendor->id)) {
            return;
        }

        $data = NotificationMessages::bundleCreatedByAdmin($event->bundle->name);

        $data = VendorAudience::tag($data, $event->bundle->store);
        NotificationRouter::toVendor($vendor->firebase_token, $vendor->id, $data);
        $this->userNotifications->recordForVendor($vendor->id, $data);
    }
}
