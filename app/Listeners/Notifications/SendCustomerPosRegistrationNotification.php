<?php

namespace App\Listeners\Notifications;

use App\Events\Account\CustomerRegisteredAtPos;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\CustomerRegistrationPOS;
use App\Support\Notification\NotificationGate;

class SendCustomerPosRegistrationNotification
{
    public function handle(CustomerRegisteredAtPos $event): void
    {
        if (! NotificationGate::canSendMail('pos_registration_mail_status_user', 'customer', 'customer_pos_registration')) {
            return;
        }

        $customer = $event->customer;
        $email = $customer->getRawOriginal('email');

        SendMailNotification::to(
            $email,
            new CustomerRegistrationPOS($customer->f_name.' '.$customer->l_name, $email, $event->temporaryPassword),
        );
    }
}
