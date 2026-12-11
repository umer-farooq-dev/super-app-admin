<?php

namespace Modules\Rental\Services\Trip;

use App\Models\OfflinePaymentMethod;
use App\Models\StoreWallet;
use App\Models\User;
use App\Models\Zone;
use App\Scopes\ZoneScope;
use App\Services\BaseService;
use App\Services\Payment\OfflinePaymentMethodService;
use App\Services\System\BusinessSettingService;
use App\Services\Zone\ZoneService;
use App\Traits\Payment\CustomerTransactionsTrait;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\TripDeposit;
use Modules\Rental\Entities\TripDepositLedger;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Events\TripDepositClaimApproved;
use Modules\Rental\Events\TripDepositPaid;

/**
 * The security deposit of a self-driven trip (charges plan, step 3; claim flow and own table,
 * 14 Oct). One `trip_deposits` row per trip that asks for one.
 *
 *  - Booked `unpaid` when the vehicle asks for a deposit (per vehicle × quantity); paid online or
 *    from the wallet before the provider may confirm the trip.
 *  - Never part of `trip_amount`: no commission, no tax, and never used to pay the bill (C-D12).
 *  - Nothing is refunded automatically. Once the trip is completed with its fare paid, or
 *    cancelled, the customer claims the deposit to the wallet or offline (an existing offline
 *    payment method and that method's customer fields): `claimed`, under review.
 *  - The admin approves, optionally deducting an amount with a reason: `settled`. A wallet claim is
 *    credited at once; an offline one is paid by hand. A deduction goes to the provider.
 *
 * Every movement writes a `trip_deposit_ledger` row (paid, claimed, refunded, deducted).
 */
class TripDepositService extends BaseService
{
    use CustomerTransactionsTrait;

    public const UNPAID = TripDeposit::UNPAID;
    public const PAID = TripDeposit::PAID;
    public const CLAIMED = TripDeposit::CLAIMED;
    public const SETTLED = TripDeposit::SETTLED;

    public const CLAIM_WALLET = 'wallet';
    public const CLAIM_OFFLINE = 'offline';

    public const PROCESSING_DAYS_KEY = 'rental_deposit_processing_days';
    /** The unit the number above was entered in: `day` (also when nothing is stored) or `hour`. */
    public const PROCESSING_UNIT_KEY = 'rental_deposit_processing_unit';
    public const PROCESSING_UNITS = ['day', 'hour'];

    /** Statuses a provider may not move a trip to while its deposit is unpaid. */
    private const NEEDS_DEPOSIT = ['confirmed', 'ongoing', 'completed'];

    /** Deposit owed at booking: each line's deposit × its quantity (C-D14). */
    public function amountFor(array $chargesSnapshot): float
    {
        return round((float) collect($chargesSnapshot['lines'] ?? [])
            ->sum(fn ($line) => (float) ($line['security_deposit'] ?? 0) * max(1, (int) ($line['quantity'] ?? 1))), 2);
    }

    /** At booking: the trip's deposit row, when its vehicles ask for one. */
    public function createFor(Trips $trip, float $amount): ?TripDeposit
    {
        if ($amount <= 0) {
            return null;
        }

        $deposit = TripDeposit::create([
            'trip_id' => $trip->id,
            'user_id' => $trip->is_guest ? null : $trip->user_id,
            'provider_id' => $trip->provider_id,
            'amount' => $amount,
            'status' => self::UNPAID,
        ]);
        $trip->setRelation('deposit', $deposit);

        return $deposit;
    }

    /** The trip's deposit, loaded once (null when it has none). */
    public function of(Trips $trip): ?TripDeposit
    {
        return $trip->loadMissing('deposit')->deposit;
    }

    public function isDue(Trips $trip): bool
    {
        $deposit = $this->of($trip);

        return $deposit && $deposit->status === self::UNPAID && $deposit->amount > 0;
    }

    /** The money was taken (paid, claimed or settled). */
    public function isPaid(Trips $trip): bool
    {
        return (bool) $this->of($trip)?->isPaid();
    }

    /** What the deposit holds right now (0 when none or unpaid). */
    public function heldAmount(Trips $trip): float
    {
        $deposit = $this->of($trip);

        return $deposit && $deposit->status === self::PAID ? $deposit->amount : 0.0;
    }

    /** True when moving the trip to `$status` must wait for the deposit. */
    public function blocks(Trips $trip, ?string $status): bool
    {
        return in_array($status, self::NEEDS_DEPOSIT, true) && $this->isDue($trip);
    }

    /**
     * After a trip edit: an unpaid deposit follows the new quantities. The status condition sits in
     * the UPDATE itself, so a payment landing between the edit's checks and this write is never
     * repriced.
     */
    public function syncAmount(Trips $trip, array $chargesSnapshot): void
    {
        TripDeposit::query()
            ->where('trip_id', $trip->getKey())
            ->where('status', self::UNPAID)
            ->update(['amount' => $this->amountFor($chargesSnapshot)]);

        $trip->unsetRelation('deposit');
    }

    /**
     * A gateway payment for the deposit. `$received` is what the gateway took; the deposit records
     * that, not the amount it was booked at, because a trip edit can change an unpaid deposit after
     * the payment link went out. A payment that arrives for a deposit already paid (by wallet, or a
     * second link) never adds to it (decision 5, 15 Oct): it is recorded for a refund by hand, and
     * a repeated callback for the same transaction records nothing.
     *
     * @param string $by customer | admin | system
     */
    public function markPaid(Trips $trip, string $method, ?string $reference, string $by = 'customer', ?float $received = null): bool
    {
        $received = $received === null ? null : round($received, 2);

        $paid = (bool) DB::transaction(function () use ($trip, $method, $reference, $by, $received) {
            $locked = $this->lock($trip);
            if (! $locked) {
                return false;
            }

            if ($locked->status === self::UNPAID) {
                $note = null;
                if ($received !== null && $received > 0 && abs($received - (float) $locked->amount) >= 0.01) {
                    $note = 'Deposit was '.round((float) $locked->amount, 2).' when paid';
                    $locked->amount = $received;
                }
                $this->applyPaid($trip, $locked, $method, $reference, $by, $note);

                return true;
            }

            if ($received !== null && $received > 0) {
                $this->recordExtraPayment($locked, $received, $method, $reference, $by);
            }

            return false;
        });

        if ($paid) {
            $this->afterPaid($trip);
        }

        return $paid;
    }

    /**
     * The deposit row is locked before the wallet is touched, and the balance read under a lock of
     * the customer's row: a double tap, or a gateway success landing at the same moment, finds the
     * deposit paid and debits nothing.
     */
    public function payWithWallet(Trips $trip): bool
    {
        $paid = (bool) DB::transaction(function () use ($trip) {
            // The customer's row first, then the deposit — the order every hold path takes
            // (TripHoldService), so a payment and a rebooking can't deadlock.
            $balance = $trip->user_id && ! $trip->is_guest
                ? (float) User::query()->whereKey($trip->user_id)->lockForUpdate()->value('wallet_balance')
                : 0.0;
            $locked = $this->lock($trip);
            if (! $locked || $locked->status !== self::UNPAID || $locked->amount <= 0 || ! $locked->user_id) {
                return false;
            }

            if ($balance < (float) $locked->amount
                || ! $this->recordWalletTransaction($locked->user_id, (float) $locked->amount, 'rental_deposit_payment', $trip->id)) {
                return false;
            }

            $this->applyPaid($trip, $locked, 'wallet', null, 'customer');

            return true;
        });

        if ($paid) {
            $this->afterPaid($trip);
        }

        return $paid;
    }

    /** The deposit is held and the trip is over: completed with its fare paid, or cancelled. */
    public function isClaimable(Trips $trip): bool
    {
        $deposit = $this->of($trip);

        return $deposit && $deposit->status === self::PAID && $deposit->amount > 0
            && ! $trip->is_guest && $trip->user_id
            && ($trip->trip_status === 'canceled'
                || ($trip->trip_status === 'completed' && $trip->payment_status === 'paid'));
    }

    /**
     * Where the customer may receive the deposit: wallet when the customer wallet is on and usable
     * by this customer (not a Builder storefront user with wallet features off); offline when
     * offline payment is on for the platform and the trip's zone, and an offline method is active.
     */
    public function claimOptions(Trips $trip): array
    {
        $zone = $trip->relationLoaded('zone')
            ? $trip->zone
            : Zone::withoutGlobalScope(ZoneScope::class)->withoutTranslation()
                ->select('id', 'cash_on_delivery', 'digital_payment', 'offline_payment')
                ->find($trip->zone_id);

        return [
            self::CLAIM_WALLET => (int) app(BusinessSettingService::class)->value('wallet_status', false) === 1
                && ! storefront_wallet_disabled_for_user($trip->user_id),
            self::CLAIM_OFFLINE => app(ZoneService::class)->allowedPaymentMethods($zone)['offline_payment']
                && OfflinePaymentMethod::query()->where('status', 1)->exists(),
        ];
    }

    /** The time the admin takes to process a claim, as entered: ['value' => int, 'unit' => 'day'|'hour']. Shown to the customer only. */
    public function processingTime(): ?array
    {
        $settings = app(BusinessSettingService::class);
        $value = $settings->value(self::PROCESSING_DAYS_KEY, false);
        if (! is_numeric($value) || (int) $value <= 0) {
            return null;
        }

        return ['value' => (int) $value, 'unit' => $settings->value(self::PROCESSING_UNIT_KEY) === 'hour' ? 'hour' : 'day'];
    }

    /** The same time in whole days for the apps that read days: hours round up, minimum 1. */
    public function processingDays(): ?int
    {
        $time = $this->processingTime();

        return $time && $time['unit'] === 'hour' ? max(1, (int) ceil($time['value'] / 24)) : ($time['value'] ?? null);
    }

    /**
     * The customer claims the deposit. Returns null on success, or why it was refused.
     *
     * @param array $inputs offline: the method's customer fields (method_informations[].customer_input)
     */
    public function claim(Trips $trip, string $method, ?int $offlineMethodId, array $inputs, int $userId): ?string
    {
        if (! in_array($method, [self::CLAIM_WALLET, self::CLAIM_OFFLINE], true) || ! ($this->claimOptions($trip)[$method] ?? false)) {
            return translate('messages.This way of receiving the deposit is not available');
        }

        $info = null;
        if ($method === self::CLAIM_OFFLINE) {
            $offline = $offlineMethodId ? app(OfflinePaymentMethodService::class)->findActive($offlineMethodId) : null;
            if (! $offline) {
                return translate('messages.Select a valid offline payment method');
            }
            $info = ['method_id' => $offline->id, 'method_name' => $offline->method_name];
            foreach ((array) $offline->method_informations as $field) {
                $key = $field['customer_input'] ?? null;
                if (! $key) {
                    continue;
                }
                $value = isset($inputs[$key]) && is_scalar($inputs[$key]) ? trim((string) $inputs[$key]) : '';
                if ($value === '' && ! empty($field['is_required'])) {
                    return translate('messages.Fill in every required field');
                }
                $info[$key] = mb_substr($value, 0, 191);
            }
        }

        if (! $this->isClaimable($trip)) {
            return translate('messages.This deposit can not be claimed');
        }

        return DB::transaction(function () use ($trip, $method, $info, $userId) {
            $locked = $this->lock($trip);
            if (! $locked || $locked->status !== self::PAID) {
                return translate('messages.This deposit can not be claimed');
            }

            $locked->update([
                'status' => self::CLAIMED,
                'claim_method' => $method,
                'claim_info' => $info,
                'claimed_at' => now(),
            ]);
            $this->log($locked, TripDepositLedger::CLAIMED, $locked->amount, $method, $info['method_name'] ?? null, 'customer', $userId);
            $trip->setRelation('deposit', $locked);

            return null;
        });
    }

    /**
     * The admin approves a claim, deducting `$deduction` (0…deposit) with a reason. A wallet claim
     * is credited now; an offline one is paid by hand. The deduction goes to the provider.
     * Returns null on success, or why it was refused.
     */
    public function approveClaim(Trips $trip, float $deduction, ?string $reason, ?int $adminId): ?string
    {
        $deduction = round(max(0, $deduction), 2);
        $reason = $reason !== null ? trim($reason) : null;

        if ($deduction > 0 && ! $reason) {
            return translate('messages.Enter the deduction reason');
        }

        $refusal = DB::transaction(function () use ($trip, $deduction, $reason, $adminId) {
            $locked = $this->lock($trip);
            if (! $locked || $locked->status !== self::CLAIMED) {
                return translate('messages.This deposit request is not under review');
            }

            $amount = round($locked->amount, 2);
            if ($deduction > $amount) {
                return translate('messages.The deduction can not exceed the deposit');
            }
            $payout = round($amount - $deduction, 2);

            // Checked before any money moves: a refusal returned from here still commits.
            $vendorId = $deduction > 0 ? $this->vendorIdOf($locked) : null;
            if ($deduction > 0 && ! $vendorId) {
                return translate('messages.The store of this trip has no vendor to receive the deduction');
            }

            if ($payout > 0 && $locked->claim_method === self::CLAIM_WALLET
                && ! $this->recordWalletTransaction($locked->user_id, $payout, 'rental_deposit_refund', $locked->trip_id)) {
                return translate('messages.The wallet could not be credited');
            }

            // One UPDATE adds to the balance, so a trip completion crediting the same vendor at the
            // same moment can't overwrite it.
            if ($vendorId) {
                $walletId = StoreWallet::query()->firstOrCreate(['vendor_id' => $vendorId])->getKey();
                StoreWallet::query()->whereKey($walletId)->increment('total_earning', $deduction);
            }

            $locked->update([
                'status' => self::SETTLED,
                'refunded_amount' => $payout,
                'deduction_amount' => $deduction,
                'deduction_reason' => $deduction > 0 ? mb_substr($reason, 0, 1000) : null,
                'approved_by' => 'admin',
                'approved_by_id' => $adminId,
                'settled_at' => now(),
            ]);

            if ($payout > 0) {
                $this->log($locked, TripDepositLedger::REFUNDED, $payout, $locked->claim_method, null, 'admin', $adminId);
            }
            if ($deduction > 0) {
                $this->log($locked, TripDepositLedger::DEDUCTED, $deduction, null, $reason, 'admin', $adminId);
            }
            $trip->setRelation('deposit', $locked);

            return null;
        });

        if ($refusal === null) {
            $this->announce(fn () => TripDepositClaimApproved::dispatch($trip));
        }

        return $refusal;
    }

    /**
     * Deposit requests for the admin list: claimed deposits only, newest claim first.
     *
     * @param array{tab?: string, search?: ?string, method?: ?string, status?: ?string, provider_ids?: array, from_date?: ?string, to_date?: ?string} $filters
     *   tab: all | approved (no deduction) | deducted (approved with a deduction)
     */
    public function requestQuery(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return TripDeposit::query()
            ->whereNotNull('claimed_at')
            ->when(($filters['tab'] ?? 'all') === 'approved', fn ($q) => $q->where('status', self::SETTLED)->where('deduction_amount', 0))
            ->when(($filters['tab'] ?? 'all') === 'deducted', fn ($q) => $q->where('status', self::SETTLED)->where('deduction_amount', '>', 0))
            ->when(in_array($filters['status'] ?? null, [self::CLAIMED, self::SETTLED], true), fn ($q) => $q->where('status', $filters['status']))
            ->when(in_array($filters['method'] ?? null, [self::CLAIM_WALLET, self::CLAIM_OFFLINE], true), fn ($q) => $q->where('claim_method', $filters['method']))
            ->when(! empty($filters['provider_ids']), fn ($q) => $q->whereIn('provider_id', (array) $filters['provider_ids']))
            ->when(! empty($filters['from_date']) && ! empty($filters['to_date']),
                fn ($q) => $q->whereBetween('claimed_at', [$filters['from_date'].' 00:00:00', $filters['to_date'].' 23:59:59']))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    if (ctype_digit($search)) {
                        $q->orWhere('trip_id', (int) $search);
                    }
                    // Customer or store name: matched in their own tables, then by id (indexed).
                    $q->orWhereIn('user_id', \App\Models\User::query()->select('id')
                        ->where(fn ($u) => $u->where('f_name', 'like', "%{$search}%")->orWhere('l_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
                        ->orWhereIn('provider_id', \App\Models\Store::query()->select('id')->where('name', 'like', "%{$search}%"));
                });
            })
            ->with([
                'trip:id,created_at,quantity,trip_type,scheduled,user_id,is_guest,user_info,provider_id',
                'trip.customer:id,f_name,l_name,email',
                'trip.provider:id,name',
            ])
            ->orderByDesc('claimed_at')
            ->orderByDesc('id');
    }

    /** Counts for the list tabs and the sidebar badge: under review, approved, deducted. */
    public function requestCounts(): array
    {
        $row = TripDeposit::query()->whereNotNull('claimed_at')->toBase()->selectRaw(
            'COUNT(*) AS total,
             SUM(status = ?) AS under_review,
             SUM(status = ? AND deduction_amount = 0) AS approved,
             SUM(status = ? AND deduction_amount > 0) AS deducted',
            [self::CLAIMED, self::SETTLED, self::SETTLED]
        )->first();

        return [
            'all' => (int) ($row->total ?? 0),
            'under_review' => (int) ($row->under_review ?? 0),
            'approved' => (int) ($row->approved ?? 0),
            'deducted' => (int) ($row->deducted ?? 0),
        ];
    }

    private function lock(Trips $trip): ?TripDeposit
    {
        return TripDeposit::query()->where('trip_id', $trip->getKey())->lockForUpdate()->first();
    }

    /**
     * After the deposit is paid. A held trip is placed by it (TripHoldService::place), and the
     * provider's "new trip booking" already says the deposit is in, so it gets no separate
     * "deposit received"; a trip that was never held keeps that message.
     */
    private function afterPaid(Trips $trip): void
    {
        if (app(TripHoldService::class)->place($trip)) {
            return;
        }

        $this->announce(fn () => TripDepositPaid::dispatch($trip));
    }

    /** Marks a locked, unpaid deposit paid. Callers hold the lock and announce after commit. */
    private function applyPaid(Trips $trip, TripDeposit $locked, string $method, ?string $reference, string $by, ?string $note = null): void
    {
        $locked->fill([
            'status' => self::PAID,
            'payment_method' => $method,
            'transaction_reference' => $reference,
            'paid_at' => now(),
        ])->save();
        $this->log($locked, TripDepositLedger::PAID, (float) $locked->amount, $method, $note, $by, $by === 'customer' ? $locked->user_id : null);
        $trip->setRelation('deposit', $locked);
    }

    /**
     * A payment for a deposit that was already paid: the deposit keeps its amount. The money is
     * written on the ledger and reported so it is refunded by hand; the same gateway callback
     * arriving again (same transaction reference) is ignored.
     */
    private function recordExtraPayment(TripDeposit $locked, float $received, string $method, ?string $reference, string $by): void
    {
        if ($reference !== null && $reference !== '' && $reference === $locked->transaction_reference) {
            return;
        }

        $byId = $by === 'customer' ? $locked->user_id : null;
        $this->log($locked, TripDepositLedger::PAID, $received, $method, 'Paid after the deposit was already paid: refund by hand', $by, $byId);
        report(new \RuntimeException("Rental deposit payment of {$received} for trip {$locked->trip_id} arrived after the deposit was paid; refund it by hand."));
    }

    /** Id + name of the given providers, for the Deposit Request filter's selected options. */
    public function providerOptions(array $providerIds): \Illuminate\Support\Collection
    {
        return \App\Models\Store::query()->whereIn('id', $providerIds)->get(['id', 'name']);
    }

    /** A failed notification never undoes a saved deposit change (the gateway callback included). */
    private function announce(callable $dispatch): void
    {
        try {
            $dispatch();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function vendorIdOf(TripDeposit $deposit): ?int
    {
        $vendorId = DB::table('stores')->where('id', $deposit->provider_id)->value('vendor_id');

        return $vendorId ? (int) $vendorId : null;
    }

    private function log(TripDeposit $deposit, string $type, float $amount, ?string $method, ?string $note, string $by, ?int $byId): void
    {
        TripDepositLedger::create([
            'trip_id' => $deposit->trip_id,
            'type' => $type,
            'amount' => $amount,
            'method' => $method,
            'note' => $note,
            'created_by' => $by,
            'created_by_id' => $byId,
        ]);
    }
}
