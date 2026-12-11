<?php

namespace App\Services\Vendor;

use App\Models\UserInfo;

use App\CentralLogics\Helpers;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreWallet;
use App\Models\Vendor;
use App\Services\BaseService;
use App\Support\Storage\FileStorage;
use Illuminate\Support\Facades\DB;
use App\Models\AccountTransaction;
use App\Models\OrderTransaction;
use App\Models\WithdrawRequest;
use App\Models\VendorSchedule;
use App\Services\System\BusinessSettingService;

/**
 * The admin's Users › Vendor Management (Documentation/multi-store/multi-store-implementation.md,
 * Phase 2). A vendor is the account that owns stores; this is where it is created, edited,
 * approved and removed.
 */
class VendorManagementService extends BaseService
{
    /** Orders still in motion — a vendor or store with any of these cannot be removed. */
    public const RUNNING_ORDER_STATUSES = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'];

    /** The designs take one "owner full name"; vendors keep first and last name apart. */
    public function splitName(string $fullName): array
    {
        $parts = preg_split('/\s+/', trim($fullName), 2);

        return [$parts[0] ?? '', $parts[1] ?? null];
    }

    /** An account the admin creates needs no review. */
    public function getAddData(array $data): array
    {
        [$firstName, $lastName] = $this->splitName($data['name']);

        return [
            'f_name' => $firstName,
            'l_name' => $lastName,
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => bcrypt($data['password']),
            'zone_id' => $data['zone_id'],
            'address' => $data['address'],
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            // Keep admin-created accounts consistent with vendor self-registration: the owner
            // photo is stored against the vendor account, not against any individual store.
            'image' => FileStorage::upload('vendor/', $data['image']),
            'approval_status' => Vendor::APPROVAL_APPROVED,
            'status' => 1,
        ];
    }

    public function getUpdateData(array $data): array
    {
        [$firstName, $lastName] = $this->splitName($data['name']);

        return array_filter([
            'f_name' => $firstName,
            'l_name' => $lastName,
            'email' => $data['email'],
            'phone' => $data['phone'],
            'zone_id' => $data['zone_id'],
            'address' => $data['address'],
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'password' => ! empty($data['password']) ? bcrypt($data['password']) : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * The counters on the vendor's page. Read without the zone/store global scopes: they are
     * the vendor's totals across every store and module, not one panel's slice.
     */
    public function overview(Vendor $vendor): array
    {
        $stores = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)
            ->selectRaw('COUNT(*) AS total, SUM(approval_status = ?) AS approved, SUM(approval_status = ?) AS pending', [Store::APPROVAL_APPROVED, Store::APPROVAL_PENDING])
            ->first();

        // The same cards as the vendor's own Business overview: stores approved (pending under
        // them), items / services / vehicles, orders = every order, rental trip and service booking.
        $business = app(BusinessOverviewService::class);
        $cards = $business->overviewCards($vendor, $business->counters($vendor, 'overall'));

        $wallet = StoreWallet::where('vendor_id', $vendor->id)->first();

        // Commission and this month are not columns on the wallet; they are summed from the
        // vendor's transactions.
        $earned = app(\App\Services\Order\OrderTransactionService::class)->vendorWalletSummary($vendor->id);

        return [
            'stores' => ['approved' => (int) $stores->approved, 'pending' => (int) $stores->pending, 'total' => (int) $stores->total],
            'items' => $cards['items'] ?? null,
            'services' => $cards['services'] ?? null,
            'vehicles' => $cards['vehicles'] ?? null,
            'orders' => ['total' => $cards['orders']['total'], 'running' => $cards['orders']['ongoing']],
            // The cards as the page draws them: Services / Vehicles only for a Rental / Service provider.
            'kpis' => $business->presentCards($cards),
            'wallet' => [
                'pending_withdraw' => (float) ($wallet->pending_withdraw ?? 0),
                'total_withdrawn' => (float) ($wallet->total_withdrawn ?? 0),
                'balance' => (float) ($wallet->balance ?? 0),
                'total_earning' => (float) ($wallet->total_earning ?? 0),
                'collected_cash' => (float) ($wallet->collected_cash ?? 0),
                'admin_commission' => $earned['admin_commission'] ?? 0.0,
                'this_month_earning' => $earned['this_month_earning'] ?? 0.0,
            ],
        ];
    }

    /**
     * Why the vendor cannot be deleted yet, or null (decision #10): no store with a running
     * order, no cash in hand owed to the platform, and nothing the platform still owes them.
     */
    public function deleteRefusal(Vendor $vendor): ?string
    {
        $storeIds = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->pluck('id');

        if ($storeIds->isNotEmpty() && Order::withoutGlobalScopes()->withoutRepeatContainer()->whereIn('store_id', $storeIds)->whereIn('order_status', self::RUNNING_ORDER_STATUSES)->exists()) {
            return translate('messages.You can not delete this vendor Please complete the ongoing and accepted orders');
        }

        $wallet = StoreWallet::where('vendor_id', $vendor->id)->first();

        if ($wallet && $wallet->collected_cash > 0) {
            return translate('messages.This vendor has cash in hand Collect it before deleting');
        }

        if ($wallet && ($wallet->balance > 0 || $wallet->pending_withdraw > 0)) {
            return translate('messages.This vendor still has a balance or a withdraw request Settle it before deleting');
        }

        return null;
    }

    /** Removes the vendor and every store they own. Call only when deleteRefusal() is null. */
    public function delete(Vendor $vendor): void
    {
        DB::transaction(function () use ($vendor) {
            $stores = Store::withoutGlobalScopes()->with('deliverymen')->where('vendor_id', $vendor->id)->get();

            foreach ($stores as $store) {
                Helpers::check_and_delete('store/', $store->logo);
                Helpers::check_and_delete('store/cover/', $store->cover_photo);

                // A delivery man belongs to the VENDOR and works in one zone (multi-store decision #33):
                // `deliverymen()` is a hasMany on the legacy `store_id`, so this deleted people who still
                // serve the vendor's other stores -- and their photos and identity documents with them.
                // They are left alone now at every delete path, store and vendor alike: their wallet,
                // earnings and transaction rows depend on them existing, so removing the person would
                // orphan money.
                $store->discount()->delete();
                $store->schedules()->delete();
                $store->storeConfig()->delete();
                $store->translations()->delete();
                $store->delete();
            }

            Helpers::check_and_delete('vendor/', $vendor->image);
            UserInfo::where('vendor_id', $vendor->id)->delete();
            $vendor->config()->delete();
            $vendor->schedules()->delete();
            $vendor->notificationSettings()->delete();
            StoreWallet::where('vendor_id', $vendor->id)->delete();
            $vendor->delete();
        });
    }

    /** A vendor's cash-collected transactions, newest first (a query, not yet read). */
    public function cashTransactionsQuery($vendor)
    {
        return AccountTransaction::where('from_type', 'store')->where('type', 'collected')->where('from_id', $vendor->id)->latest();
    }

    /** A vendor's order transactions, newest first (a query). */
    public function digitalTransactionsQuery($vendor)
    {
        return OrderTransaction::where('vendor_id', $vendor->id)->latest();
    }

    /** A vendor's opening slots in order of opening time. */
    public function scheduleSlots($vendor)
    {
        return VendorSchedule::where('vendor_id', $vendor->id)->orderBy('opening_time')->get();
    }

    /** A vendor's stores for the stores or requests tab: every module, searched, paginated. */
    public function storesOfVendorPage($vendor, $tab, $request)
    {
        return Store::withoutGlobalScopes()
            ->with(['translations', 'module:id,module_name,module_type', 'zone:id,name', 'store_sub_update_application.package:id,package_name,price,validity', 'storage', 'storeConfig'])
            ->withCount(['orders' => fn ($q) => $q->withoutGlobalScopes()->withoutRepeatContainer()])
            ->withCount(['items' => fn ($q) => $q->withoutGlobalScopes(), 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1)])
            ->where('vendor_id', $vendor->id)
            ->when($tab === 'stores', fn ($q) => $q->approved(), fn ($q) => $q->whereIn('approval_status', [Store::APPROVAL_PENDING, Store::APPROVAL_DENIED]))
            ->when($request['search'], fn ($q) => $q->where('name', 'like', '%'.$request['search'].'%'))
            ->latest()
            ->paginate(config('default_pagination'))
            ->appends($request->only('tab', 'search'));
    }

    /**
     * What the vendor page's store table prints for each store, keyed by store id -- the vendor
     * panel's store list columns: the plan and its note, the catalogue size with its noun (the
     * same counter as the vendor's store switcher, so Items / Services / Vehicles agree), and the
     * dates.
     */
    public function storeRows($stores): array
    {
        $catalogue = app(VendorLayoutService::class)->catalogueCounts(collect($stores->items()));
        $commission = app(BusinessSettingService::class)->value('admin_commission');
        $rows = [];

        foreach ($stores as $store) {
            $package = $store->store_sub_update_application?->package;
            $subscription = $store->store_business_model === 'subscription';

            $rows[$store->id] = [
                'plan' => $subscription ? ($package?->package_name ?? translate('Subscription')) : translate('Commission'),
                'planNote' => $subscription
                    ? ($package ? Helpers::format_currency($package->price).' / '.$package->validity.' '.translate('days') : null)
                    : ($store->comission ?? $commission).'%',
                'catalogue' => $catalogue[$store->id]['count'] ?? 0,
                'catalogueLabel' => $catalogue[$store->id]['label'] ?? translate('Items'),
                'joined' => Helpers::date_format($store->created_at),
                'joinedAgo' => $store->created_at?->diffForHumans(),
                'joinedAt' => Helpers::time_date_format($store->created_at),
                'deniedOn' => $store->isDenied() && $store->denied_at ? Helpers::date_format($store->denied_at) : null,
            ];
        }

        return $rows;
    }

    /** One store of any module with its module, zone, vendor, package and storage, or a 404. */
    public function findStoreWithRelationsOrFail($storeId)
    {
        return Store::withoutGlobalScopes()->with(['module', 'zone', 'vendor', 'package', 'storage'])->findOrFail($storeId);
    }

    /** One store of any module, or a 404. */
    public function findStoreOrFail($storeId)
    {
        return Store::withoutGlobalScopes()->findOrFail($storeId);
    }

    /** One schedule slot, or a 404. */
    public function findSlotOrFail($slot)
    {
        return VendorSchedule::findOrFail($slot);
    }

    /** One vendor, or a 404. */
    public function findVendorOrFail($id)
    {
        return Vendor::findOrFail($id);
    }

    /** A vendor's withdraw requests, newest first, ten to a page. */
    public function withdrawRequestsPageOfVendor($vendorId)
    {
        return WithdrawRequest::where('vendor_id', $vendorId)->latest()->paginate(10);
    }
}
