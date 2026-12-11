<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManReferralCodeUsed;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendDeliveryManReferralCodeUsedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(DeliveryManReferralCodeUsed $event): void
    {
        if (! NotificationGate::allows('deliveryman', 'deliveryman_referral_notification', 'push_notification_status')) {
            return;
        }

        if (! NotificationRouter::canReachDeliveryMan($event->referrer->fcm_token, $event->referrer->id)) {
            return;
        }

        $data = NotificationMessages::deliveryManReferralUsed();

        NotificationRouter::toDeliveryMan($event->referrer->fcm_token, $event->referrer->id, $data);
        $this->userNotifications->recordForDeliveryMan($event->referrer->id, $data);
    }
}
