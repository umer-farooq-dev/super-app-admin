<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderOfflinePaymentReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\OrderVerificationMail;
use App\Mail\UserOfflinePaymentMail;
use App\Models\Order;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\NotificationText;

class SendOfflinePaymentReviewNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(OrderOfflinePaymentReviewed $event): void
    {
        $event->verified
            ? $this->verified($event->order)
            : $this->denied($event->order, $event->note);
    }

    private function verified(Order $order): void
    {
        $data = NotificationMessages::offlinePaymentApproved($order, NotificationText::forOrderStatus($order, 'offline_verified'));
        $token = $this->customerToken($order);

        if (NotificationRouter::canReachCustomer($token, $order->is_guest ? null : $order->user_id)
            && NotificationGate::allows('customer', 'customer_offline_payment_approve', 'push_notification_status')) {
            $this->push($order, $token, $data);
        }

        if ($order->is_guest != 0) {
            return;
        }

        if (NotificationGate::canSendMail('offline_payment_approve_mail_status_user', 'customer', 'customer_offline_payment_approve')) {
            SendMailNotification::to($order->customer?->getRawOriginal('email'), new UserOfflinePaymentMail($this->customerName($order), 'approved'));
        }

        if ($order->otp && NotificationGate::canSendMail('order_verification_mail_status_user', 'customer', 'customer_delivery_verification')) {
            SendMailNotification::to($order->customer?->getRawOriginal('email'), new OrderVerificationMail($order->otp, $this->customerName($order)));
        }
    }

    private function denied(Order $order, ?string $note): void
    {
        $message = NotificationText::forOrderStatus($order, 'offline_denied');
        $data = NotificationMessages::offlinePaymentRejected($order, $message, $note);
        $token = $this->customerToken($order);

        if (NotificationRouter::canReachCustomer($token, $order->is_guest ? null : $order->user_id)
            && ($message || $note)
            && NotificationGate::allows('customer', 'customer_offline_payment_deny', 'push_notification_status')) {
            $this->push($order, $token, $data);
        }

        if ($order->is_guest == 0 && NotificationGate::canSendMail('offline_payment_deny_mail_status_user', 'customer', 'customer_offline_payment_deny')) {
            SendMailNotification::to($order->customer?->getRawOriginal('email'), new UserOfflinePaymentMail($this->customerName($order), 'denied'));
        }
    }

    private function push(Order $order, mixed $token, array $data): void
    {
        NotificationRouter::toCustomer($token, $order->is_guest ? null : $order->user_id, $data);

        if (! $order->is_guest) {
            $this->userNotifications->record($order->user_id, $data);
        }
    }

    private function customerToken(Order $order): mixed
    {
        return $order->is_guest == 0 ? $order->customer?->cm_firebase_token : $order->guest?->fcm_token;
    }

    private function customerName(Order $order): string
    {
        return $order->customer?->f_name.' '.$order->customer?->l_name;
    }
}
