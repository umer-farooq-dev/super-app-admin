<?php

namespace App\Listeners\Notifications;

use App\Events\Wallet\CashbackCredited;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendCashbackNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(CashbackCredited $event): void
    {
        if (! NotificationRouter::canReachCustomer($event->customer->cm_firebase_token, $event->customer->id)) {
            return;
        }

        if (! NotificationGate::allows('customer', 'customer_cashback', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::cashbackCredited($event->amount, $event->pushData);

        NotificationRouter::toCustomer($event->customer->cm_firebase_token, $event->customer->id, $data);
        $this->userNotifications->record($event->customer->id, $data);
    }
}
