<?php

namespace App\Listeners\Notifications;

use App\Events\Promotion\PromotionInvitationSent;
use App\Listeners\Notifications\Concerns\NotifiesPromotionEnrollment;

class SendPromotionInvitationNotification
{
    use NotifiesPromotionEnrollment;

    public function handle(PromotionInvitationSent $event): void
    {
        $this->guard(function () use ($event) {
            $this->pushToStore($event->promotion, $event->store, $this->messageKey($event->promotion, 'store_{p}_invitation'), $event->offer, translate('messages.New invitation'));
        });
    }
}
