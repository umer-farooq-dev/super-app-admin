<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManStatusChanged;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\DmSuspendMail;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendDeliveryManStatusNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(DeliveryManStatusChanged $event): void
    {
        $deliveryMan = $event->deliveryMan;
        $settingKey = $event->active ? 'deliveryman_account_unblock' : 'deliveryman_account_block';

        if (NotificationRouter::canReachDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id) && NotificationGate::allows('deliveryman', $settingKey, 'push_notification_status')) {
            $data = $event->active ? NotificationMessages::accountActivated() : NotificationMessages::accountSuspended();

            NotificationRouter::toDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id, $data);
            $this->userNotifications->recordForDeliveryMan($deliveryMan->id, $data);
        }

        $mailTemplate = $event->active ? 'unsuspend_mail_status_dm' : 'suspend_mail_status_dm';

        if ($event->notifyByMail && NotificationGate::canSendMail($mailTemplate, 'deliveryman', $settingKey)) {
            SendMailNotification::to(
                $deliveryMan->getRawOriginal('email'),
                new DmSuspendMail($event->active ? 'unsuspend' : 'suspend', $deliveryMan),
            );
        }
    }
}
