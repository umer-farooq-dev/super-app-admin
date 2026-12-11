<?php

namespace App\Listeners\Notifications;

use App\Events\Account\CustomerReferralCodeUsed;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendCustomerReferralCodeUsedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(CustomerReferralCodeUsed $event): void
    {
        if (! NotificationGate::allows('customer', 'customer_new_referral_join', 'push_notification_status')) {
            return;
        }

        if (! NotificationRouter::canReachCustomer($event->referrer->cm_firebase_token, $event->referrer->id)) {
            return;
        }

        $data = NotificationMessages::referralCodeUsed($event->firstName, $event->lastName);

        NotificationRouter::toCustomer($event->referrer->cm_firebase_token, $event->referrer->id, $data);
        $this->userNotifications->record($event->referrer->id, $data);
    }
}
