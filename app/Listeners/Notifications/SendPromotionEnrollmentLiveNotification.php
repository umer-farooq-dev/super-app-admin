<?php

namespace App\Listeners\Notifications;

use App\Events\Promotion\PromotionEnrollmentWentLive;
use App\Listeners\Notifications\Concerns\NotifiesPromotionEnrollment;

class SendPromotionEnrollmentLiveNotification
{
    use NotifiesPromotionEnrollment;

    public function handle(PromotionEnrollmentWentLive $event): void
    {
        $this->guard(function () use ($event) {
            $this->pushToStore($event->promotion, $event->store, $this->messageKey($event->promotion, 'store_{p}_join_approval'), $event->offer, translate('messages.Offer is live'));
            $this->mailAdmin($event->promotion, $event->store, $event->offer, $this->messageKey($event->promotion, 'admin_{p}_invitation_accepted'));
            $this->broadcastToCustomers($event->promotion, $event->offer, $event->store);
        });
    }
}
