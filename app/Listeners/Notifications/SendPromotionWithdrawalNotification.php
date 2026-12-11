<?php

namespace App\Listeners\Notifications;

use App\Events\Promotion\PromotionEnrollmentWithdrawn;
use App\Listeners\Notifications\Concerns\NotifiesPromotionEnrollment;

class SendPromotionWithdrawalNotification
{
    use NotifiesPromotionEnrollment;

    public function handle(PromotionEnrollmentWithdrawn $event): void
    {
        $this->guard(function () use ($event) {
            $this->pushToStore($event->promotion, $event->store, $this->messageKey($event->promotion, 'store_{p}_offer_withdrawn'), $event->offer, translate('messages.Offer left'));
            $this->mailAdmin($event->promotion, $event->store, $event->offer, $this->messageKey($event->promotion, 'admin_withdrawn'));
        });
    }
}
