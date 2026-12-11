<?php

namespace App\Listeners\Notifications;

use App\Events\Store\VendorAccountReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\VendorSelfRegistration;
use App\Support\Notification\NotificationGate;

/**
 * Tells a vendor their ACCOUNT was approved or denied. Same template and switches as the
 * store-registration review mail — the account has no module of its own — addressed by the
 * owner's name, since no store is involved yet.
 */
class SendVendorAccountReviewNotification
{
    public function handle(VendorAccountReviewed $event): void
    {
        $settingKey = $event->approved ? 'approve_mail_status_store' : 'deny_mail_status_store';
        $template = $event->approved ? 'store_registration_approval' : 'store_registration_deny';

        if (! NotificationGate::canSendMail($template, 'store', $settingKey)) {
            return;
        }

        SendMailNotification::to(
            $event->vendor->getRawOriginal('email'),
            new VendorSelfRegistration($event->approved ? 'approved' : 'denied', trim($event->vendor->f_name.' '.$event->vendor->l_name)),
        );
    }
}
