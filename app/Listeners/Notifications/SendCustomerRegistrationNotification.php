<?php

namespace App\Listeners\Notifications;

use App\Events\Account\CustomerRegistered;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\CustomerRegistration;
use App\Support\Notification\NotificationGate;

class SendCustomerRegistrationNotification
{
    public function handle(CustomerRegistered $event): void
    {
        if (! NotificationGate::canSendMail('registration_mail_status_user', 'customer', 'customer_registration')) {
            return;
        }

        SendMailNotification::to($event->customer->getRawOriginal('email'), new CustomerRegistration($event->name));
    }
}
