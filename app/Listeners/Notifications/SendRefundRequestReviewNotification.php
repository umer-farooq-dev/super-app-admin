<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderRefundRequestReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\RefundedOrderMail;
use App\Mail\RefundRejected;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendRefundRequestReviewNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(OrderRefundRequestReviewed $event): void
    {
        $order = $event->order;
        $token = $order->is_guest ? $order->guest?->fcm_token : $order->customer?->cm_firebase_token;
        $settingKey = $event->approved ? 'customer_refund_request_approval' : 'customer_refund_request_rejaction';

        if (NotificationRouter::canReachCustomer($token, $order->is_guest ? null : $order->user_id)
            && NotificationGate::allows('customer', $settingKey, 'push_notification_status')) {
            $data = $event->approved ? NotificationMessages::orderRefundApproved($order) : NotificationMessages::orderRefundRejected($order);

            NotificationRouter::toCustomer($token, $order->is_guest ? null : $order->user_id, $data);

            if (! $order->is_guest) {
                $this->userNotifications->record($order->user_id, $data);
            }
        }

        if ($order->is_guest) {
            return;
        }

        $mailTemplate = $event->approved ? 'refund_order_mail_status_user' : 'refund_request_deny_mail_status_user';

        if (NotificationGate::canSendMail($mailTemplate, 'customer', $settingKey)) {
            SendMailNotification::to(
                $order->customer?->getRawOriginal('email'),
                $event->approved ? new RefundedOrderMail($order->id) : new RefundRejected($order->id),
            );
        }
    }
}
