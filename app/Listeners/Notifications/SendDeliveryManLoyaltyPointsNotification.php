<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManLoyaltyPointsChanged;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendDeliveryManLoyaltyPointsNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(DeliveryManLoyaltyPointsChanged $event): void
    {
        $deliveryMan = $event->deliveryMan;

        if (! NotificationRouter::canReachDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id) || ! NotificationGate::allows('deliveryman', 'deliveryman_loyalty_point_transaction', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::deliveryManLoyaltyPoint(
            $event->transaction->id,
            $event->earned
                ? translate('You have earned').' '.$event->points.' '.translate('Loyalty Points')
                : translate('You have converted').' '.$event->points.' '.translate('Loyalty Points'),
        );

        NotificationRouter::toDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id, $data);
        $this->userNotifications->recordForDeliveryMan($deliveryMan->id, $data);
    }
}
