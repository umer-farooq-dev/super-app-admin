<?php

namespace App\Listeners\Notifications;

use App\Events\Store\AdvertisementStatusChanged;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\AdversitementStatusMail;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendAdvertisementStatusNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(AdvertisementStatusChanged $event): void
    {
        [$settingKey, $mailTemplate, $mailType, $title, $description] = match ($event->status) {
            'denied' => ['store_advertisement_deny', 'advertisement_deny_mail_status_store', 'advertisement_deny', translate('Advertisement Denied'), translate('Admin has denied your advertisement')],
            'paused' => ['store_advertisement_pause', 'advertisement_pause_mail_status_store', 'advertisement_pause', translate('Advertisement Paused'), translate('Admin has paused your advertisement')],
            'resumed' => ['store_advertisement_resume', 'advertisement_resume_mail_status_store', 'advertisement_resume', translate('Advertisement Resumed'), translate('Admin has resumed your advertisement')],
            default => ['store_advertisement_approval', 'advertisement_approved_mail_status_store', 'advertisement_approved', translate('Advertisement Approved'), translate('Admin has approved your advertisement')],
        };

        $advertisement = $event->advertisement;
        $store = $advertisement->store;

        if (NotificationGate::allows('store', $settingKey, 'push_notification_status', storeId: $store?->id) && NotificationRouter::canReachVendor($store?->vendor?->firebase_token, $store?->vendor_id)) {
            $data = NotificationMessages::advertisementNotice($advertisement, $title, $description);

            $data = VendorAudience::tag($data, $store);

            NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
            $this->userNotifications->recordForVendor($store->vendor_id, $data);
        }

        if (NotificationGate::canSendMail($mailTemplate, 'store', $settingKey, storeId: $store?->id)) {
            SendMailNotification::to($store?->getRawOriginal('email'), new AdversitementStatusMail($store?->name, $mailType, $advertisement->id));
        }
    }
}
