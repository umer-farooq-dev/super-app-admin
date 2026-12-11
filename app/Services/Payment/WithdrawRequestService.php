<?php

namespace App\Services\Payment;

use App\Events\Store\StoreWithdrawRequested;
use App\Events\Account\DeliveryManWithdrawRequested;
use App\Models\SubscriptionTransaction;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawRequest;
use App\Services\Store\StoreWalletService;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;
use App\Traits\Payment\WithdrawalMethodFieldsTrait;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\Payment\WithdrawalMethodService;

class WithdrawRequestService extends BaseService
{
    use WithdrawalMethodFieldsTrait;
    public function getDeliveryManList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->ownerList('delivery_man_id', $filters['delivery_man_id'] ?? null, $paginate);
    }
    public function createForDeliveryMan(mixed $wallet, array $data = []): array
    {
        $method = app(WithdrawalMethodService::class)->find($data['withdrawal_method_id'] ?? null);

        if (! $method) {
            return ['status_code' => 403, 'code' => 'id', 'message' => translate('No data found')];
        }

        if (! ($wallet?->balance >= $data['amount'])) {
            return ['status_code' => 403, 'code' => 'amount', 'message' => translate('messages.Insufficient balance')];
        }

        $request = WithdrawRequest::create([
            'delivery_man_id' => $wallet?->delivery_man_id,
            'amount' => $data['amount'],
            'transaction_note' => null,
            'sender_note' => $data['sender_note'] ?? null,
            'withdrawal_method_id' => $data['withdrawal_method_id'],
            'withdrawal_method_fields' => json_encode($this->withdrawalMethodFieldValues($method, $data['fields'] ?? [])),
            'approved' => 0,
        ]);

        $wallet?->increment('pending_withdraw', $data['amount']);
        rescue(fn () => DeliveryManWithdrawRequested::dispatch($request));

        return ['status_code' => 200, 'message' => translate('messages.Withdraw request placed successfully')];
    }
    public function getVendorList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->ownerList('vendor_id', $filters['vendor_id'] ?? null, $paginate);
    }

    /**
     * Subscription payment methods that take the money from the vendor's wallet, and so add to its
     * `total_withdrawn` (StoreSubscriptionService, PackageController). Plain `wallet` is the older
     * spelling still on past rows.
     */
    private const WALLET_SUBSCRIPTION_METHODS = ['wallet', 'wallet_payment_by_vendor', 'wallet_payment_by_admin'];

    /**
     * The panel wallet's history: the vendor's withdraw requests plus every subscription package paid
     * from the wallet, newest first, so each amount in "Total withdrawn" has a row behind it.
     *
     * A subscription payment comes back as an unsaved WithdrawRequest of type `subscription`,
     * approved, with "Wallet" as its method and "package (store)" as its note, so the list
     * renders it like any other row. One whose store has since been deleted carries a `warning`.
     */
    public function getVendorWalletHistory(int $vendorId, array $paginate = []): LengthAwarePaginator
    {
        // A deleted store's payments are kept (StoreDeletionService) but the store row that named
        // the vendor is gone; the vendor's notifications still pair that store id with them.
        $deletedStores = DB::table('user_notifications')->where('vendor_id', $vendorId)->whereNotNull('store_id')
            ->whereNotIn('store_id', DB::table('stores')->select('id'))->select('store_id');

        $subscriptions = DB::table('subscription_transactions')
            ->where(fn ($query) => $query
                ->whereIn('store_id', DB::table('stores')->where('vendor_id', $vendorId)->select('id'))
                ->orWhereIn('store_id', $deletedStores))
            ->whereIn('payment_method', self::WALLET_SUBSCRIPTION_METHODS)
            ->where('payment_status', 'success')
            ->selectRaw("'subscription' as source, id, created_at");

        $page = DB::table('withdraw_requests')->where('vendor_id', $vendorId)
            ->selectRaw("'withdraw' as source, id, created_at")
            ->unionAll($subscriptions)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        $ids = collect($page->items())->groupBy('source')->map(fn ($rows) => $rows->pluck('id'));
        $withdraws = WithdrawRequest::with(['method', 'disbursementMethod'])->whereIn('id', $ids['withdraw'] ?? [])->get()->keyBy('id');
        $payments = SubscriptionTransaction::with(['package:id,package_name', 'store:id,name'])
            ->whereIn('id', $ids['subscription'] ?? [])->get()->keyBy('id');

        return $page->setCollection(collect($page->items())->map(fn ($row) => $row->source === 'withdraw'
            ? $withdraws[$row->id]
            : $this->walletSubscriptionRow($payments[$row->id], $vendorId)));
    }

    private function walletSubscriptionRow(SubscriptionTransaction $payment, int $vendorId): WithdrawRequest
    {
        $package = $payment->package?->package_name ?? ($payment->package_details['package_name'] ?? null);

        // Every column a withdraw row has, so the app reads both kinds of row the same way.
        $row = (new WithdrawRequest)->forceFill([
            'id' => $payment->id,
            'vendor_id' => $vendorId,
            'admin_id' => null,
            'delivery_man_id' => null,
            'withdrawal_method_id' => null,
            'withdrawal_method_fields' => null,
            'sender_note' => null,
            'user_note' => null,
            'updated_at' => $payment->created_at,
            'amount' => $payment->paid_amount,
            'type' => 'subscription',
            'approved' => 1,
            'transaction_note' => trim($package.($payment->store ? ' ('.$payment->store->name.')' : '')) ?: null,
            'created_at' => $payment->created_at,
            // Shown in red under the note: the money left the wallet but the store no longer exists.
            'warning' => $payment->store ? null : translate('Store deleted'),
        ]);

        return $row->setRelation('method', (new WithdrawalMethod)->forceFill(['method_name' => translate('Wallet')]))
            ->setRelation('disbursementMethod', null);
    }
    public function createForVendor(mixed $vendor, array $data = []): array
    {
        $method = app(WithdrawalMethodService::class)->find($data['withdrawal_method_id'] ?? null);

        if (! $method) {
            return ['status_code' => 403, 'code' => 'id', 'message' => translate('No data found')];
        }

        $wallet = $vendor?->wallet;

        if (! ($wallet?->balance >= $data['amount'])) {
            return ['status_code' => 403, 'code' => 'amount', 'message' => translate('messages.Insufficient balance')];
        }

        DB::table('withdraw_requests')->insert([
            'vendor_id' => $wallet?->vendor_id,
            'amount' => $data['amount'],
            'transaction_note' => null,
            'withdrawal_method_id' => $data['withdrawal_method_id'],
            'withdrawal_method_fields' => json_encode($this->withdrawalMethodFieldValues($method, $data['fields'] ?? [])),
            'approved' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $wallet?->increment('pending_withdraw', $data['amount']);
        rescue(fn () => StoreWithdrawRequested::dispatch(WithdrawRequest::where('vendor_id', $wallet->vendor_id)->latest()->first()));

        return ['status_code' => 200, 'message' => translate('messages.Withdraw request placed successfully')];
    }
    /**
     * Withdraw a pending request the vendor owns.
     *
     * The `vendor_id` filter is the authorization, and it also decides whose wallet is credited
     * back: the old panel code looked the request up by id alone and then decremented
     * `Helpers::get_vendor_id()`'s wallet, so closing someone else's request both deleted their row
     * and drove the closer's own `pending_withdraw` negative.
     */
    public function closeForVendor(mixed $id, mixed $vendorId): bool
    {
        // Only a pending request can be closed — the screen offers no other, and deleting a decided
        // one would erase the record of money already paid or refused (multi-store plan, Phase 0).
        $request = WithdrawRequest::where('vendor_id', $vendorId)->where('approved', 0)->find($id);

        if (! $request) {
            return false;
        }

        app(StoreWalletService::class)->findForVendor($vendorId)?->decrement('pending_withdraw', $request['amount']);

        return (bool) $request->delete();
    }

    private function ownerList(string $ownerColumn, mixed $ownerId, array $paginate): LengthAwarePaginator
    {
        return WithdrawRequest::with(['method', 'disbursementMethod'])
            ->whereNotNull($ownerColumn)
            ->where($ownerColumn, $ownerId)
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** `pending`/`approved`/`denied` as the `approved` column stores them. */
    private const ADMIN_APPROVED_MAP = ['pending' => 0, 'approved' => 1, 'denied' => 2];

    /**
     * The admin's vendor withdraw queue.
     *
     * The list screen, its export and its search box built this chain three times: the status tab
     * mapped onto `approved`, and a keyword matched against the names of the vendor's stores.
     *
     * `$with` is the caller's because the three screens need different things loaded -- the list
     * shows each store's logo and so wants `vendor.stores.storage`, the export wants only the
     * vendor -- and loading the union would give the export queries it never had.
     *
     * The search is applied when `$key` is non-empty, which is what `isset($request['search'])`
     * decided before: an absent box gives `[]`, and a present but empty one gives `['']`, which
     * matches every named store exactly as it used to.
     */
    public function adminVendorQuery(array $with, mixed $status, array $key)
    {
        return WithdrawRequest::with($with)
            ->when(isset(self::ADMIN_APPROVED_MAP[$status]), function ($query) use ($status) {
                return $query->where('approved', self::ADMIN_APPROVED_MAP[$status]);
            })
            ->when($key !== [], function ($query) use ($key) {
                return $query->whereHas('vendor', function ($query) use ($key) {
                    $query->whereHas('stores', function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->where('name', 'like', "%{$value}%");
                        }
                    });
                });
            })
            ->whereNotNull('vendor_id');
    }

    /**
     * Request counts and money per `approved` value, for the summary strip and the tab counters.
     *
     * One grouped query rather than a `count()` per tile, and it deliberately ignores the status
     * tab and the search box -- those are what the table itself is showing.
     */
    public function adminVendorSummary()
    {
        return WithdrawRequest::selectRaw('approved, COUNT(*) as requests, SUM(amount) as amount')
            ->whereNotNull('vendor_id')
            ->groupBy('approved')
            ->get()
            ->keyBy('approved');
    }

    /** One request, with whatever the screen showing it needs loaded. Null when the id is unknown. */
    public function adminVendorFind(array $with, mixed $id): ?WithdrawRequest
    {
        return WithdrawRequest::with($with)->where(['id' => $id])->first();
    }

    /** The request a status change is about to write. A missing id is a 404, as it was. */
    public function adminVendorFindOrFail(mixed $id): WithdrawRequest
    {
        return WithdrawRequest::findOrFail($id);
    }

    /**
     * Every request a vendor has made, as a query.
     *
     * The caller orders it: the store detail screen's transaction tab wants newest first and
     * paginates, its export takes the lot in id order.
     */
    public function adminVendorRequestsFor(mixed $vendorId)
    {
        return WithdrawRequest::where('vendor_id', $vendorId);
    }

    /** Money already paid out to the stores of one module, for the store list's summary tile. */
    public function adminApprovedTotalForModule(mixed $moduleId): mixed
    {
        return WithdrawRequest::whereHas('store', function ($query) use ($moduleId) {
            $query->where('module_id', $moduleId);
        })
            ->where(['approved' => 1])
            ->sum('amount');
    }
}
