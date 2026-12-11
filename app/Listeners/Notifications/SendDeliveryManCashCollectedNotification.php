<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManCashCollected;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\CollectCashMail;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendDeliveryManCashCollectedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(DeliveryManCashCollected $event): void
    {
        $deliveryMan = $event->deliveryMan;

        if (NotificationRouter::canReachDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id) && NotificationGate::allows('deliveryman', 'deliveryman_collect_cash', 'push_notification_status')) {
            $data = NotificationMessages::cashCollectedByAdmin();

            NotificationRouter::toDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id, $data, context: ['occurrence' => $event->transaction->id]);
            $this->userNotifications->recordForDeliveryMan($deliveryMan->id, $data, occurrence: $event->transaction->id);
        }

        if (NotificationGate::canSendMail('cash_collect_mail_status_dm', 'deliveryman', 'deliveryman_collect_cash')) {
            SendMailNotification::to($deliveryMan->getRawOriginal('email'), new CollectCashMail($event->transaction, $deliveryMan), context: ['occurrence' => $event->transaction->id]);
        }
    }
}
