<?php

namespace Modules\Rental\Listeners;

use Modules\Rental\Events\TripAssignmentChanged;
use Modules\Rental\Listeners\Concerns\NotifiesTripParties;
use Modules\Rental\Support\TripNotificationMessages;

/** Tells the customer that vehicle units or drivers were assigned to their trip, or swapped. */
class SendTripAssignmentNotification
{
    use NotifiesTripParties;

    public function handle(TripAssignmentChanged $event): void
    {
        $this->notifyCustomer($event->trip, TripNotificationMessages::forAssignment($event->trip, $event->what, $event->swapped));
    }
}
