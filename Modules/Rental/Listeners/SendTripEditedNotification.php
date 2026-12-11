<?php

namespace Modules\Rental\Listeners;

use Modules\Rental\Events\TripEdited;
use Modules\Rental\Listeners\Concerns\NotifiesTripParties;
use Modules\Rental\Support\TripNotificationMessages;

/** Tells the customer that the admin or the provider changed their pending trip. */
class SendTripEditedNotification
{
    use NotifiesTripParties;

    public function handle(TripEdited $event): void
    {
        $this->notifyCustomer($event->trip, TripNotificationMessages::forEdit($event->trip));
    }
}
