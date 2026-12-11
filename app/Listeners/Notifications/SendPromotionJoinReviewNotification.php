<?php

namespace App\Listeners\Notifications;

use App\Events\Promotion\PromotionJoinRequestReviewed;
use App\Listeners\Notifications\Concerns\NotifiesPromotionEnrollment;

class SendPromotionJoinReviewNotification
{
    use NotifiesPromotionEnrollment;

    public function handle(PromotionJoinRequestReviewed $event): void
    {
        $this->guard(function () use ($event) {
            if (! $event->approved) {
                $this->pushToStore($event->promotion, $event->store, $this->messageKey($event->promotion, '{p}_join_denied'), $event->offer, translate('messages.Request declined'));
                $this->mailStore($event->promotion, $event->store, $event->offer, $this->mailType($event->promotion, 'deny'));

                return;
            }

            $this->pushToStore($event->promotion, $event->store, $this->messageKey($event->promotion, '{p}_join_accepted'), $event->offer, translate('messages.Request approved'));
            $this->mailStore($event->promotion, $event->store, $event->offer, $this->mailType($event->promotion, 'approve'));
            $this->broadcastToCustomers($event->promotion, $event->offer, $event->store);
        });
    }
}
