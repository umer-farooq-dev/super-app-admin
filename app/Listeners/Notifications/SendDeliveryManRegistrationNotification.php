<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManRegistered;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\DmRegistration;
use App\Mail\DmSelfRegistration;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationGate;

class SendDeliveryManRegistrationNotification
{
    public function __construct(private readonly AdminService $admins) {}

    public function handle(DeliveryManRegistered $event): void
    {
        if (NotificationGate::canSendMail('registration_mail_status_dm', 'deliveryman', 'deliveryman_registration')) {
            SendMailNotification::to($event->deliveryMan->getRawOriginal('email'), new DmSelfRegistration('pending', $event->deliveryMan));
        }

        if (NotificationGate::canSendMail('dm_registration_mail_status_admin', 'admin', 'deliveryman_self_registration')) {
            SendMailNotification::to($this->admins->findSuperAdminEmail(), new DmRegistration('pending', $event->deliveryMan));
        }
    }
}
