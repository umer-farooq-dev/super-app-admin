<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManApplicationReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\DmSelfRegistration;
use App\Support\Notification\NotificationGate;

class SendDeliveryManApplicationReviewNotification
{
    public function handle(DeliveryManApplicationReviewed $event): void
    {
        $mailTemplate = $event->approved ? 'approve_mail_status_dm' : 'deny_mail_status_dm';
        $settingKey = $event->approved ? 'deliveryman_registration_approval' : 'deliveryman_registration_deny';

        if (! NotificationGate::canSendMail($mailTemplate, 'deliveryman', $settingKey)) {
            return;
        }

        SendMailNotification::to(
            $event->deliveryMan->getRawOriginal('email'),
            new DmSelfRegistration($event->approved ? 'approved' : 'denied', $event->deliveryMan),
        );
    }
}
