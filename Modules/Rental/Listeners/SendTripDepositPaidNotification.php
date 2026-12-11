<?php

namespace Modules\Rental\Listeners;

use Modules\Rental\Events\TripDepositPaid;
use Modules\Rental\Listeners\Concerns\NotifiesTripParties;
use Modules\Rental\Support\TripNotificationMessages;

/** Tells the provider the trip's security deposit has been paid. */
class SendTripDepositPaidNotification
{
    use NotifiesTripParties;

    public function handle(TripDepositPaid $event): void
    {
        $trip = $event->trip;

        $this->notifyProvider($trip, TripNotificationMessages::forDeposit(
            $trip,
            translate('messages.Security deposit received for trip #:id', ['id' => $trip->id]),
        ));
    }
}
