<?php

namespace App\Support;

/** The success toast of a payout status change: says what happened, not just "Status updated". */
class DisbursementStatusMessage
{
    public static function for(?string $status): string
    {
        return match ($status) {
            'completed' => translate('messages.Payout marked as completed'),
            'canceled' => translate('messages.Payout canceled'),
            'pending' => translate('messages.Payout set back to pending'),
            default => translate('messages.Status updated'),
        };
    }
}
