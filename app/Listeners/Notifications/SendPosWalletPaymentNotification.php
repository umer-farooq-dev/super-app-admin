<?php

namespace App\Listeners\Notifications;

use App\Events\Order\PosOrderPaidFromWallet;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendPosWalletPaymentNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(PosOrderPaidFromWallet $event): void
    {
        $token = $event->customer->cm_firebase_token;

        if (! NotificationRouter::canReachCustomer($token, $event->order->is_guest ? null : $event->order->user_id)
            || ! NotificationGate::allows('customer', 'customer_pos_order_wallet_notification', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::posOrderWalletDebited($event->order);

        NotificationRouter::toCustomer($token, $event->order->is_guest ? null : $event->order->user_id, $data);

        if (! $event->order->is_guest) {
            $this->userNotifications->record($event->order->user_id, $data);
        }
    }
}
