<?php

namespace App\Listeners\Notifications;

use App\Events\Order\RepeatOrderRescheduled;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

/**
 * Tells the customer the new time of a repeat order the admin or the store moved. It rides on the
 * customer's order-notification switch: a reschedule is news about an order they placed, like a
 * status change, and has no setting of its own.
 */
class SendRepeatOrderRescheduledNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(RepeatOrderRescheduled $event): void
    {
        $order = $event->order->loadMissing(['customer', 'guest']);
        $token = $order->is_guest ? $order->guest?->fcm_token : $order->customer?->cm_firebase_token;

        if (NotificationGate::allows('customer', 'customer_order_notification', 'push_notification_status')
            && NotificationRouter::canReachCustomer($token, $order->is_guest ? null : $order->user_id)) {
            $data = NotificationMessages::repeatOrderRescheduled($order);

            NotificationRouter::toCustomer($token, $order->is_guest ? null : $order->user_id, $data);

            if (! $order->is_guest) {
                $this->userNotifications->record($order->user_id, $data);
            }
        }
    }
}
