<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderSwitchedToCashOnDelivery;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\PlaceOrder;
use App\Support\Notification\NotificationGate;

class SendCashOnDeliverySwitchNotification
{
    public function handle(OrderSwitchedToCashOnDelivery $event): void
    {
        $order = $event->order;

        if (! NotificationGate::canSendMail('place_order_mail_status_user', 'customer', 'customer_order_notification')) {
            return;
        }

        $email = $order->is_guest
            ? (json_decode((string) $order->delivery_address, true)['contact_person_email'] ?? null)
            : $order->customer?->getRawOriginal('email');

        SendMailNotification::to($email, new PlaceOrder($order->id));
    }
}
