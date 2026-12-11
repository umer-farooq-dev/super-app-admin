<?php

namespace App\Listeners\Notifications;

use App\Events\Zone\ZoneDeactivated;
use App\Models\Vendor;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendZoneDeactivatedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(ZoneDeactivated $event): void
    {
        $vendors = Vendor::query()
            ->whereHas('stores', fn ($query) => $query->where('zone_id', $event->zone->id)->where('status', 1))
            ->whereNotNull('firebase_token')
            ->where('firebase_token', '!=', '@')
            ->get(['id', 'firebase_token']);

        $data = NotificationMessages::zoneDeactivated($event->zone->name);

        foreach ($vendors as $vendor) {
            NotificationRouter::toVendor($vendor->firebase_token, $vendor->id, $data);
            $this->userNotifications->recordForVendor($vendor->id, $data);
        }
    }
}
