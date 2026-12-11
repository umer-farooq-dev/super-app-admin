<?php

namespace Modules\Rental\Listeners;

use Modules\Rental\Events\TripDepositClaimApproved;
use Modules\Rental\Listeners\Concerns\NotifiesTripParties;
use Modules\Rental\Services\Trip\TripDepositService;
use Modules\Rental\Support\TripNotificationMessages;

/**
 * An approved deposit claim: the customer hears where the money goes (wallet, or the offline
 * method they chose) and about any deduction; the provider hears about a deduction credited to them.
 */
class SendTripDepositRefundNotification
{
    use NotifiesTripParties;

    public function handle(TripDepositClaimApproved $event): void
    {
        $trip = $event->trip;
        $deposit = app(TripDepositService::class)->of($trip);
        if (! $deposit) {
            return;
        }

        $refund = (float) $deposit->refunded_amount;
        $deduction = (float) $deposit->deduction_amount;

        $refundLine = match (true) {
            $refund <= 0 => null,
            $deposit->claim_method === TripDepositService::CLAIM_WALLET => translate('messages.:amount has been refunded to your wallet.', ['amount' => $this->money($refund)]),
            default => translate('messages.Your deposit refund of :amount is approved and will be sent through :method.', [
                'amount' => $this->money($refund),
                'method' => $deposit->claim_info['method_name'] ?? translate('messages.offline payment'),
            ]),
        };
        $deductionLine = $deduction > 0
            ? translate('messages.:amount was deducted from your security deposit (:reason).', ['amount' => $this->money($deduction), 'reason' => $deposit->deduction_reason])
            : null;

        $this->notifyCustomer($trip, TripNotificationMessages::forDeposit(
            $trip,
            implode(' ', array_filter([$deductionLine, $refundLine])),
            translate('messages.Security deposit refund'),
        ));

        if ($deduction > 0) {
            $this->notifyProvider($trip, TripNotificationMessages::forDeposit(
                $trip,
                translate('messages.:amount from the trip #:id security deposit was added to your earnings.', ['amount' => $this->money($deduction), 'id' => $trip->id]),
            ));
        }
    }
}
