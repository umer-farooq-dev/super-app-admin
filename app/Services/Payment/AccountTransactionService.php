<?php

namespace App\Services\Payment;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\AccountTransaction;
use App\Models\AdminWallet;
use App\Services\BaseService;
use App\Traits\Payment\CashCollectionTrait;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use App\Models\Vendor;
use App\Models\DeliveryMan;
use App\Models\Store;

class AccountTransactionService extends BaseService
{
    use CashCollectionTrait;

    /**
     * The figures shown beside Collect Cash's amount field.
     *
     * This endpoint deliberately returns the wallet's lifetime total: the legacy delivery-man
     * lookup returns the remaining earning balance, which does not match this form's label.
     */
    public function accountData(mixed $account): array
    {
        $wallet = $account?->wallet;
        $precision = (int) config('round_up_to_digit', 2);
        $cashInHand = round((float) ($wallet?->collected_cash ?? 0), $precision);
        $totalEarning = round((float) ($wallet?->total_earning ?? 0), $precision);

        return [
            'cash_in_hand' => $cashInHand,
            'total_earning' => $totalEarning,
            'cash_in_hand_formatted' => Helpers::format_currency($cashInHand),
            'total_earning_formatted' => Helpers::format_currency($totalEarning),
        ];
    }

    /** One collection record with its rider, for the admin's view screen. 404 when it is gone. */
    /**
     * Writes a collected-cash entry, takes the amount off the payee's wallet and adds it to the
     * admin's manually received total, all or nothing. A failure is rolled back and rethrown.
     */
    public function recordCollection(AccountTransaction $account_transaction, mixed $data, mixed $request): void
    {
        try
        {
            DB::beginTransaction();
            $account_transaction->save();
            $data->wallet->decrement('collected_cash', $request['amount']);
            AdminWallet::where('admin_id', Admin::where('role_id', 1)->first()->id)->increment('manual_received', $request['amount']);

            DB::commit();
        }
        catch(\Exception $e)
        {
            DB::rollBack();
            throw $e;
        }
    }

    public function findWithDeliveryMan(mixed $id): AccountTransaction
    {
        return AccountTransaction::with('deliveryman')->findOrFail($id);
    }

    public function getDeliveryManCollectedList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->collectedList('deliveryman', $filters['delivery_man_id'] ?? null, $filters, $paginate);
    }

    public function getVendorCollectedList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->collectedList('store', $filters['vendor_id'] ?? null, $filters, $paginate);
    }

    private function collectedList(string $owner, mixed $ownerId, array $filters, array $paginate): LengthAwarePaginator
    {
        $terms = isset($filters['search']) ? explode(' ', (string) $filters['search']) : [];

        return AccountTransaction::when($terms !== [], fn ($query) => $query->where(function ($inner) use ($terms) {
            foreach ($terms as $term) {
                $inner->orWhere('ref', 'like', "%{$term}%");
            }
        }))
            ->where('type', 'collected')
            ->where('created_by', $owner)
            ->where('from_id', $ownerId)
            ->where('from_type', $owner)
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * Cash a store's vendor has handed in, as a query.
     *
     * Collection rows are written with the **vendor** id as `from_id` (helpers.php), not the store
     * id. The caller finishes it: the detail tab paginates, the export takes the lot.
     */
    public function adminStoreCollectedQuery(mixed $vendorId)
    {
        return AccountTransaction::where('from_type', 'store')->where('type', 'collected')->where('from_id', $vendorId);
    }

    /** Collected-cash entries, searched, with their payee relations, newest first, paginated. */
    public function collectedPage($request, $key)
    {
        return AccountTransaction::
        when(isset($request['search']), function ($query) use ($key) {
            return $query->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('ref', 'like', "%{$value}%");
                }
            });
        })->where('type', 'collected' )
            // last_location feeds the row's map drawer. It was never loaded, but the payee
            // relations resolved to null for every row, so nothing ever reached for it.
            ->with(['vendor.storage', 'deliveryman.storage', 'deliveryman.last_location', 'rider.storage', 'rider.last_location'])
            ->latest()->paginate(config('default_pagination'))
            ->appends($request->except('page'));
    }

    /** Entry count and total per source of the collected-cash ledger. */
    public function collectedSummaryByFromType()
    {
        return AccountTransaction::where('type', 'collected')
            ->selectRaw('from_type, COUNT(*) as entries, SUM(amount) as amount')
            ->groupBy('from_type')
            ->get()
            ->keyBy('from_type');
    }

    /** A vendor with the wallet loaded, or null. */
    public function vendorWithWallet($id)
    {
        return Vendor::with('wallet')->find($id);
    }

    /** A delivery man with the wallet loaded, or null. */
    public function deliveryManWithWallet($id)
    {
        return DeliveryMan::with('wallet')->where('is_delivery', 1)->find($id);
    }

    /** A rider with the wallet loaded, or null. */
    public function riderWithWallet($id)
    {
        return DeliveryMan::with('wallet')->rider()->find($id);
    }

    /** One vendor or null. */
    public function findVendor($id)
    {
        return Vendor::find($id);
    }

    /** The vendor who owns a store of any module, or null. */
    public function vendorOfStore($storeId)
    {
        return Store::withoutGlobalScopes()->find($storeId)?->vendor;
    }

    /** One delivery man or null. */
    public function findDeliveryMan($id)
    {
        return DeliveryMan::find($id);
    }

    /** One rider or null. */
    public function findRider($id)
    {
        return DeliveryMan::rider()->find($id);
    }

    /** One entry with its delivery man and vendor, or a 404. */
    public function findWithPayeesOrFail($id)
    {
        return AccountTransaction::with(['deliveryman', 'vendor.storage'])->findOrFail($id);
    }

    /** Deletes one entry. */
    public function deleteById($id)
    {
        return AccountTransaction::where('id', $id)->delete();
    }

    /** Collected-cash entries for the export, searched, newest first. */
    public function collectedForExport($request, $key)
    {
        return AccountTransaction::
        when(isset($request['search']), function ($query) use ($key) {
            return $query->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('ref', 'like', "%{$value}%");
                }
            });
        }) ->where('type', 'collected')
            ->latest()->get();
    }

    /** Collected-cash entries matching a search, for the live table. */
    public function collectedForSearch($key)
    {
        return AccountTransaction::where(function ($q) use ($key) {
            foreach ($key as $value) {
                $q->orWhere('ref', 'like', "%{$value}%");
            }
        })
            ->where('type', 'collected' )
            ->get();
    }
}
