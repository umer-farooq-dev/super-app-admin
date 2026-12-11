<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderPaidOnline;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\OrderVerificationMail;
use App\Support\Notification\NotificationGate;
use App\Support\Settings\BusinessRules;

class SendOrderPaidOnlineNotification
{
    public function handle(OrderPaidOnline $event): void
    {
        $order = $event->order;

        if (! BusinessRules::deliveryVerificationEnabled() || ! NotificationGate::canSendMail('order_verification_mail_status_user', 'customer', 'customer_delivery_verification')) {
            return;
        }

        if ($order->is_guest == 0) {
            SendMailNotification::to($order->customer?->getRawOriginal('email'), new OrderVerificationMail($order->otp, $order->customer?->f_name));
        }

        $address = json_decode((string) $order->delivery_address, true);

        if ($order->is_guest == 1 && isset($address['contact_person_email'])) {
            SendMailNotification::to($address['contact_person_email'], new OrderVerificationMail($order->otp, $address['contact_person_name'] ?? null));
        }
    }
}
