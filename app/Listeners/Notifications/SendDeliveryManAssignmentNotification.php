<?php

namespace App\Listeners\Notifications;

use App\Events\Order\DeliveryManAssignedToOrder;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationText;

class SendDeliveryManAssignmentNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(DeliveryManAssignedToOrder $event): void
    {
        $order = $event->order;
        $deliveryManPushEnabled = NotificationGate::allows('deliveryman', 'deliveryman_order_assign_unassign', 'push_notification_status');

        if ($event->previousDeliveryMan && $deliveryManPushEnabled) {
            $data = NotificationMessages::deliveryManUnassigned();

            NotificationRouter::toDeliveryMan($event->previousDeliveryMan->fcm_token, $event->previousDeliveryMan->id, $data, context: ['occurrence' => $order->id]);
            $this->userNotifications->recordForDeliveryMan($event->previousDeliveryMan->id, $data, occurrence: $order->id);
        }

        $order->setRelation('delivery_man', $event->deliveryMan);
        $token = $order->is_guest ? $order->guest?->fcm_token : $order->customer?->cm_firebase_token;
        $message = NotificationText::forOrderStatus($order, 'accepted', locale: $order->is_guest ? 'en' : ($order->customer?->current_language_key ?? 'en'));

        if ($message && NotificationRouter::canReachCustomer($token, $order->is_guest ? null : $order->user_id)
            && NotificationGate::allows('customer', 'customer_order_notification', 'push_notification_status')) {
            $data = NotificationMessages::orderStatus($order, $message);

            NotificationRouter::toCustomer($token, $order->is_guest ? null : $order->user_id, $data);

            if (! $order->is_guest) {
                $this->userNotifications->record($order->user_id, $data);
            }
        }

        if ($deliveryManPushEnabled) {
            $data = NotificationMessages::deliveryManAssigned($order->id);

            NotificationRouter::toDeliveryMan($event->deliveryMan->fcm_token, $event->deliveryMan->id, $data);
            $this->userNotifications->recordForDeliveryMan($event->deliveryMan->id, $data);
        }
    }
}
