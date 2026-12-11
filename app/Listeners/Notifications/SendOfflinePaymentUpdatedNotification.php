<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderOfflinePaymentUpdated;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendOfflinePaymentUpdatedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(OrderOfflinePaymentUpdated $event): void
    {
        $order = $event->order;
        $token = $order->is_guest ? $order->guest?->fcm_token : $order->customer?->cm_firebase_token;

        if (! NotificationRouter::canReachCustomer($token, $order->is_guest ? null : $order->user_id)
            || ! NotificationGate::allows('customer', 'customer_order_notification', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::offlinePaymentInfoUpdated($order);

        NotificationRouter::toCustomer($token, $order->is_guest ? null : $order->user_id, $data);

        if (! $order->is_guest) {
            $this->userNotifications->record($order->user_id, $data);
        }
    }
}
