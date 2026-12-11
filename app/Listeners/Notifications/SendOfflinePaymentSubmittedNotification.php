<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderOfflinePaymentSubmitted;
use App\Jobs\Notification\SendPushNotification;
use App\Support\Notification\NotificationLinks;
use App\Support\Notification\NotificationMessages;

class SendOfflinePaymentSubmittedNotification
{
    public function handle(OrderOfflinePaymentSubmitted $event): void
    {
        SendPushNotification::toTopic(
            data: NotificationMessages::newOrder($event->order, ['zone_id' => $event->order->zone_id]),
            topic: 'admin_message',
            type: 'order_request',
            webPushLink: NotificationLinks::adminOrders(),
        );
    }
}
