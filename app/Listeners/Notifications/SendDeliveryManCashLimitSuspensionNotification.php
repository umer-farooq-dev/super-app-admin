<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManSuspendedForCashLimit;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendDeliveryManCashLimitSuspensionNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(DeliveryManSuspendedForCashLimit $event): void
    {
        if (! NotificationGate::allows('deliveryman', 'deliveryman_account_block', 'push_notification_status')) {
            return;
        }

        if (! NotificationRouter::canReachDeliveryMan($event->deliveryMan->fcm_token, $event->deliveryMan->id)) {
            return;
        }

        $data = NotificationMessages::suspendedForCashLimit();

        NotificationRouter::toDeliveryMan($event->deliveryMan->fcm_token, $event->deliveryMan->id, $data);
        $this->userNotifications->recordForDeliveryMan($event->deliveryMan->id, $data);
    }
}
