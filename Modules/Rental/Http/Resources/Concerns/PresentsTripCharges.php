<?php

namespace Modules\Rental\Http\Resources\Concerns;

use Modules\Rental\Entities\Trips;

/**
 * The charges block on customer and vendor trip payloads (charges plan, step 2): the terms agreed
 * at booking and, once the trip completed, what was settled into its fare; plus the security deposit and documents.
 */
trait PresentsTripCharges
{
    protected function chargesBlock(Trips $trip): array
    {
        return [
            'charges' => [
                'terms' => $trip->charges_snapshot,
                'returned_at' => $trip->returned_at?->toDateTimeString(),
                'settled_at' => $trip->settled_at?->toDateTimeString(),
                'extra_time_minutes' => (int) $trip->extra_time_minutes,
                'extra_time_charge' => (float) $trip->extra_time_charge,
                'extra_time_tax' => (float) $trip->extra_time_tax,
                'fuel_cost' => (float) $trip->fuel_cost,
                'toll_cost' => (float) $trip->toll_cost,
                'settlement_note' => $trip->settlement_note,
            ],
            'deposit' => $this->depositBlock($trip),
            'customer_documents' => $this->customerDocumentsBlock($trip),
        ];
    }

    /** The documents a self-driven trip needed (licence, identity), current files; null when it needed none. */
    protected function customerDocumentsBlock(Trips $trip): ?array
    {
        $documents = app(\Modules\Rental\Services\Trip\RentalCustomerDocumentService::class);
        if (! $documents->tripNeedsDocuments($trip)) {
            return null;
        }

        return \Modules\Rental\Http\Resources\Customer\Document\CustomerDocumentResource::collection($documents->forTrip($trip))->resolve();
    }

    /** The self-driven security deposit and its claim; null when the trip has none. */
    protected function depositBlock(Trips $trip): ?array
    {
        $deposits = app(\Modules\Rental\Services\Trip\TripDepositService::class);
        $deposit = $deposits->of($trip);
        if (! $deposit || $deposit->amount <= 0) {
            return null;
        }

        $claimable = $deposits->isClaimable($trip);

        return [
            'amount' => $deposit->amount,
            // unpaid | paid (held) | claimed (under review) | settled (approved)
            'status' => $deposit->status,
            'payment_method' => $deposit->payment_method,
            'paid_at' => $deposit->paid_at?->toDateTimeString(),
            // The customer may claim it now (trip completed with the fare paid, or cancelled).
            'claimable' => $claimable,
            // Where it may go: {wallet: bool, offline: bool}; offline methods come from offline_payment_method_list.
            'claim_options' => $claimable ? $deposits->claimOptions($trip) : null,
            'processing_days' => $deposits->processingDays(),
            'processing_time' => $deposits->processingTime()['value'] ?? null,
            'processing_unit' => $deposits->processingTime()['unit'] ?? null,
            'claim' => $deposit->claimed_at ? [
                // under_review | approved
                'status' => $deposit->status === \Modules\Rental\Entities\TripDeposit::SETTLED ? 'approved' : 'under_review',
                'method' => $deposit->claim_method,
                'method_name' => $deposit->claim_method === 'offline' ? ($deposit->claim_info['method_name'] ?? null) : 'wallet',
                'info' => $deposit->claim_info,
                'claimed_at' => $deposit->claimed_at?->toDateTimeString(),
                'approved_at' => $deposit->settled_at?->toDateTimeString(),
                'refunded_amount' => $deposit->refunded_amount,
                'deduction_amount' => $deposit->deduction_amount,
                'deduction_reason' => $deposit->deduction_reason,
            ] : null,
        ];
    }
}
