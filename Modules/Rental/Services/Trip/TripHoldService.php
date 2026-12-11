<?php

namespace Modules\Rental\Services\Trip;

use App\Models\Coupon;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\BaseService;
use App\Services\Marketing\CouponService;
use App\Traits\Payment\CustomerTransactionsTrait;
use App\Traits\Payment\ProCustomerSubscriptionTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Rental\Entities\TripDeposit;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Services\Cart\RentalCartService;
use Modules\Rental\Services\Cart\RentalCartUserDataService;
use Modules\Rental\Support\RentalTripTypes;

/**
 * A trip that needs a security deposit is held until the deposit is paid (21 Oct, supersedes
 * C-D15). Booking writes it so the payment has something to point at (`attribute_id`), but the
 * `placed` scope on Trips keeps it from everyone, and the checkout draft is kept.
 *
 *  - place(): the deposit is paid. Everything booking checked is checked again (H-D8) — a trip that
 *    no longer passes is cancelled with its deposit paid, so the customer claims it back through the
 *    usual claim flow. Otherwise it becomes a normal pending trip: the deferred side effects run,
 *    an instant trip's times move to now, the draft is cleared and the provider is told — once.
 *  - clearStale() / clearFor(): the draft the trip was booked from changed or went, or the customer
 *    booked again. A hold with a gateway payment still in progress is cancelled but kept (H-D9), so
 *    a payment landing later finds it; any other hold is deleted with its rows.
 *  - creditOrphanPayment(): the last resort, for a payment whose trip is gone altogether.
 *
 * Every path locks the customer's row first, then the trip or the deposit: two bookings, a payment
 * and a cart change for one customer run one after the other, never interleaved (H-D10).
 *
 * A hold belongs to the checkout draft it was booked from, and so to one checkout key (31 Oct,
 * `hold.checkout_key`, absent for the shared draft): one held trip per customer per device. A cart
 * change, a booking or a placement on one device never touches the hold on another.
 */
class TripHoldService extends BaseService
{
    use CustomerTransactionsTrait;
    use ProCustomerSubscriptionTrait;

    /** An instant trip is meant to start now: its deposit can be paid this long after booking (H-D4). */
    public const INSTANT_PAYABLE_MINUTES = 60;

    /** A hold whose gateway payment started within this window is kept, cancelled, when cleared. */
    public const PAYMENT_IN_FLIGHT_HOURS = 24;

    public const REPLACED_REASON = 'Replaced before the deposit was paid';

    /** Held trips the customer can still pay: not the ones cancelled while a payment was in flight. */
    public static function activeHolds(): Builder
    {
        return Trips::held()->where('trips.trip_status', '!=', 'canceled');
    }

    /** Until when a held trip's deposit may be paid: a scheduled one until pickup, an instant one for an hour. */
    public static function payableUntil(Trips $trip): Carbon
    {
        return $trip->scheduled
            ? Carbon::parse($trip->schedule_at)
            : Carbon::parse($trip->created_at)->addMinutes(self::INSTANT_PAYABLE_MINUTES);
    }

    /** The checkout key a held trip was booked under; null for the shared draft. */
    public static function checkoutKeyOf(Trips $trip): ?string
    {
        return data_get($trip->hold, 'checkout_key');
    }

    /** The customer's held trip on this device, if any — the cart shows it as "Complete payment". */
    public function heldTripFor(mixed $userId, ?string $checkoutKey): ?Trips
    {
        return $userId
            ? self::activeHolds()->where('user_id', $userId)->with('deposit')->latest('id')->get()
                ->first(fn (Trips $trip) => self::checkoutKeyOf($trip) === $checkoutKey)
            : null;
    }

    /** Drops the customer's held trips on this device that weren't booked from the draft as it is now. */
    public function clearStale(array $context): void
    {
        if ($context['is_guest'] || ! $context['user_id'] || ! self::activeHolds()->where('user_id', $context['user_id'])->exists()) {
            return;
        }

        $this->clearFor($context['user_id'], $context['checkout_key'] ?? null, app(RentalCartService::class)->draftFingerprint($context));
    }

    /** Drops the customer's held trips under one checkout key, except one booked from `$keepFingerprint`. */
    public function clearFor(mixed $userId, ?string $checkoutKey, ?string $keepFingerprint = null): int
    {
        return (int) DB::transaction(function () use ($userId, $checkoutKey, $keepFingerprint) {
            $this->lockCustomer($userId);
            $cleared = 0;

            foreach (self::activeHolds()->where('user_id', $userId)->get(['id', 'hold']) as $trip) {
                if (self::checkoutKeyOf($trip) !== $checkoutKey) {
                    continue;
                }
                if ($keepFingerprint !== null && data_get($trip->hold, 'fingerprint') === $keepFingerprint) {
                    continue;
                }
                $cleared += (int) $this->drop($trip->id);
            }

            return $cleared;
        });
    }

    /**
     * The draft prune: holds whose customer has no draft left, and holds kept for a payment in
     * flight once that payment is clearly not coming.
     */
    public function clearOrphaned(): int
    {
        // The draft a hold hangs on is the customer's under the hold's own checkout key; the key
        // lives in the hold's json, so the pairing is checked here rather than in SQL.
        $drafts = app(RentalCartUserDataService::class);
        $orphans = self::activeHolds()->get(['id', 'user_id', 'hold'])
            ->map(fn (Trips $trip) => [$trip->user_id, self::checkoutKeyOf($trip)])
            ->unique(fn ($pair) => json_encode($pair))
            ->reject(fn ($pair) => $drafts->ownerScopedQuery($pair[0], 0, $pair[1])->exists());
        $cleared = $orphans->sum(fn ($pair) => $this->clearFor($pair[0], $pair[1]));

        $expired = Trips::held()->where('trips.trip_status', 'canceled')
            ->where('canceled', '<', now()->subHours(self::PAYMENT_IN_FLIGHT_HOURS))->pluck('id');

        return $cleared + $expired->sum(fn ($tripId) => (int) DB::transaction(fn () => $this->delete($tripId)));
    }

    /**
     * The deposit is paid. Idempotent — a second payment, or the wallet and a gateway racing,
     * places it once.
     */
    public function place(Trips $trip): bool
    {
        $outcome = DB::transaction(function () use ($trip) {
            $this->lockCustomer($trip->user_id);
            $locked = Trips::withoutGlobalScope(Trips::PLACED_SCOPE)->whereKey($trip->getKey())->lockForUpdate()->first();
            if (! $locked || ! $locked->awaiting_deposit) {
                return null;
            }

            if ($reason = $this->placementRefusal($locked)) {
                $this->cancelUnplaced($locked, $reason);
                $trip->setRawAttributes($locked->getAttributes(), true);

                return 'canceled';
            }

            $hold = (array) $locked->hold;
            $now = now();
            // An instant trip starts when it is placed: its window moves with it, so extra time
            // isn't counted from a start that passed while the customer was paying.
            if (! $locked->scheduled && $locked->schedule_at) {
                $shift = (int) Carbon::parse($locked->schedule_at)->diffInSeconds($now, false);
                if ($shift > 0) {
                    $locked->schedule_at = Carbon::parse($locked->schedule_at)->addSeconds($shift);
                    $locked->estimated_trip_end_time = $locked->estimated_trip_end_time ? Carbon::parse($locked->estimated_trip_end_time)->addSeconds($shift) : null;
                }
            }
            // Booked when placed: lists and reports date it from the payment, not the first attempt.
            $locked->forceFill(['awaiting_deposit' => 0, 'hold' => null, 'pending' => $now, 'created_at' => $now])->save();
            $locked->loadMissing('trip_details.vehicle');

            if ($locked->coupon_code) {
                Coupon::where('code', $locked->coupon_code)->increment('total_uses');
            }
            foreach ($locked->trip_details as $detail) {
                $detail->vehicle?->increment('total_trip', (int) $detail->quantity);
            }
            if (! empty($hold['pro_offer']['status']) && $locked->user_id) {
                $this->recordOrderProDiscount(
                    userId: (int) $locked->user_id,
                    proOffer: $hold['pro_offer'],
                    amountSaved: (float) ($hold['pro_discount'] ?? 0),
                    tripId: (int) $locked->id,
                    moduleType: 'rental',
                );
                $this->getProCustomerOffer(userId: $locked->user_id, incrementCount: true);
            }
            app(TripService::class)->recordPlacementSales($locked, collect($hold['reels'] ?? [])->map(fn ($line) => (object) $line));
            $checkoutKey = $hold['checkout_key'] ?? null;
            app(RentalCartService::class)->deleteDraft($locked->user_id, $locked->module_id, $checkoutKey);

            // A booking made from this draft while this payment was in flight is unpaid: the paid
            // trip wins. A hold from the customer's other device is another checkout and stays.
            foreach (self::activeHolds()->where('user_id', $locked->user_id)->whereKeyNot($locked->id)->get(['id', 'hold']) as $other) {
                if (self::checkoutKeyOf($other) === $checkoutKey) {
                    $this->drop($other->id);
                }
            }

            $trip->setRawAttributes($locked->getAttributes(), true);

            return 'placed';
        });

        try {
            match ($outcome) {
                'placed' => app(TripService::class)->notifyTripPlaced($trip),
                // The customer hears it was cancelled and is reminded to claim the deposit; the
                // provider never had the trip, so it hears nothing.
                'canceled' => TripStatusChanged::dispatch($trip),
                default => null,
            };
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $outcome === 'placed';
    }

    /**
     * Why a held trip can't be placed now that its deposit is paid: the checks booking made, run
     * again (H-D8). Null when it can be placed.
     */
    public function placementRefusal(Trips $trip): ?string
    {
        if ($trip->trip_status === 'canceled') {
            return $trip->cancellation_reason ?: self::REPLACED_REASON;
        }

        if (now()->gt(self::payableUntil($trip))) {
            return translate('messages.The pickup time passed before the deposit was paid');
        }

        $trip->loadMissing(['trip_details.vehicle.prices', 'trip_details.vehicle.provider.storeConfig', 'provider']);

        if (! $trip->provider || (int) $trip->provider->status !== 1) {
            return translate('messages.The provider is no longer available');
        }

        $start = Carbon::parse($trip->schedule_at);
        $end = $trip->estimated_trip_end_time ? Carbon::parse($trip->estimated_trip_end_time) : $start->copy();
        $end = $end->gt($start) ? $end : $start->copy()->addMinute();

        // Platform, provider and vehicle all still offer this rent type and trip type, and the
        // unit this trip counted on while awaiting its deposit hasn't since gone to someone else
        // (the hold itself was never counted as held -- see `Vehicle::scopeWithAvailableCount`).
        foreach ($trip->trip_details as $detail) {
            if (! $detail->vehicle || ! RentalTripTypes::bookable($detail->vehicle, $trip->driven_by ?? RentalTripTypes::DRIVER, $trip->trip_type)) {
                return translate('messages.A vehicle in this booking is no longer available');
            }

            $available = Vehicle::where('id', $detail->vehicle_id)->active()->withAvailableCount($start, $end)->first();
            if (! $available || (int) $available->total_vehicle_count < (int) $detail->quantity) {
                return translate('messages.A vehicle in this booking is no longer available');
            }
        }

        if ($trip->driven_by === RentalTripTypes::SELF
            && ($refusal = app(TripService::class)->selfDrivenDocumentsRefusal(['is_guest' => $trip->is_guest, 'user_id' => $trip->user_id], Carbon::parse($trip->estimated_trip_end_time ?? $trip->schedule_at)))) {
            return $refusal['message'];
        }

        if ($trip->coupon_code) {
            $coupon = Coupon::active()->where('code', $trip->coupon_code)->first();
            if (! $coupon || (int) app(CouponService::class)->validateForCustomer($coupon, $trip->user_id, $trip->provider_id, $trip->module_id, $trip->trip_amount) !== 200) {
                return translate('messages.The coupon on this booking is no longer valid');
            }
        }

        return null;
    }

    /**
     * A gateway payment whose trip is gone altogether (deleted with no payment in flight, or an
     * in-flight hold the prune removed). Credited to the wallet once per payment request, else
     * reported for a refund by hand.
     */
    public function creditOrphanPayment(object $payment): void
    {
        $amount = round((float) ($payment->payment_amount ?? 0), 2);
        $userId = $payment->payer_id ?? null;
        $reference = 'trip_deposit_payment:'.($payment->id ?? $payment->transaction_ref ?? 'unknown');

        if ($amount <= 0 || WalletTransaction::where('reference', $reference)->exists()) {
            return;
        }

        if ($userId && $this->recordWalletTransaction($userId, $amount, 'rental_deposit_refund', $reference)) {
            Log::info('rental.deposit_hold.orphan_payment_credited', ['payment_request' => $payment->id ?? null, 'trip_id' => $payment->attribute_id ?? null, 'amount' => $amount]);

            return;
        }

        report(new \RuntimeException("Rental deposit payment of {$amount} (payment request ".($payment->id ?? '?').") arrived for trip {$payment->attribute_id}, which no longer exists; refund it by hand."));
    }

    /** A paid hold that can't be placed: a visible cancelled trip whose paid deposit the customer claims back. */
    private function cancelUnplaced(Trips $trip, string $reason): void
    {
        $trip->forceFill([
            'awaiting_deposit' => 0,
            'hold' => null,
            'trip_status' => 'canceled',
            'canceled_by' => $trip->canceled_by && $trip->canceled_by !== 'none' ? $trip->canceled_by : 'none',
            'cancellation_reason' => $trip->cancellation_reason ?: mb_substr($reason, 0, 255),
            'canceled' => $trip->canceled ?? now(),
        ])->save();
    }

    /**
     * One held trip, unless its deposit got paid meanwhile. With a gateway payment in flight it is
     * cancelled and kept (still hidden), so that payment finds it and becomes a claimable deposit;
     * otherwise it is deleted with everything booking wrote for it.
     */
    private function drop(int $tripId): bool
    {
        return (bool) DB::transaction(function () use ($tripId) {
            $deposit = TripDeposit::query()->where('trip_id', $tripId)->lockForUpdate()->first();
            if ($deposit && $deposit->status !== TripDeposit::UNPAID) {
                return false;
            }

            $inFlight = PaymentRequest::query()
                ->where('attribute', 'trip_deposit')->where('attribute_id', $tripId)->where('is_paid', 0)
                ->where('created_at', '>=', now()->subHours(self::PAYMENT_IN_FLIGHT_HOURS))
                ->exists();

            if ($inFlight) {
                return (bool) Trips::held()->whereKey($tripId)->update([
                    'trip_status' => 'canceled',
                    'canceled_by' => 'user',
                    'cancellation_reason' => self::REPLACED_REASON,
                    'canceled' => now(),
                ]);
            }

            return $this->delete($tripId);
        });
    }

    private function delete(int $tripId): bool
    {
        if (! Trips::held()->whereKey($tripId)->delete()) {
            return false;
        }

        DB::table('trip_details')->where('trip_id', $tripId)->delete();
        DB::table('trip_deposits')->where('trip_id', $tripId)->delete();
        DB::table('trip_deposit_ledger')->where('trip_id', $tripId)->delete();
        DB::table('order_taxes')->where('order_type', Trips::class)->where('order_id', $tripId)->delete();

        return true;
    }

    private function lockCustomer(mixed $userId): void
    {
        if ($userId) {
            User::query()->whereKey($userId)->lockForUpdate()->value('id');
        }
    }
}
