<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManCashPaidOnline;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\CollectCashMail;
use App\Support\Notification\NotificationGate;

class SendDeliveryManCashPaidOnlineNotification
{
    public function handle(DeliveryManCashPaidOnline $event): void
    {
        if (NotificationGate::canSendMail('cash_collect_mail_status_dm', 'deliveryman', 'deliveryman_collect_cash')) {
            SendMailNotification::to($event->deliveryMan->getRawOriginal('email'), new CollectCashMail($event->transaction, $event->deliveryMan));
        }
    }
}
