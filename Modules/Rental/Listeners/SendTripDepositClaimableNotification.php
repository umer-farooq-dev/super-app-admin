<?php

namespace Modules\Rental\Listeners;

use Modules\Rental\Events\TripPaymentStatusChanged;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Listeners\Concerns\NotifiesTripParties;
use Modules\Rental\Services\Trip\TripDepositService;
use Modules\Rental\Support\TripNotificationMessages;

/**
 * The trip is over and the deposit can be claimed: completed with the fare paid (status or payment
 * change), or canceled. Reminds the customer to claim it and how long the refund takes.
 */
class SendTripDepositClaimableNotification
{
    use NotifiesTripParties;

    public function handle(TripStatusChanged|TripPaymentStatusChanged $event): void
    {
        $trip = $event->trip;
        if ($trip->is_guest || ! in_array($trip->trip_status, ['completed', 'canceled'], true)) {
            return;
        }
        // A payment change matters only for a completed trip; a canceled one was already told.
        if ($event instanceof TripPaymentStatusChanged && $trip->trip_status !== 'completed') {
            return;
        }

        $deposits = app(TripDepositService::class);
        if (! $deposits->isClaimable($trip)) {
            return;
        }

        $time = $deposits->processingTime();
        $message = translate('messages.Your trip has ended. Claim your security deposit refund of :amount.', ['amount' => $this->money((float) $deposits->of($trip)->amount)])
            .($time ? ' '.$this->refundTime($time) : '');

        $this->notifyCustomer($trip, TripNotificationMessages::forDeposit($trip, $message, translate('messages.Claim your security deposit')));
    }

    /** "The refund takes about 5 hours.", with the singular for 1. */
    private function refundTime(array $time): string
    {
        $one = $time['value'] === 1;

        return $time['unit'] === 'hour'
            ? ($one ? translate('messages.The refund takes about 1 hour.') : translate('messages.The refund takes about :hours hours.', ['hours' => $time['value']]))
            : ($one ? translate('messages.The refund takes about 1 day.') : translate('messages.The refund takes about :days days.', ['days' => $time['value']]));
    }
}
