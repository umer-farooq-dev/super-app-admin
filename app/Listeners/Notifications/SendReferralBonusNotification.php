<?php

namespace App\Listeners\Notifications;

use App\Events\Wallet\ReferralBonusCredited;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendReferralBonusNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(ReferralBonusCredited $event): void
    {
        if (! NotificationGate::allows('customer', 'customer_referral_bonus_earning', 'push_notification_status')) {
            return;
        }

        if (! NotificationRouter::canReachCustomer($event->user->cm_firebase_token, $event->user->id)) {
            return;
        }

        $data = NotificationMessages::referralWalletCredit($event->amount, $event->referredName, $event->pushData);

        NotificationRouter::toCustomer($event->user->cm_firebase_token, $event->user->id, $data);
        $this->userNotifications->record($event->user->id, $data);
    }
}
