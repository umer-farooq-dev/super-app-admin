<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManReferralBonusCredited;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendDeliveryManReferralBonusNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(DeliveryManReferralBonusCredited $event): void
    {
        $deliveryMan = $event->deliveryMan;

        if (! NotificationRouter::canReachDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id) || ! NotificationGate::allows('deliveryman', 'deliveryman_referral_bonus', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::deliveryManReferralBonus($event->amount, $event->referralHistory->id);

        NotificationRouter::toDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id, $data);
        $this->userNotifications->recordForDeliveryMan($deliveryMan->id, $data);
    }
}
