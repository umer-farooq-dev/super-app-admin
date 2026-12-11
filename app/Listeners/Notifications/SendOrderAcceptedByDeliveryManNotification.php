<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderAcceptedByDeliveryMan;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\NotificationText;

class SendOrderAcceptedByDeliveryManNotification
{
    public function handle(OrderAcceptedByDeliveryMan $event): void
    {
        $order = $event->order;
        $token = $order->is_guest ? $order->guest?->fcm_token : $order->customer?->cm_firebase_token;
        $message = NotificationText::forOrderStatus($order, 'accepted');

        if (! $message || ! NotificationRouter::canReachCustomer($token, $order->is_guest ? null : $order->user_id)
            || ! NotificationGate::allows('customer', 'customer_order_notification', 'push_notification_status')) {
            return;
        }

        NotificationRouter::toCustomer($token, $order->is_guest ? null : $order->user_id, NotificationMessages::orderStatus($order, $message));
    }
}
