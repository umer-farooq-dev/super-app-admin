<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderPlaced;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\OrderVerificationMail;
use App\Mail\PlaceOrder;
use App\Support\Notification\NotificationGate;
use App\Support\Settings\BusinessRules;

class SendOrderPlacedNotification
{
    public function handle(OrderPlaced $event): void
    {
        $order = $event->order;

        if ($order->order_status != 'pending') {
            return;
        }

        $address = json_decode((string) $order->delivery_address, true);
        $email = $order->is_guest ? data_get($address, 'contact_person_email') : $order->customer?->getRawOriginal('email');

        if (NotificationGate::canSendMail('place_order_mail_status_user', 'customer', 'customer_order_notification')) {
            SendMailNotification::to($email, new PlaceOrder($order->id));
        }

        if ($order->is_guest && BusinessRules::deliveryVerificationEnabled()
            && NotificationGate::canSendMail('order_verification_mail_status_user', 'customer', 'customer_delivery_verification')) {
            SendMailNotification::to($email, new OrderVerificationMail($order->otp, data_get($address, 'contact_person_name')));
        }
    }
}
