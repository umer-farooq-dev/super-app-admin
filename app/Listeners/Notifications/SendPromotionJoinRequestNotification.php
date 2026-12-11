<?php

namespace App\Listeners\Notifications;

use App\Events\Promotion\PromotionJoinRequested;
use App\Listeners\Notifications\Concerns\NotifiesPromotionEnrollment;

class SendPromotionJoinRequestNotification
{
    use NotifiesPromotionEnrollment;

    public function handle(PromotionJoinRequested $event): void
    {
        $this->guard(function () use ($event) {
            $this->pushToStore($event->promotion, $event->store, $this->messageKey($event->promotion, '{p}_join_request'), $event->offer, translate('messages.Request submitted'));
            $this->mailStore($event->promotion, $event->store, $event->offer, $this->mailType($event->promotion, 'request'));
            $this->mailAdmin($event->promotion, $event->store, $event->offer, $this->messageKey($event->promotion, 'admin_{p}_join_request'));
        });
    }
}
