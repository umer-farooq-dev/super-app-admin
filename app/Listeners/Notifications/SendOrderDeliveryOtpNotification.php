<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderDeliveryOtpRequested;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendOrderDeliveryOtpNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(OrderDeliveryOtpRequested $event): void
    {
        $order = $event->order;
        $token = $order->is_guest == 0 ? $order->customer?->cm_firebase_token : $order->guest?->fcm_token;

        if (! NotificationRouter::canReachCustomer($token, $order->is_guest ? null : $order->user_id)
            || ! NotificationGate::allows('customer', 'customer_delivery_verification', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::orderReadyOtp($order);

        NotificationRouter::toCustomer($token, $order->is_guest ? null : $order->user_id, $data);

        if (! $order->is_guest) {
            $this->userNotifications->record($order->user_id, $data);
        }
    }
}
