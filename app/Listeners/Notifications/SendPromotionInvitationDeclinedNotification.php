<?php

namespace App\Listeners\Notifications;

use App\Events\Promotion\PromotionInvitationDeclined;
use App\Listeners\Notifications\Concerns\NotifiesPromotionEnrollment;

class SendPromotionInvitationDeclinedNotification
{
    use NotifiesPromotionEnrollment;

    public function handle(PromotionInvitationDeclined $event): void
    {
        $this->guard(function () use ($event) {
            $this->mailAdmin($event->promotion, $event->store, $event->offer, $this->messageKey($event->promotion, 'admin_{p}_invitation_declined'));
        });
    }
}
