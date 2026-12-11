<?php

namespace App\Listeners\Notifications;

use App\Events\Promotion\PromotionStoreRemoved;
use App\Listeners\Notifications\Concerns\NotifiesPromotionEnrollment;

class SendPromotionStoreRemovedNotification
{
    use NotifiesPromotionEnrollment;

    public function handle(PromotionStoreRemoved $event): void
    {
        $this->guard(function () use ($event) {
            $this->pushToStore($event->promotion, $event->store, $this->messageKey($event->promotion, 'store_{p}_join_rejection'), $event->offer, translate('messages.Removed from offer'));
        });
    }
}
