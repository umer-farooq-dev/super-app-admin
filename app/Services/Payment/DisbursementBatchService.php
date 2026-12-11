<?php

namespace App\Services\Payment;

use App\Models\Disbursement;
use App\Models\DisbursementDetails;
use App\Models\StoreWallet;
use App\Models\Vendor;
use App\Models\WithdrawRequest;
use App\Models\ProvideDMEarning;
use App\Services\BaseService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use App\Models\DeliveryMan;

/**
 * Disbursement batches, for whichever kind of payee a screen is about.
 *
 * `Admin/StoreDisbursementController` and `Admin/DeliveryManDisbursementController` held these
 * queries twice over, byte-identical apart from `created_for` being `'store'` or `'delivery_man'`
 * and the view they render (doc section 110). Everything here takes that value as `$createdFor`
 * rather than hardcoding one.
 *
 * `Modules\RideShare\Services\Rider\RiderDisbursementService` is a **third** copy, with `'rider'`
 * hardcoded. It is deliberately left alone: it is module code with its own documented service
 * (section 105), and it could delegate here, but that crosses a module boundary and is a separate
 * decision. Noted so the duplication is on the record rather than invisible.
 */
class DisbursementBatchService extends BaseService
{
    /** Active vendors with an active store and a default payout method: the ones a store batch can pay. */
    public function payableStoreVendors()
    {
        return Vendor::where('status', 1)
            ->whereHas('stores', fn ($query) => $query->where('status', 1))
            ->has('disbursement_method')
            ->with('disbursement_method')
            ->select(['id'])
            ->get();
    }

    public function batchQuery(string $createdFor, mixed $status, ?array $key)
    {
        return Disbursement::where('created_for', $createdFor)
            ->when($status != 'all', function ($q) use ($status) {
                return $q->where('status', $status);
            })
            ->when($key, function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('title', 'like', "%{$value}%");
                    }
                });
            })
            ->withCount([
                'details',
                // "Settled" on the card is everything no longer pending -- a canceled payout is
                // resolved too, it just was not paid.
                'details as pending_details_count' => function ($q) {
                    $q->where('status', 'pending');
                },
            ])
            ->latest();
    }

    public function batchList(string $createdFor, mixed $status, ?array $key): LengthAwarePaginator
    {
        return $this->batchQuery($createdFor, $status, $key)->paginate(config('default_pagination'));
    }

    /** Batch counts per status, for the tab counters. One grouped query rather than a count() per tab. */
    public function batchSummary(string $createdFor)
    {
        return Disbursement::where('created_for', $createdFor)
            ->selectRaw('status, COUNT(*) as batches')
            ->groupBy('status')
            ->pluck('batches', 'status');
    }

    /**
     * Money is summed per payout, not per batch: a partially completed batch has part of its
     * `total_amount` already paid, so that column cannot answer "how much is still owed".
     *
     * Pass a batch id for one run's breakdown, or nothing for the whole ledger.
     */
    public function payoutSummary(string $createdFor, $disbursementId = null)
    {
        return DisbursementDetails::query()
            ->when($disbursementId, function ($q) use ($disbursementId) {
                $q->where('disbursement_id', $disbursementId);
            }, function ($q) use ($createdFor) {
                $q->join('disbursements', 'disbursements.id', '=', 'disbursement_details.disbursement_id')
                    ->where('disbursements.created_for', $createdFor);
            })
            ->selectRaw('disbursement_details.status as status, COUNT(*) as payouts, SUM(disbursement_details.disbursement_amount) as amount')
            ->groupBy('disbursement_details.status')
            ->get()
            ->keyBy('status');
    }

    /**
     * One batch of this kind, or a 404.
     *
     * `created_for` is part of the lookup, not a detail: it is what stops a store batch id opening
     * on the delivery-man screen.
     */
    public function findBatchOrFail(string $createdFor, mixed $id): Disbursement
    {
        return Disbursement::where('created_for', $createdFor)->findOrFail($id);
    }

    /**
     * The payouts a bulk status change is about to write, locked for the transaction.
     *
     * `$with` is the caller's: the store side needs only the withdraw method, while the courier
     * side also reads the rider's wallet to move the balance. Loading the union would give the
     * store path a query it never had.
     */
    public function lockPayoutsOf(array $with, mixed $batchId, string $payeeColumn, mixed $payeeIds)
    {
        return DisbursementDetails::with($with)
            ->where(['disbursement_id' => $batchId])
            ->whereIn($payeeColumn, $payeeIds)
            ->lockForUpdate()
            ->get();
    }

    /** One payout a row action is about to write, locked. A missing id is a 404, as it was. */
    public function lockPayout(array $with, mixed $id): DisbursementDetails
    {
        return DisbursementDetails::with($with)
            ->lockForUpdate()
            ->findOrFail($id);
    }

    /**
     * Roll the batch's own status up from its payouts.
     *
     * All pending is pending, all canceled is canceled, all completed is completed, and any mix is
     * partially completed. This was written out identically in both controllers as `check_status()`.
     */
    public function syncBatchStatus(mixed $id): bool
    {
        $disbursements = DisbursementDetails::where(['disbursement_id' => $id])->get();
        $statusCounts = $disbursements->countBy('status');

        $disbursement = Disbursement::find($id);

        if (isset($statusCounts['pending']) && ($statusCounts['pending'] == count($disbursements))) {
            $disbursement->status = 'pending';
        } elseif (isset($statusCounts['canceled']) && ($statusCounts['canceled'] == count($disbursements))) {
            $disbursement->status = 'canceled';
        } elseif (isset($statusCounts['completed']) && ($statusCounts['completed'] == count($disbursements))) {
            $disbursement->status = 'completed';
        } else {
            $disbursement->status = 'partially_completed';
        }

        return $disbursement->save();
    }
    /**
     * Apply a status to one store payout, moving the vendor's wallet with it.
     *
     * Moved verbatim from `Admin/StoreDisbursementController` (doc section 112). It is a state
     * machine over `pending`, `completed` and `canceled` with a guard on every edge, and it writes
     * three tables: the payout's own status, `store_wallets`, and a `withdraw_requests` row that is
     * created on completion and deleted when a completed payout goes back to pending.
     *
     * The caller holds the transaction and the row lock; this throws on a refused transition and
     * lets that rollback happen.
     */
    public function applyStoreStatus(DisbursementDetails $disbursement, string $status): void
    {
        $vendorId = $disbursement->vendor_id;
        $wallet = StoreWallet::where('vendor_id', $vendorId)->lockForUpdate()->first();

        if (!$wallet) {
            throw new \RuntimeException(translate('messages.wallet_not_found'));
        }

        $amount = (float) $disbursement->disbursement_amount;
        $currentStatus = $disbursement->status;
        $totalEarning = (float) $wallet->total_earning;
        $totalWithdrawn = (float) $wallet->total_withdrawn;
        $pendingWithdraw = (float) $wallet->pending_withdraw;
        $cashInHand = (float) ($wallet->collected_cash ?? 0);

        if (round($totalEarning - ($totalWithdrawn + $pendingWithdraw + $cashInHand), config('round_up_to_digit') ?? 2) < 0) {
            throw new \RuntimeException(translate('messages.Balance mismatched total earning is too low'));
        }

        if ($currentStatus === $status) {
            return;
        }

        if ($status === 'completed') {
            if ($currentStatus === 'pending') {
                if ($pendingWithdraw < $amount) {
                    throw new \RuntimeException(translate('messages.Pending withdraw is lower than disbursement amount'));
                }

                $wallet->pending_withdraw = $pendingWithdraw - $amount;
                $wallet->total_withdrawn = $totalWithdrawn + $amount;
            } elseif ($currentStatus === 'canceled') {
                $wallet->total_withdrawn = $totalWithdrawn + $amount;
            }

            $withdraw = WithdrawRequest::firstOrNew([
                'transaction_note' => $disbursement->id,
                'vendor_id' => $vendorId,
            ]);

            $withdraw->amount = $amount;
            $withdraw->withdrawal_method_id = $disbursement->payment_method;
            $withdraw->withdrawal_method_fields = $disbursement->withdraw_method?->method_fields;
            $withdraw->approved = 1;
            $withdraw->type = 'disbursement';
            $withdraw->save();
        } elseif ($status === 'canceled') {
            if ($currentStatus === 'completed') {
                throw new \RuntimeException(translate('Cannot cancel completed disbursement, uncheck completed disbursements'));
            }

            if ($currentStatus === 'pending') {
                if ($pendingWithdraw < $amount) {
                    throw new \RuntimeException(translate('messages.Pending withdraw is lower than disbursement amount'));
                }

                $wallet->pending_withdraw = $pendingWithdraw - $amount;
            }
        } elseif ($status === 'pending') {
            if ($currentStatus === 'completed') {
                if ($totalWithdrawn < $amount) {
                    throw new \RuntimeException(translate('messages.Total withdrawn is lower than disbursement amount'));
                }

                WithdrawRequest::where('transaction_note', $disbursement->id)
                    ->where('vendor_id', $vendorId)
                    ->delete();

                $wallet->total_withdrawn = $totalWithdrawn - $amount;
                $wallet->pending_withdraw = $pendingWithdraw + $amount;
            } elseif ($currentStatus === 'canceled') {
                $wallet->pending_withdraw = $pendingWithdraw + $amount;
            }
        }

        $newBalance = (float) $wallet->total_earning
            - (
                (float) $wallet->total_withdrawn
                + (float) $wallet->pending_withdraw
                + (float) ($wallet->collected_cash ?? 0)
            );

        if (round($newBalance, config('round_up_to_digit') ?? 2) < 0) {
            throw new \RuntimeException(translate('messages.Balance would become negative after this status change'));
        }

        $wallet->save();
        $disbursement->status = $status;
        $disbursement->save();
    }
    /**
     * Apply a status to one courier payout, moving the rider's wallet with it.
     *
     * The same state machine as `applyStoreStatus()` and deliberately **not** merged with it: the
     * balance columns live on a different table reached through a different relation, completion
     * writes a `provide_d_m_earnings` row rather than a `withdraw_requests` one, and that row keys
     * on `ref` where the store side keys on `transaction_note`. Four differences through an
     * eight-branch machine that moves money is the wrong place to parameterise.
     */
    public function applyDeliveryManStatus(DisbursementDetails $disbursement, string $status): void
    {
        $deliveryMan = $disbursement->delivery_man;
        $wallet = $deliveryMan?->wallet;

        if (!$deliveryMan || !$wallet) {
            throw new \RuntimeException(translate('messages.wallet_not_found'));
        }

        $amount = (float) $disbursement->disbursement_amount;
        $currentStatus = $disbursement->status;
        $totalEarning = (float) $wallet->total_earning;
        $totalWithdrawn = (float) $wallet->total_withdrawn;
        $pendingWithdraw = (float) $wallet->pending_withdraw;
        $cashInHand = (float) ($wallet->collected_cash ?? 0);

        if (round($totalEarning - ($totalWithdrawn + $pendingWithdraw + $cashInHand), config('round_up_to_digit') ?? 2) < 0) {
            throw new \RuntimeException(translate('messages.Balance mismatched total earning is too low'));
        }

        if ($currentStatus === $status) {
            return;
        }

        if ($status === 'completed') {
            if ($currentStatus === 'pending') {
                if ($pendingWithdraw < $amount) {
                    throw new \RuntimeException(translate('messages.Pending withdraw is lower than disbursement amount'));
                }

                $wallet->pending_withdraw = $pendingWithdraw - $amount;
                $wallet->total_withdrawn = $totalWithdrawn + $amount;
            } elseif ($currentStatus === 'canceled') {
                $wallet->total_withdrawn = $totalWithdrawn + $amount;
            }

            $provideDmEarning = ProvideDMEarning::firstOrNew([
                'ref' => $disbursement->id,
                'delivery_man_id' => $disbursement->delivery_man_id,
            ]);

            $provideDmEarning->method = $disbursement?->withdraw_method?->method_name;
            $provideDmEarning->amount = $amount;
            $provideDmEarning->save();
        } elseif ($status === 'canceled') {
            if ($currentStatus === 'completed') {
                throw new \RuntimeException(translate('Cannot cancel completed disbursement, uncheck completed disbursements'));
            }

            if ($currentStatus === 'pending') {
                if ($pendingWithdraw < $amount) {
                    throw new \RuntimeException(translate('messages.Pending withdraw is lower than disbursement amount'));
                }

                $wallet->pending_withdraw = $pendingWithdraw - $amount;
            }
        } elseif ($status === 'pending') {
            if ($currentStatus === 'completed') {
                if ($totalWithdrawn < $amount) {
                    throw new \RuntimeException(translate('messages.Total withdrawn is lower than disbursement amount'));
                }

                ProvideDMEarning::where('ref', $disbursement->id)
                    ->where('delivery_man_id', $disbursement->delivery_man_id)
                    ->delete();

                $wallet->total_withdrawn = $totalWithdrawn - $amount;
                $wallet->pending_withdraw = $pendingWithdraw + $amount;
            } elseif ($currentStatus === 'canceled') {
                $wallet->pending_withdraw = $pendingWithdraw + $amount;
            }
        }

        $newBalance = (float) $wallet->total_earning
            - (
                (float) $wallet->total_withdrawn
                + (float) $wallet->pending_withdraw
                + (float) ($wallet->collected_cash ?? 0)
            );

        if (round($newBalance, config('round_up_to_digit') ?? 2) < 0) {
            throw new \RuntimeException(translate('messages.Balance would become negative after this status change'));
        }

        $wallet->save();
        $disbursement->status = $status;
        $disbursement->save();
    }

    /** The admin's bulk status change for the store payouts of one batch, in one transaction. */
    public function updateStoreStatuses(Request $request): void
    {
        DB::transaction(function () use ($request) {
            $disbursements = $this
                ->lockPayoutsOf(['withdraw_method'], $request->disbursement_id, 'vendor_id', (array) $request->vendor_ids);

            foreach ($disbursements as $disbursement) {
                $this->applyStoreStatus($disbursement, $request->status);
            }

            $this->syncBatchStatus($request->disbursement_id);
        });
    }

    /** One store payout's status change from its row action, in one transaction. */
    public function updateStoreStatus($id, $status): void
    {
        DB::transaction(function () use ($id, $status) {
            $disbursement = $this->lockPayout(['withdraw_method'], $id);

            $this->applyStoreStatus($disbursement, $status);
            $this->syncBatchStatus($disbursement->disbursement_id);
        });
    }

    /** Creates the store batch for the vendors whose wallets owe more than the minimum, each wallet read under a row lock. Returns true, as the scheduler's controller call always did. */
    public function generateStoreBatch($vendors, $minimum_amount)
    {
        return DB::transaction(function () use ($vendors, $minimum_amount) {
            $disbursement_details = [];
            $total_amount = 0;

            $lastId = Disbursement::lockForUpdate()->max('id') ?? 999;
            $disbursement = new Disbursement();
            $disbursement->id = $lastId + 1;
            $disbursement->title = 'Disbursement # '.$disbursement->id;

            foreach ($vendors as $vendor) {
                $wallet = StoreWallet::where('vendor_id', $vendor->id)->lockForUpdate()->first();
                if (! $wallet) {
                    continue;
                }

                $owed = $wallet->total_withdrawn + $wallet->pending_withdraw + $wallet->collected_cash;
                $disbursement_amount = ((string) $wallet->total_earning > (string) $owed) ? ($wallet->total_earning - $owed) : 0;

                if ($disbursement_amount > $minimum_amount) {
                    $disbursement_details[] = [
                        'disbursement_id' => $disbursement->id,
                        'vendor_id' => $vendor->id,
                        'store_id' => null,
                        'disbursement_amount' => $disbursement_amount,
                        'payment_method' => $vendor->disbursement_method->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    $total_amount += $disbursement_amount;

                    $wallet->pending_withdraw = $wallet->pending_withdraw + $disbursement_amount;
                    $wallet->save();
                }
            }

            if ($total_amount > 0) {
                $disbursement->total_amount = $total_amount;
                $disbursement->created_for = 'store';
                $disbursement->save();

                DisbursementDetails::insert($disbursement_details);
            }

            return true;
        });
    }

    /** The admin's bulk status change for the deliveryman payouts of one batch, in one transaction. */
    public function updateDeliveryManStatuses(Request $request): void
    {
        DB::transaction(function () use ($request) {
            $disbursements = $this->lockPayoutsOf(['delivery_man.wallet', 'withdraw_method'], $request->disbursement_id, 'delivery_man_id', $request->delivery_man_ids);

            foreach ($disbursements as $disbursement) {
                $this->applyDeliveryManStatus($disbursement, $request->status);
            }

            $this->syncBatchStatus($request->disbursement_id);
        });
    }

    /** One deliveryman payout's status change from its row action, in one transaction. */
    public function updateDeliveryManStatus($id, $status): void
    {
        DB::transaction(function () use ($id, $status) {
            $disbursement = $this->lockPayout(['delivery_man.wallet', 'withdraw_method'], $id);

            $this->applyDeliveryManStatus($disbursement, $status);
            $this->syncBatchStatus($disbursement->disbursement_id);
        });
    }

    /** Zone-wise delivery men who earn, with a default payout method, as ids with their wallet and method. */
    public function payableDeliveryMen()
    {
        return DeliveryMan::has('disbursement_method')->with('wallet', 'disbursement_method')->where('type' ,'zone_wise')->where('earning',1)->select(['id'])->get();
    }

    /** One batch for the delivery men a payout is owed to: the same shape as generateStoreBatch(). */
    public function generateDeliveryManBatch($delivery_mans, $minimum_amount)
    {
        $disbursement_details = [];
        $total_amount = 0;

        $lastId = Disbursement::max('id') ?? 999;
        $disbursement = new Disbursement();
        $disbursement->id = $lastId + 1;
        $disbursement->title = 'Disbursement # '.$disbursement->id;
        foreach ($delivery_mans as $delivery_man){
            if(isset($delivery_man->wallet)){

                $total_earning = $delivery_man->wallet?$delivery_man->wallet->total_earning:0;
                $total_withdraw = ($delivery_man->wallet?$delivery_man->wallet->total_withdrawn:0) + ($delivery_man->wallet?$delivery_man->wallet->pending_withdraw:0);
                $total_cash_in_hand = $delivery_man->wallet?$delivery_man->wallet->collected_cash:0;
                $disbursement_amount = ( (string) $total_earning >  (string)  ($total_withdraw+$total_cash_in_hand))?  ($total_earning - ($total_withdraw+$total_cash_in_hand)):0;

                if ($disbursement_amount>$minimum_amount && $delivery_man->disbursement_method){
                    $res_d = [
                        'disbursement_id' => $disbursement->id,
                        'delivery_man_id' => $delivery_man->id,
                        'disbursement_amount' => $disbursement_amount,
                        'payment_method' => $delivery_man->disbursement_method->id,
                        'created_at' => now(),
                        'updated_at' => now()
                    ];
                    $disbursement_details[] = $res_d;
                    $total_amount += $res_d['disbursement_amount'];
                    $delivery_man->wallet->pending_withdraw = $delivery_man->wallet->pending_withdraw + $disbursement_amount;
                    $delivery_man->wallet->save();
                }
            }

        }

        if ($total_amount > 0){
            $disbursement->total_amount = $total_amount;
            $disbursement->created_for = 'delivery_man';
            $disbursement->save();

            DisbursementDetails::insert($disbursement_details);
        }

        return true;
    }
}
