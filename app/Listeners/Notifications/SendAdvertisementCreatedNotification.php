<?php

namespace App\Listeners\Notifications;

use App\Events\Store\AdvertisementCreatedByAdmin;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\AdversitementStatusMail;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendAdvertisementCreatedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(AdvertisementCreatedByAdmin $event): void
    {
        $advertisement = $event->advertisement;
        $store = $advertisement->store;

        if (NotificationGate::allows('store', 'store_advertisement_create_by_admin', 'push_notification_status', storeId: $store?->id) && NotificationRouter::canReachVendor($store?->vendor?->firebase_token, $store?->vendor_id)) {
            $data = NotificationMessages::advertisementCreatedByAdmin($advertisement);

            $data = VendorAudience::tag($data, $store);

            NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
            $this->userNotifications->recordForVendor($store->vendor_id, $data);
        }

        if (NotificationGate::canSendMail('advertisement_create_mail_status_store', 'store', 'store_advertisement_create_by_admin', storeId: $store?->id)) {
            SendMailNotification::to(
                $store?->getRawOriginal('email'),
                new AdversitementStatusMail($store?->name, 'advertisement_create', $advertisement->id),
            );
        }
    }
}
