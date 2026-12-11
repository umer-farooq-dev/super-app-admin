<?php

namespace App\Http\Controllers\Admin;

use App\Events\Store\StoreWithdrawRequestReviewed;
use App\Events\Store\StoreStatusChanged;
use App\Events\Store\StoreApplicationReviewed;
use Illuminate\Support\Facades\Schema;
use App\Rules\ImageFile;
use App\Rules\TaxIdentificationNumber;
use App\Rules\PhoneNumber;
use App\Rules\EmailAddress;
use App\Rules\StrongPassword;
use App\Support\Settings\BusinessRules;
use App\Exports\DisbursementHistoryExport;
use App\Exports\StoreCashTransactionExport;
use App\Exports\StoreListExport;
use App\Exports\StoreOrderTransactionExport;
use App\Exports\StoreWiseItemReviewExport;
use App\Exports\StoreWiseWithdrawTransactionExport;
use App\Exports\StoreWithdrawTransactionExport;
use App\Http\Controllers\Controller;
use App\Models\AccountTransaction;
use App\Models\AddOn;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Store;
use App\Models\StoreConfig;
use App\Models\StoreSchedule;
use App\Models\StoreWallet;
use App\Models\SubscriptionPackage;
use App\Models\Vendor;
use App\Models\WithdrawRequest;
use App\Models\Zone;
use App\Observers\StoreObserver;
use App\Scopes\StoreScope;
use App\Http\Requests\Admin\Store\AdminStoreScheduleRequest;
use App\Http\Requests\Admin\Store\AdminStoreStoreRequest;
use App\Http\Requests\Admin\Store\AdminStoreUpdateRequest;
use App\Services\System\DataSettingService;
use App\Services\Chat\ConversationService;
use App\Services\Chat\MessageService;
use App\Services\Chat\UserInfoService;
use App\Services\Payment\AccountTransactionService;
use App\Services\Payment\DisbursementDetailService;
use App\Services\Order\OrderTransactionService;
use App\Services\Zone\ZoneService;
use App\Services\Order\OrderService;
use App\Services\Store\StoreScheduleService;
use App\Services\Vendor\VendorService;
use App\Services\Item\AddonService;
use App\Services\System\TranslationService;
use Modules\TaxModule\Services\SystemTaxSetupService;
use App\Services\Payment\SubscriptionPackageService;
use App\Services\Store\StoreBulkImportService;
use App\Services\Admin\AdminService;
use App\Services\System\BusinessSettingService;
use App\Support\Storage\FileStorage;
use App\Services\Store\StoreService;
use App\Services\Store\StoreWalletService;
use App\Services\Payment\WithdrawRequestService;
use App\Services\Store\StoreApprovalService;
use App\Traits\Report\ExportRowStreamTrait;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;
use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use App\Services\Store\StoreConfigService;
use App\Services\Vendor\VendorSettingsService;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Rap2hpoutre\FastExcel\FastExcel;
use Illuminate\Support\Facades\Log;
use App\Support\Cache\ApiCache;
use App\Services\Item\TempProductService;
use App\Services\Item\ItemService;
use App\Models\DataSetting;
use App\Models\DisbursementDetails;
use App\Models\Message;
use App\Models\Module;
use App\Models\UserInfo;
class VendorController extends Controller
{
    use ExportRowStreamTrait;

    /**
     * Whether getStoreReelsFilteredQuery() narrowed the reel list beyond the store scope.
     * Set there, read to decide if the store-wide total can be taken from the paginator.
     */
    private bool $storeReelsAreFiltered = false;

    public function index()
    {
        return view('admin-views.vendor.index');
    }

    public function store(AdminStoreStoreRequest $request)
    {
        $vendor = app(VendorService::class)->adminFindOrFail($request->vendor_id);

        $moduleId = (int) Config::get('module.current_module_id');

        try {
            $store = app(StoreService::class)->createByAdmin($vendor, $moduleId, $request);
        } catch (\Exception $ex) {
            Log::error('admin.vendor_controller.store_failed', [
                'error' => $ex->getMessage(),
                'file' => $ex->getFile().':'.$ex->getLine(),
            ]);
            // Built by hand now that there is no validator here: error_processor() would have
            // translated the message, so it is translated the same way.
            return response()->json(['errors' => [['code' => 'store_add', 'message' => translate($ex->getMessage())]]]);
        }

        return response()->json(['message' => translate('Added successfully'), 'redirect' => route('admin.store.list')]);
    }

    public function edit($id)
    {
        if (getEnvMode() == 'demo' && $id == 2) {
            Toastr::warning(translate('messages.You can not edit this store please add a new store to edit'));

            return back();
        }
        $store = app(StoreService::class)->adminEditableRow($id);

        return view('admin-views.vendor.edit', compact('store'));
    }

    public function update(AdminStoreUpdateRequest $request, Store $store)
    {
        $slug = Str::slug($request->name[array_search('default', $request->lang)]);
        $store->slug = $store->slug ? $store->slug : "{$slug}{$store->id}";
        $store->email = $request->email;
        $store->phone = $request->phone;
        $store->logo = $request->has('logo') ? FileStorage::update('store/', $store->logo, $request->file('logo')) : $store->logo;
        $store->cover_photo = $request->has('cover_photo') ? FileStorage::update('store/cover/', $store->cover_photo, $request->file('cover_photo')) : $store->cover_photo;
        $store->name = $request->name[array_search('default', $request->lang)];
        $store->address = $request->address[array_search('default', $request->lang)];
        $store->latitude = $request->latitude;
        $store->longitude = $request->longitude;
        $store->zone_id = $request->zone_id;
        $store->tin = $request->tin;
        $store->tin_expire_date = $request->tin_expire_date;
        $extension = $request->has('tin_certificate_image') ? $request->file('tin_certificate_image')->getClientOriginalExtension() : 'png';
        $store->tin_certificate_image = $request->has('tin_certificate_image') ? FileStorage::update('store/', $store->tin_certificate_image, $request->file('tin_certificate_image')) : $store->tin_certificate_image;
        $store->delivery_time = $request->minimum_delivery_time.'-'.$request->maximum_delivery_time.' '.$request->delivery_time_type;
        $store->save();

        $translations = app(TranslationService::class);
        foreach (['name' => $store->name, 'address' => $store->address] as $field => $value) {
            $translations->addOrUpdate($request, $field, $field, 'Store', $store->id, $value);
        }

        // The store's own chat identity follows the store (multi-store plan, Phase 6).
        app(\App\Services\Chat\UserInfoService::class)->syncStore($store);

        if ($request->approve_vendor == 1) {
            $request->merge([
                'status' => 1,
                'id' => $store->id,
            ]);
            $this->updateVendorApplication($request);
        }

        return response()->json([
            'message' => translate('Updated successfully'),
            'redirect' => route('admin.store.list'),
        ]);
    }

    public function destroy(Request $request, Store $store)
    {
        if (getEnvMode() == 'demo' && $store->id == 2) {
            Toastr::warning(translate('messages.You can not delete this store please add a new store to delete'));

            return back();
        }
        if (app(OrderService::class)->storeHasRunningOrder($store->id)) {
            Toastr::warning(translate('messages.You can not delete this store Please complete the ongoing and accepted orders'));

            return back();
        }

        // Plan time the vendor paid for and will not use goes back to their wallet (decision #16).
        app(\App\Services\Payment\StoreSubscriptionService::class)->refundOnRemoval($store);

        // Deleting a store removes that store only. The vendor, their sign-in, chat identity and
        // other stores stay — the vendor is deleted from the vendor's own page.
        FileStorage::delete('store/', $store->logo);

        FileStorage::delete('store/cover/', $store->cover_photo);

        // A delivery man belongs to the VENDOR and works in one zone (multi-store decision #33):
        // `deliverymen()` is a hasMany on the legacy `store_id`, so this deleted people who still
        // serve the vendor's other stores -- and their photos and identity documents with them.
        // They are left alone now at every delete path, store and vendor alike: their wallet,
        // earnings and transaction rows depend on them existing, so removing the person would
        // orphan money.
        $store?->discount()?->delete();
        $store?->schedules()?->delete();
        $store?->storeConfig()?->delete();
        $store?->translations()?->delete();
        $store?->delete();

        Toastr::success(translate('messages.Store removed'));

        return back();
    }

    public function view(Request $request, $store_id, $tab = null, $sub_tab = 'cash')
    {
        $filter = $request?->filter;
        $key = explode(' ', request()->search ?? '');
        // The meta-data tab needs the untranslated row; fetching it here instead of
        // re-querying inside that branch keeps the store to a single hydration, which in
        // turn keeps its vendor and module relations to one load each for the whole page.
        $store = app(StoreService::class)->findForDetailsOrFail($tab, $store_id);

        if (addon_published_status('Rental') && $store->module_type == 'rental') {
            return to_route('admin.rental.provider.details', ['id' => $store_id, 'tab' => $tab]);
        }

        $wallet = $this->walletOrCreate($store);
        if ($tab == 'settings') {
            return $this->vendorViewSettings($store);
        } elseif ($tab == 'order') {
            return $this->vendorViewOrder($filter, $key, $store);
        } elseif ($tab == 'item') {
            return $this->vendorViewItem($sub_tab, $key, $store);
        } elseif ($tab == 'discount') {
            return view('admin-views.vendor.view.discount', compact('store'));
        } elseif ($tab == 'transaction') {
            return $this->vendorViewTransaction($sub_tab, $store);
        } elseif ($tab == 'reviews') {
            return $this->vendorViewReviews($sub_tab, $store);
        } elseif ($tab == 'reels') {
            return $this->vendorViewReels($request, $store);
        } elseif ($tab == 'conversations') {
            return $this->vendorViewConversations($sub_tab, $store);
        } elseif ($tab == 'meta-data') {
            return view('admin-views.vendor.view.meta-data', compact('store', 'sub_tab'));
        } elseif ($tab == 'disbursements') {
            return $this->vendorViewDisbursements($key, $store);
        } elseif ($tab == 'business_plan') {
            return $this->vendorViewBusinessPlan($store);
        }

        $business_overview = $this->vendorViewOverview($store);

        return view('admin-views.vendor.view.index', compact('store', 'wallet', 'business_overview'));
    }

    /** The vendor's wallet; a vendor that has none yet gets an empty one on first view. */
    private function walletOrCreate($store): StoreWallet
    {
        $wallet = $store->vendor->wallet;
        if (! $wallet) {
            $wallet = new StoreWallet;
            $wallet->vendor_id = $store->vendor->id;
            $wallet->total_earning = 0.0;
            $wallet->total_withdrawn = 0.0;
            $wallet->pending_withdraw = 0.0;
            $wallet->created_at = now();
            $wallet->updated_at = now();
            $wallet->save();
        }

        return $wallet;
    }

    /** The transaction tab: cash, digital and withdraw lists, each with its count. */
    private function vendorViewTransaction($sub_tab, $store)
    {
        $vendorId = $store->vendor->id;
        $transactionQueries = [
            'cash' => app(AccountTransactionService::class)->adminStoreCollectedQuery($vendorId),
            'digital' => app(OrderTransactionService::class)->query()->where('vendor_id', $vendorId)->latest(),
            'withdraw' => app(WithdrawRequestService::class)->adminVendorRequestsFor($vendorId)->latest(),
        ];
        $sub_tab = array_key_exists($sub_tab, $transactionQueries) ? $sub_tab : 'cash';

        // The active sub-tab's paginator already counts its own rows — reuse that total
        // for the tab label instead of running the same count a second time.
        $transactions = $transactionQueries[$sub_tab]->paginate(25);
        $transactionCounts = [$sub_tab => $transactions->total()];
        foreach ($transactionQueries as $name => $query) {
            if ($name !== $sub_tab) {
                $transactionCounts[$name] = $query->count();
            }
        }

        return view('admin-views.vendor.view.transaction', compact('store', 'sub_tab', 'transactions', 'transactionCounts'));
    }

    /** Sets the store's package (from the subscription when it is the same one) and reads its business overview. */
    private function vendorViewOverview($store): mixed
    {
        $subscribedPackage = $store->store_sub_update_application?->package ?? $store->store_sub?->package;

        if (! $store->package_id) {
            $store->setRelation('package', null);
        } elseif ($subscribedPackage && $subscribedPackage->id == $store->package_id) {
            $store->setRelation('package', $subscribedPackage);
        } else {
            $store->loadMissing('package');
        }

        return app(OrderTransactionService::class)->storeBusinessOverview($store->id);
    }

    public function disbursement_export(Request $request, $id, $type)
    {
        $key = explode(' ', $request['search'] ?? '');

        $store = app(StoreService::class)->adminFind($id);
        $disbursements = app(DisbursementDetailService::class)
            ->adminVendorHistoryQuery($store->vendor_id, $request['search'], $key)
            ->latest()->get();
        $data = [
            'disbursements' => $disbursements,
            'search' => $request->search ?? null,
            'store' => $store->name,
            'type' => 'store',
            'is_provider' => $request->provider_id ?? null,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new DisbursementHistoryExport($data), 'Disbursementlist.xlsx');
        } elseif ($request->type == 'csv') {
            return Excel::download(new DisbursementHistoryExport($data), 'Disbursementlist.csv');
        }
    }

    public function view_tab(Store $store)
    {

        Toastr::error(translate('messages.Unknown tab'));

        return back();
    }

    private function canAccessStoreReelsTab(Store $store): bool
    {
        return addon_published_status('ReelsModule')
            && class_exists('Modules\\ReelsModule\\Entities\\Reel')
            && class_exists('Modules\\ReelsModule\\Entities\\ReelEngagement')
            && in_array($store->module_type, ['grocery', 'food', 'ecommerce', 'pharmacy'], true);
    }

    private function getStoreReelsFilteredQuery(Request $request, int $storeId)
    {
        $reelModel = 'Modules\\ReelsModule\\Entities\\Reel';
        $reelEngagementModel = 'Modules\\ReelsModule\\Entities\\ReelEngagement';
        $keywords = array_filter(explode(' ', (string) $request->input('search', '')));
        $reelStatuses = array_values(array_filter((array) $request->input('reel_status', [])));
        $today = Carbon::today()->toDateString();

        // 'store' is deliberately not eager-loaded: this list is scoped to one store, which
        // the caller already holds. Loading it here would hydrate a second Store and repeat
        // its config/storage/translation reads.
        $query = $reelModel::with(['storage'])
            ->withCount([
                'engagements as total_views' => fn (Builder $builder) => $builder->where('type', $reelEngagementModel::TYPE_VIEW),
                'engagements as total_likes' => fn (Builder $builder) => $builder->where('type', $reelEngagementModel::TYPE_LIKE),
                'engagements as total_store_visits' => fn (Builder $builder) => $builder->where('type', $reelEngagementModel::TYPE_VISIT),
            ])
            ->where('store_id', $storeId);

        $storeOnlyWheres = count($query->getQuery()->wheres);

        $query->when($request->filled('status_filter'), function ($builder) use ($request) {
                $builder->where('status', $request->status_filter === 'active' ? 1 : 0);
            })
            ->when(!empty($keywords), function ($builder) use ($keywords) {
                foreach ($keywords as $value) {
                    $builder->where(function ($subQuery) use ($value) {
                        $subQuery->where('id', 'like', "%{$value}%")
                            ->orWhere('description', 'like', "%{$value}%")
                            ->orWhereHas('store', function ($storeQuery) use ($value) {
                                $storeQuery->where('name', 'like', "%{$value}%");
                            })
                            ->orWhereHas('translations', function ($translationQuery) use ($value) {
                                $translationQuery->where('key', 'description')
                                    ->where('value', 'like', "%{$value}%");
                            });
                    });
                }
            });

        $this->applyStoreReelStatusFilter($query, $reelStatuses, $today);
        $this->applyStoreReelUploadDateFilter($query, $request);

        // Every filter above adds at least one where clause, so comparing the count against
        // the store-only baseline answers "was the list narrowed?" without maintaining a
        // second list of filter inputs that a future filter could drift out of sync with.
        $this->storeReelsAreFiltered = count($query->getQuery()->wheres) > $storeOnlyWheres;

        return $query;
    }

    private function applyStoreReelSorting($query, Request $request)
    {
        return match ($request->input('sort_by')) {
            'most_viewed' => $query->orderByDesc('total_views')->latest('id'),
            'most_liked' => $query->orderByDesc('total_likes')->latest('id'),
            'most_store_visit' => $query->orderByDesc('total_store_visits')->latest('id'),
            default => $query->latest(),
        };
    }

    private function applyStoreReelStatusFilter($query, array $statuses, string $today): void
    {
        $statuses = array_values(array_diff($statuses, ['all']));
        if (empty($statuses)) {
            return;
        }

        $query->where(function ($builder) use ($statuses, $today) {
            foreach ($statuses as $status) {
                if ($status === 'deactivated') {
                    $builder->orWhere('status', 0);
                }

                if ($status === 'live') {
                    $builder->orWhere(function ($subQuery) use ($today) {
                        $subQuery->where('status', 1)
                            ->where(function ($liveQuery) use ($today) {
                                $liveQuery->where('is_always_visible', 1)
                                    ->orWhere(function ($dateQuery) use ($today) {
                                        $dateQuery->where('is_always_visible', 0)
                                            ->whereDate('start_date', '<=', $today)
                                            ->whereDate('end_date', '>=', $today);
                                    });
                            });
                    });
                }

                if ($status === 'upcoming') {
                    $builder->orWhere(function ($subQuery) use ($today) {
                        $subQuery->where('status', 1)
                            ->where('is_always_visible', 0)
                            ->whereDate('start_date', '>', $today);
                    });
                }

                if ($status === 'expired') {
                    $builder->orWhere(function ($subQuery) use ($today) {
                        $subQuery->where('status', 1)
                            ->where('is_always_visible', 0)
                            ->whereDate('end_date', '<', $today);
                    });
                }
            }
        });
    }

    private function applyStoreReelUploadDateFilter($query, Request $request): void
    {
        $filterDate = $request->input('filter_date', 'all_time');

        match ($filterDate) {
            'this_week' => $query->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]),
            'this_month' => $query->whereBetween('created_at', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()]),
            'custom' => $this->applyStoreReelCustomDateFilter($query, $request),
            default => null,
        };
    }

    private function applyStoreReelCustomDateFilter($query, Request $request): void
    {
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }
    }

    private function getStoreReelsOverview(int $storeId, int $unfilteredReelCount): array
    {
        $reelModel = 'Modules\\ReelsModule\\Entities\\Reel';
        $reelEngagementModel = 'Modules\\ReelsModule\\Entities\\ReelEngagement';

        // One grouped aggregate instead of a count per engagement type — they all read the
        // same rows.
        $engagementTotals = $reelEngagementModel::query()
            ->whereHas('reel', fn (Builder $builder) => $builder->where('store_id', $storeId))
            ->selectRaw('type, COUNT(*) as total_count')
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        $countOf = fn (string $type) => (int) ($engagementTotals->get($type)?->total_count ?? 0);

        return [
            'total_reels' => $unfilteredReelCount,
            'total_views' => $countOf($reelEngagementModel::TYPE_VIEW),
            'total_likes' => $countOf($reelEngagementModel::TYPE_LIKE),
            'total_store_visits' => $countOf($reelEngagementModel::TYPE_VISIT),
        ];
    }

    private function getStoreReelFilterCount(Request $request): int
    {
        $count = 0;

        if ($request->filled('status_filter')) {
            $count++;
        }

        if (!empty(array_diff(array_filter((array) $request->input('reel_status', [])), ['all']))) {
            $count++;
        }

        if ($request->filled('sort_by') && $request->input('sort_by') !== 'all') {
            $count++;
        }

        if ($request->filled('filter_date') && $request->input('filter_date') !== 'all_time') {
            $count++;
        }

        if ($request->filled('search')) {
            $count++;
        }

        return $count;
    }

    public function list(Request $request)
    {

        // Counted by each store's own approval — a vendor can now hold an approved store and a
        // pending one, so the vendor's status no longer says which stores are live.
        $data = app(StoreService::class)->moduleStoreCounts();
        $total_store = $data->total_store;
        $active_stores = $data->active_stores;
        $inactive_stores = $data->inactive_stores;
        $recent_stores = $data->recent_stores;

        $key = explode(' ', $request['search'] ?? '');

        $zone_id = $request->query('zone_id', 'all');
        $type = $request->query('type', 'all');
        $module_id = $request->query('module_id', 'all');
        $stores = app(StoreService::class)->approvedListForPage($zone_id, $module_id, $request, $key, $type);
        $zone = app(ZoneService::class)->panelFilterZone($zone_id);

        $result = app(OrderTransactionService::class)->query()->where('module_id', Config::get('module.current_module_id'))
            ->selectRaw('COUNT(*) as total_transaction, SUM(admin_commission) as commission_earned')
            ->NotRefunded()
            ->first();

        $total_transaction = $result->total_transaction;
        $comission_earned = max(0, $result->commission_earned);

        $store_withdraws = app(WithdrawRequestService::class)->adminApprovedTotalForModule(Config::get('module.current_module_id'));

        return view('admin-views.vendor.list', compact('stores', 'zone', 'type', 'total_store', 'active_stores', 'inactive_stores', 'recent_stores', 'total_transaction', 'comission_earned', 'store_withdraws'));
    }

    public function pending_requests(Request $request)
    {
        $stores = $this->getNewStores($request, Store::APPROVAL_PENDING);
        $zone_id = $request->query('zone_id', 'all');
        $type = $request->query('type', 'all');
        $search_by = $request->query('search_by');
        $zone = app(ZoneService::class)->panelFilterZone($zone_id);

        return view('admin-views.vendor.pending_requests', compact('stores', 'zone', 'type', 'search_by'));
    }

    private function getNewStores($request, $storeApproveStatus)
    {

        $zone_id = $request->query('zone_id', 'all');
        $search_by = $request->query('search_by');
        $key = explode(' ', $search_by ?? '');
        $type = $request->query('type', 'all');
        $module_id = $request->query('module_id', 'all');

        $stores = app(StoreService::class)->listByApprovalStatus($storeApproveStatus, $zone_id, $module_id, $request, $search_by, $key, $type);

        return $stores;
    }

    public function deny_requests(Request $request)
    {
        $search_by = $request->query('search_by');
        $zone_id = $request->query('zone_id', 'all');
        $type = $request->query('type', 'all');
        $stores = $this->getNewStores($request, Store::APPROVAL_DENIED);
        $zone = app(ZoneService::class)->panelFilterZone($zone_id);

        return view('admin-views.vendor.deny_requests', compact('stores', 'zone', 'type', 'search_by'));
    }

    public function export(Request $request)
    {

        $key = explode(' ', $request['search'] ?? '');

        $zone_id = $request->query('zone_id', 'all');
        $module_id = $request->query('module_id', 'all');
        $stores = app(StoreService::class)->approvedListForExport($zone_id, $module_id, $request, $key);

        $stores_count = (clone $stores)->count();
        $stores = $this->streamExportRows($stores);

        $data = [
            'data' => $stores,
            'data_count' => $stores_count,
        ] + app(StoreService::class)->exportFilterLabels(
            $zone_id,
            request('module_id') ? Config::get('module.current_module_id') : null
        ) + [
            'search' => $request['search'] ?? null,
            'is_rental' => $request['is_rental'] ?? 0,
        ];

        $fileName = $request->is_rental == 1 ? 'Providers' : 'Stores';

        if ($request->type == 'csv') {
            return Excel::download(new StoreListExport($data), $fileName.'.csv');
        }

        return Excel::download(new StoreListExport($data), $fileName.'.xlsx');

    }

    public function get_stores(Request $request)
    {
        $zone_ids = array_values(array_filter((array) $request->zone_ids, function ($id) {
            return is_numeric($id);
        }));

        $exclude_ids = array_values(array_filter((array) $request->exclude_ids, function ($id) {
            return is_numeric($id);
        }));

        $includeAddonProviders = $request->boolean('include_addon_providers');

        $hiddenModuleTypes = [];
        if (! ($includeAddonProviders && addon_published_status('Rental'))) {
            $hiddenModuleTypes[] = 'rental';
        }
        if (! ($includeAddonProviders && addon_published_status('Service'))) {
            $hiddenModuleTypes[] = 'service';
        }

        $data = app(StoreService::class)->pickerOptions($hiddenModuleTypes, $zone_ids, $exclude_ids, $request);


         if (isset($request->all)) {
            $allOption = (object) [
            'id'   => $request->all  ? "all" : false,
            'text' => translate('All')
            ];

            $data->prepend($allOption);
        }

        return response()->json($data);
    }

    public function get_providers(Request $request)
    {
        $zone_ids = isset($request->zone_ids) ? (count($request->zone_ids) > 0 ? $request->zone_ids : []) : [];

        $data = app(StoreService::class)->pickerOptionsByZone($zone_ids, $request);

        if (isset($request->all)) {
            $data[] = (object) ['id' => 'all', 'text' => translate('All')];
        }

        return response()->json($data);
    }

    public function status(Store $store, Request $request)
    {
        // A store goes live only once approved and while its vendor is switched on — the
        // vendor's own switch hides all their stores (decisions #3, #8).
        if ($request->status && (! $store->isApproved() || ! $store->vendor?->status)) {
            Toastr::warning(! $store->isApproved()
                ? translate('messages.Approve the store before switching it on')
                : translate('messages.Switch the vendor on before their stores'));

            return back();
        }

        $store->status = $request->status;
        $store->save();

        if ($request->status == 0) {
            $store->revokeApiTokens();
        }

        StoreStatusChanged::dispatch($store, active: $request->status != 0);

        Toastr::success(translate('messages.Store status updated'));

        return back();
    }

    public function verifiedSeller(Store $store)
    {
        $status = app(StoreConfigService::class)->toggleVerifiedSeller($store);

        Toastr::success($status ? translate('Verified badge given') : translate('Removed verified badge'));

        return back();
    }

    public function verifiedSellerAll()
    {
        $storeIds = collect(app(StoreService::class)->getVerifiedSellerEligibleStores(countOnly: false, moduleId: config('module.current_module_id'), waitForResult: true))
            ->pluck('id')
            ->filter()
            ->unique()
            ->values();

        if ($storeIds->isEmpty()) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        // `vendor` because toggleVerifiedSeller() dispatches StoreVerifiedBadgeChanged, whose
        // listener pushes to the store's vendor. The single-store route gets a route-bound model,
        // which the lazy-loading guard exempts; a collection is not exempt, so this route threw on
        // every call until the relation was loaded here (D-96).
        app(StoreService::class)->adminFindMany($storeIds->all(), ['vendor'])->each(function ($store) {
            app(StoreConfigService::class)->toggleVerifiedSeller($store, 1);
        });
        
        ApiCache::bustPrefix('verified_seller_eligible_providers_');
        ApiCache::bustPrefix('verified_seller_eligible_stores_');

        Toastr::success(translate('Verified badge given'));

        return back();
    }

    public function store_status(Store $store, Request $request)
    {
        // Item setup, reviews, POS, store-managed delivery and edit-order are the store's own again
        // (2026-10-08) and fall through to the store writes below. Only the website builder is
        // vendor-wide, and it has its own route (website_builder_status()).
        if ($request->menu == 'schedule_order' && ! (bool) app(BusinessSettingService::class)->value('schedule_order')) {
            Toastr::warning(translate('messages.Schedule order disabled warning'));

            return back();
        }

        if ((($request->menu == 'delivery' && $store->take_away == 0) || ($request->menu == 'take_away' && $store->delivery == 0)) && $request->status == 0) {
            Toastr::warning(translate('messages.Can not disable both take away and delivery'));

            return back();
        }

        if ((($request->menu == 'veg' && $store->non_veg == 0) || ($request->menu == 'non_veg' && $store->veg == 0)) && $request->status == 0) {
            Toastr::warning(translate('messages.Veg non veg disable warning'));

            return back();
        }
        if ($request->menu == 'self_delivery_system' && $request->status == '0') {
            $store['free_delivery'] = 0;
        }

        if (in_array($request->menu, ['halal_tag_status', 'can_edit_order', 'repeat_order', 'can_edit_booking', 'manage_service_setup', 'show_reviews_provider_panel', 'service_booking_status', 'choose_service_location', 'serviceman_permission'])) {
            app(StoreConfigService::class)->setFlag($store->id, $request->menu, $request->status);
            Toastr::success(translate('messages.Store settings updated'));

            return back();
        }

        if (!$request->menu || !Schema::hasColumn($store->getTable(), $request->menu)) {
            Toastr::error(translate('messages.Invalid store setting'));

            return back();
        }

        $store[$request->menu] = $request->status;
        $store->save();
        Toastr::success(translate('messages.Vendor settings updated'));

        return back();
    }

    public function website_builder_status(Store $store, Request $request)
    {
        // This store's own switch (settled 2026-10-19); the vendor's common switch is on the vendor's
        // own settings and still sets every store.
        app(StoreConfigService::class)->setWebsiteBuilderStatus($store, (int) $request->status);
        ApiCache::bust('store');
        Toastr::success(translate('messages.Vendor settings updated'));

        return back();
    }

    public function discountSetup(Store $store, Request $request)
    {
        $message = $store->discount ? translate('Updated successfully') : translate('Added successfully');
        $store->discount()->updateOrinsert(
            [
                'store_id' => $store->id,
            ],
            [
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'start_time' => $request->start_time,
                'end_time' => $request->end_time,
                'min_purchase' => $request->min_purchase != null ? $request->min_purchase : 0,
                'max_discount' => $request->max_discount != null ? $request->max_discount : 0,
                'discount' => $request->discount_type == 'amount' ? $request->discount : $request['discount'],
                'discount_type' => 'percent',
            ]
        );

        // updateOrinsert() above is a raw query-builder upsert -- it never touches an Eloquent
        // Discount instance, so Discount's own InvalidatesCacheTrait boot hook never fires for
        // this, the only place a store-wide discount is actually written. Without this, every
        // cache tagged 'store' (api.items_popular, api.service_popular, api.stores_top_offer,
        // etc.) keeps serving whatever discount state was true when it was first cached, for up
        // to its full TTL, regardless of what the vendor just changed.
        ApiCache::bust('store');

        return response()->json(['message' => $message], 200);
    }

    public function updateStoreSettings(Store $store, Request $request)
    {
        if ($request?->tab == 'business_plan') {
            $store->comission = $request->comission_status ? $request->comission : null;
            $store->save();
            Toastr::success(translate('messages.Commission updated'));

            return back();
        }
        // The delivery times carry `numeric` so min/max/gt compare the NUMBER. Without it they
        // sized the string instead, which capped the pair at two characters -- 120 was refused as
        // "not greater than 2 characters" -- while letting -5 through, since that is two
        // characters too. A minimum order of 0 is the store saying it has no minimum.
        $request->validate([
            'minimum_order' => 'required|numeric|min:0',
            'minimum_delivery_time' => 'required|numeric|min:1|max:999',
            'maximum_delivery_time' => 'required|numeric|min:1|max:999|gt:minimum_delivery_time',
        ]);

        $store->minimum_order = $request->minimum_order;
        $store->order_place_to_schedule_interval = $request->order_place_to_schedule_interval;
        $store->delivery_time = $request->minimum_delivery_time.'-'.$request->maximum_delivery_time.' '.$request->delivery_time_type;
        $store->veg = (bool) ($request->veg_non_veg == 'veg' || $request->veg_non_veg == 'both');
        $store->non_veg = (bool) ($request->veg_non_veg == 'non_veg' || $request->veg_non_veg == 'both');

        $store->save();
        Toastr::success(translate('messages.Store settings updated'));

        return back();
    }

    public function updateStoreMetaData(Store $store, Request $request)
    {
        // Rental providers' SEO tab follows the vehicle SEO rules (QA DB-AP-036).
        $isRental = $store->module?->module_type === 'rental';
        if ($isRental) {
            $request->validate(\Modules\Rental\Support\VehicleFormInput::metaRules());
        }

        app(StoreService::class)->saveAdminMetaData($store, $request);

        Toastr::success(translate('messages.Meta data updated'));

        return back();
    }

    public function update_application(Request $request)
    {
        $this->updateVendorApplication($request);
        Toastr::success(translate('Updated successfully'));

        return redirect(route('admin.store.pending-requests'));
    }


    /**
     * Approve or deny one STORE's application. The vendor account has its own approval; the
     * service also settles a still-pending vendor whose only store this is (applications made
     * before the two were separate).
     */
    private function updateVendorApplication($request)
    {
        $store = app(StoreService::class)->adminFindOrFail($request->id);
        $approval = app(StoreApprovalService::class);

        $request->status == 1
            ? $approval->approve($store)
            : $approval->deny($store, $request->rejection_note);

        return true;
    }



    public function cleardiscount(Store $store)
    {
        $store->discount->delete();
        Toastr::success(translate('messages.Store discount cleared'));

        return back();
    }

    public function withdraw(Request $request)
    {
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];
        // The status used to live in one session key, `withdraw_status_filter`,
        // shared by all three withdraw queues — so filtering the vendor list to
        // "denied" silently filtered the delivery man and rider lists too, and
        // the URL never said which view you were looking at. It is a query
        // parameter now, like every other list screen.
        $status = $request->query('status', 'all');

        // `.stores.storage` because the list now shows each store's logo, and
        // `logo_full_url` reads the `storage` relation — without it that is one
        // extra query per row.
        $withdraw_req = app(WithdrawRequestService::class)
            ->adminVendorQuery(['vendor.stores.storage', 'vendor.wallet', 'method', 'disbursementMethod'], $status, $key)
            ->latest()
            ->paginate(config('default_pagination'))
            ->appends($request->except('page'));

        if (! app(AdminService::class)->canManageModule('withdraw_list')) {
            return view('admin-views.wallet.withdraw-dashboard');
        }

        return view('admin-views.wallet.withdraw', [
            'withdraw_req' => $withdraw_req,
            'status' => $status,
            'summary' => $this->withdrawSummary(),
        ]);
    }

    /**
     * Request counts and money per `approved` value, for the summary strip and
     * the tab counters. One grouped query rather than a count() per tile, and
     * it deliberately ignores the status tab and the search box — those are
     * what the table itself is showing.
     *
     * The base filter matches the list above, so the tiles always
     * agree with what is on screen.
     */
    private function withdrawSummary()
    {
        return app(WithdrawRequestService::class)->adminVendorSummary();
    }

    public function withdraw_export(Request $request)
    {
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];
        // The status used to live in one session key, `withdraw_status_filter`,
        // shared by all three withdraw queues — so filtering the vendor list to
        // "denied" silently filtered the delivery man and rider lists too, and
        // the URL never said which view you were looking at. It is a query
        // parameter now, like every other list screen.
        $status = $request->query('status', 'all');

        // `vendor.stores` because the export blade prints `$wr->vendor->stores[0]->name`; loading
        // only the vendor made every call a 500 (D-97).
        $withdraw_req = app(WithdrawRequestService::class)
            ->adminVendorQuery(['vendor.stores'], $status, $key)
            ->latest()->get();

        $data = [
            'withdraw_requests' => $withdraw_req,
            'search' => $request->search ?? null,
            'request_status' => $status === 'all' ? null : $status,

        ];

        if ($request->type == 'excel') {
            return Excel::download(new StoreWithdrawTransactionExport($data), 'WithdrawRequests.xlsx');
        } elseif ($request->type == 'csv') {
            return Excel::download(new StoreWithdrawTransactionExport($data), 'WithdrawRequests.csv');
        }
    }

    public function getWithdrawDetails(Request $request)
    {
        $withdraw = app(WithdrawRequestService::class)
            ->adminVendorFind(['vendor.stores', 'vendor.wallet', 'method', 'disbursementMethod'], $request->withdraw_id);

        if (! $withdraw) {
            return response()->json(['errors' => [['code' => 'withdraw', 'message' => translate('No data found')]]], 404);
        }

        return response()->json([
            'view' => view('admin-views.wallet.partials._side_view', compact('withdraw'))->render(),
        ]);
    }

    public function withdraw_search(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
        $withdraw_req = app(WithdrawRequestService::class)->adminVendorQuery([], 'all', $key)->get();
        $total = $withdraw_req->count();

        return response()->json([
            'view' => view('admin-views.wallet.partials._table', compact('withdraw_req'))->render(), 'total' => $total,
        ]);
    }

    public function withdraw_view($withdraw_id, $seller_id)
    {
        $wr = app(WithdrawRequestService::class)->adminVendorFind(['vendor.stores', 'vendor.wallet', 'method'], $withdraw_id);

        if (! $wr) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $vendor = $wr->vendor?->stores?->first()?->module_type == 'rental' ? 'Provider' : 'store';

        return view('admin-views.wallet.withdraw-view', compact('wr', 'vendor'));
    }

    public function status_filter(Request $request)
    {
        session()->put('withdraw_status_filter', $request['withdraw_status_filter']);

        return response()->json(session('withdraw_status_filter'));
    }

    public function withdrawStatus(Request $request, $id)
    {
        $request->validate([
            'note' => 'max:200',
        ]);
        $withdraw = app(WithdrawRequestService::class)->adminVendorFindOrFail($id);
        $withdraw->approved = $request->approved;
        $withdraw->transaction_note = $request['note'];

        $wallet = app(StoreWalletService::class)->findForVendor($withdraw->vendor_id);
        if ((string) $wallet->total_earning < (string) ($wallet->total_withdrawn + $wallet->pending_withdraw)) {
            Toastr::error(translate('messages.Blalnce mismatched total earning is too low'));

            return redirect()->route('admin.transactions.store.withdraw_list');
        }

        if ($request->approved == 1) {
            $wallet->increment('total_withdrawn', $withdraw->amount);
            $wallet->decrement('pending_withdraw', $withdraw->amount);
            $withdraw->save();

            rescue(fn () => StoreWithdrawRequestReviewed::dispatch(withdrawRequest: $withdraw, approved: true));

            Toastr::success(translate('messages.Vendor withdraw request approved'));

            return redirect()->route('admin.transactions.store.withdraw_list');
        } elseif ($request->approved == 2) {
            $wallet->decrement('pending_withdraw', $withdraw->amount);
            $withdraw->save();

            rescue(fn () => StoreWithdrawRequestReviewed::dispatch(withdrawRequest: $withdraw, approved: false));

            Toastr::info(translate('messages.Vendor withdraw request denied'));

            return redirect()->route('admin.transactions.store.withdraw_list');
        } else {
            Toastr::error(translate('No data found'));

            return back();
        }
    }

    public function get_addons(Request $request)
    {
        $cat = app(AddonService::class)->adminActiveForStore($request->store_id);

        $selectedIds = array_flip(array_map('strval', (array) $request->data));

        $options = [];
        foreach ($cat as $row) {
            $options[] = '<option value="'.$row->id.'"'
                .(isset($selectedIds[(string) $row->id]) ? ' selected' : '').'>'
                .e($row->name).'</option>';
        }

        return response()->json([
            'options' => implode('', $options),
        ]);
    }

    public function get_store_data(Store $store)
    {
        $store->loadMissing('storage');

        return response()->json($store);
    }

    public function store_filter($id)
    {
        if ($id == 'all') {
            if (session()->has('store_filter')) {
                session()->forget('store_filter');
            }
        } else {
            session()->put('store_filter', app(StoreService::class)->adminFind($id, ['id', 'name']));
        }

        return back();
    }

    public function get_account_data(Store $store)
    {
        $store->loadMissing('vendor.wallet');

        $wallet = $store->vendor->wallet;
        $cash_in_hand = 0;
        $balance = 0;

        if ($wallet) {
            $cash_in_hand = $wallet->collected_cash;
            $balance = $wallet->total_earning;
        }

        return response()->json(['cash_in_hand' => $cash_in_hand, 'earning_balance' => $balance], 200);

    }

    public function bulk_import_index()
    {
        return view('admin-views.vendor.bulk-import', [
            'summary' => app(StoreBulkImportService::class)->panelBulkSummary(),
        ]);
    }

    public function bulk_import_data(Request $request)
    {
        $request->validate([
            'products_file' => 'required|max:'.(MAX_FILE_SIZE * 1024),
        ]);

        try {
            $collections = (new FastExcel)->import($request->file('products_file'));
        } catch (\Exception $exception) {
            Toastr::error(translate('messages.You have uploaded a wrong format file'));

            return back();
        }

        $isImport = $request->button == 'import';
        $sheets = app(StoreBulkImportService::class);

        if ($duplicate = $sheets->panelBulkDuplicateError($collections, $isImport)) {
            Toastr::error($duplicate);

            return back();
        }

        $result = $isImport
            ? $sheets->panelBulkInsert($collections)
            : $sheets->panelBulkUpdate($collections);

        if ($result['error']) {
            Toastr::error($result['error']);

            return back();
        }

        Toastr::success(translate('messages.Store imported successfully'));

        return back();
    }

    public function bulk_export_index()
    {
        return view('admin-views.vendor.bulk-export', [
            'summary' => app(StoreBulkImportService::class)->panelBulkSummary(),
        ]);
    }

    /**
     * Vendors that own a store in the module being worked in — the same set the
     * bulk export writes out, so the id and date bounds on the form match it.
     */

    public function bulk_export_data(Request $request)
    {
        $request->validate([
            'type' => 'required',
            'start_id' => 'required_if:type,id_wise',
            'end_id' => 'required_if:type,id_wise',
            'from_date' => 'required_if:type,date_wise',
            'to_date' => 'required_if:type,date_wise',
        ]);
        $rows = app(StoreBulkImportService::class)->panelBulkExportRows(
            $request->only(['type', 'start_id', 'end_id', 'from_date', 'to_date'])
        );

        if ($rows === null) {
            Toastr::error(translate('Please provide valid ID range'));

            return back();
        }

        return (new FastExcel($rows))->download('Stores.xlsx');
    }

    public function add_schedule(AdminStoreScheduleRequest $request)
    {
        // A store on the vendor's common hours edits them, for every store that follows them;
        // one with its own hours edits only its own (multi-store plan, decision #21).
        $store = app(StoreService::class)->adminFindWithVendorOrFail($request->store_id);
        if ($error = app(VendorSettingsService::class)->addStoreSlot($store, (int) $request->day, $request->start_time, $request->end_time)) {
            return response()->json(['errors' => [['code' => 'time', 'message' => $error]]]);
        }
        $store->load('schedules');

        return response()->json(['view' => $this->scheduleHtml($store)]);
    }

    public function remove_schedule($store_schedule)
    {
        $store = app(StoreScheduleService::class)->adminFind($store_schedule)?->store;
        if (! $store || ! app(VendorSettingsService::class)->removeStoreSlot($store, (int) $store_schedule)) {
            return response()->json([], 404);
        }
        $store->load('schedules');

        return response()->json(['view' => $this->scheduleHtml($store)]);
    }

    /**
     * The store's week after a change. A rental provider's settings tab lays its hours out
     * differently, so it gets its own list back; every other store the vendor settings' week.
     */
    private function scheduleHtml(Store $store): string
    {
        if ($store->module_type === 'rental' && addon_published_status('Rental')) {
            return view('rental::admin.provider.details.partials._schedule', compact('store'))->render();
        }

        return view('admin-views.vendor-management.partials._schedule', [
            'slots' => $store->schedules->sortBy('opening_time'),
            'removeRoute' => 'admin.store.remove-schedule',
            'removeParam' => 'store_schedule',
            'addable' => true,
        ])->render();
    }

    /** Switch a store between the vendor's common hours (1) and its own (0). */
    public function scheduleSource(Store $store, int $follows)
    {
        if (! app(VendorSettingsService::class)->setStoreFollows($store, (bool) $follows)) {
            Toastr::warning(translate('messages.The vendor does not allow store-specific hours'));

            return back();
        }

        Toastr::success(translate('messages.Opening hours updated'));

        return back();
    }

    public function featured(Request $request)
    {
        $store = app(StoreService::class)->adminFindOrFail($request->store);
        $store->featured = $request->status;
        $store->save();
        Toastr::success(translate('messages.Store featured status updated'));

        return back();
    }

    public function conversation_list(Request $request)
    {

        // The page passes the store id (in a field named vendor_id), which this used to read as a
        // vendor id; it is the store's chat identity's list now (decision #27).
        $user = app(UserInfoService::class)->adminFindByStore($request->user_id);
        $key = $request->query('key') != null ? explode(' ', $request->input('key')) : [];

        $conversations = app(ConversationService::class)
            ->adminStoreThreadQuery($user?->id ?? 0, $key)
            ->paginate(8);

        $view = view('admin-views.vendor.view.partials._conversation_list', compact('conversations'))->render();

        return response()->json(['html' => $view]);
    }

    public function conversation_view($conversation_id, $user_id)
    {
        $convs = app(MessageService::class)->adminThreadMessages($conversation_id);
        $conversation = app(ConversationService::class)->adminFind($conversation_id);
        $user = app(UserInfoService::class)->adminFind($user_id);

        if (! $conversation || ! $user) {
            return response()->json(['errors' => [['code' => 'conversation', 'message' => translate('No data found')]]], 404);
        }

        $receiver = app(UserInfoService::class)->adminFind($conversation->receiver_id);

        return response()->json([
            'view' => view('admin-views.vendor.view.partials._conversations', compact('convs', 'user', 'receiver'))->render(),
        ]);
    }

    public function cash_export(Request $request, $type, $store_id)
    {
        $store = app(StoreService::class)->adminFindWithVendor($store_id);
        // Cash collection rows are written with the vendor id as from_id (helpers.php), not the store id.
        $account = app(AccountTransactionService::class)->adminStoreCollectedQuery($store->vendor_id)->get();
        $data = [
            'data' => $account,
            'search' => $request['search'] ?? null,
            'is_provider' => $request['provider_id'] ?? null,
        ];
        if ($type == 'csv') {
            return Excel::download(new StoreCashTransactionExport($data), 'CashTransaction.csv');
        }

        return Excel::download(new StoreCashTransactionExport($data), 'CashTransaction.xlsx');
    }

    public function order_export(Request $request, $type, $store_id)
    {
        $store = app(StoreService::class)->adminFindWithVendor($store_id);

        if ($request['provider_id']) {
            $fileName = 'Trip';
            // provider_id holds the rental store's id (TripLogicTrait), not the vendor's.
            $account = app(StoreService::class)->tripTransactionsOf($store);
        } else {
            $fileName = 'Order';
            $account = app(OrderTransactionService::class)->query()->where('vendor_id', $store->vendor->id)->latest()->get();
        }

        $data = [
            'data' => $account,
            'search' => $request['search'] ?? null,
            'is_provider' => $request['provider_id'] ?? null,
        ];

        if ($type == 'csv') {
            return Excel::download(new StoreOrderTransactionExport($data), $fileName.'Transaction.csv');
        }

        return Excel::download(new StoreOrderTransactionExport($data), $fileName.'Transaction.xlsx');
    }

    public function withdraw_trans_export(Request $request, $type, $store_id)
    {
        $store = app(StoreService::class)->adminFindWithVendor($store_id);
        $account = app(WithdrawRequestService::class)->adminVendorRequestsFor($store->vendor->id)->get();

        $data = [
            'data' => $account,
            'search' => $request['search'] ?? null,
            'is_provider' => $request['provider_id'] ?? null,
        ];
        if ($type == 'csv') {
            return Excel::download(new StoreWiseWithdrawTransactionExport($data), 'WithdrawTransaction.csv');
        }

        return Excel::download(new StoreWiseWithdrawTransactionExport($data), 'WithdrawTransaction.xlsx');

    }

    public function store_wise_reviwe_export(Request $request)
    {
        $store = app(StoreService::class)->adminFind($request->id);

        if (!$store) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $reviews = $store->storeReviews()->with([
            'item' => fn ($query) => $query->withoutGlobalScope(StoreScope::class),
            'customer',
        ])->latest()->get();
        $store_reviews = app(\App\Services\Store\StoreService::class)->calculateRating($store['rating']);
        $data = [
            'store_name' => $store->name,
            'store_id' => $store->id,
            'rating' => $store_reviews['rating'],
            'total_reviews' => $store_reviews['total'],
            'data' => $reviews,
            'is_pharmacy' => $store->module_type === 'pharmacy',
        ];
        if ($request->type == 'csv') {
            return Excel::download(new StoreWiseItemReviewExport($data), 'StoreWiseItemReview.csv');
        }

        return Excel::download(new StoreWiseItemReviewExport($data), 'StoreWiseItemReview.xlsx');
    }

    public function recommended_store()
    {
        $key = explode(' ', request()->search ?? '');
        $stores = app(StoreService::class)
            ->adminRecommendedListQuery(Config::get('module.current_module_id'), request()->search, $key)
            ->paginate(config('default_pagination'));

        $shuffle_recommended_store = app(DataSettingService::class)
            ->findValueByKeyAndType('shuffle_recommended_store', Config::get('module.current_module_id'));

        return view('admin-views.vendor.recommended_store_list', compact('stores', 'shuffle_recommended_store'));
    }

    public function recommended_store_add(Request $request)
    {
        $request->validate([
            'selected_store_ids' => 'required',
        ], [
            'selected_store_ids.required' => translate('Please select a store'),
        ]);
        $ids = explode(',', $request['selected_store_ids']);
        $ids = array_unique($ids);

        foreach ($ids as $id) {
            app(StoreConfigService::class)->setRecommendedFlags($id, [
                'is_recommended' => 1,
                'is_recommended_deleted' => 0,
            ]);
        }
        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function recommended_store_remove($id)
    {
        app(StoreConfigService::class)->setRecommendedFlags($id, [
            'is_recommended_deleted' => 1,
        ]);
        Toastr::success(translate('messages.Store is removed from the recommended list'));

        return back();
    }

    public function recommended_store_status($id, $status)
    {
        app(StoreConfigService::class)->setRecommendedFlags($id, [
            'is_recommended' => $status,
        ]);
        Toastr::success(translate('messages.Store recommendation status updated'));

        return back();
    }

    public function get_all_stores(Request $request)
    {
        $stores = app(StoreService::class)
            ->adminRecommendedCandidates(Config::get('module.current_module_id'), $request['name'], $request->boolean('exclude_recommended'))
            ->map(function ($stores) {
                $stores->ratings = app(StoreService::class)->calculateRating($stores['rating']);
                unset($stores['rating']);

                return $stores;
            });

        return response()->json([
            'result' => view('admin-views.vendor.partials._search_store', compact('stores'))->render(),
        ]);
    }

    public function selected_stores(Request $request)
    {
        $id = $request->id ?? [];
        $id = array_unique($id);

        $stores = app(StoreService::class)->adminRecommendedSelected($id, Config::get('module.current_module_id'))
            ->map(function ($stores) {
                $stores->ratings = app(StoreService::class)->calculateRating($stores['rating']);
                unset($stores['rating']);

                return $stores;
            });

        return response()->json([
            'result' => view('admin-views.vendor.partials._selected_store', compact('stores'))->render(),
        ]);
    }

    public function shuffle_recommended_store($status)
    {
        $data = app(DataSettingService::class)->rowForWrite(Config::get('module.current_module_id'), 'shuffle_recommended_store');
        $data->value = $status == 1 ? 0 : 1;
        $data->save();

        Toastr::success(translate('messages.Store shuffle status updated'));

        return back();
    }

    public function get_store_ratings(Request $request)
    {

        $data = ['review' => 4.7, 'rating' => 2];

        if (! $request->store_id) {
            return response()->json($data);
        }

        $store = app(StoreService::class)->adminFind($request->store_id);
        if (! $store) {
            return response()->json($data);
        }
        $review = (int) $store->reviews_comments()->count();
        $rating = (float) ($store->storeReviews()->avg('reviews.rating') ?? 0);

        $data = ['review' => round($review,1), 'rating' => round($rating,1)];

        return response()->json($data);
    }

    private function vendorViewSettings($store)
    {
            if ($store->module->module_type == 'ecommerce' && ! app(StoreScheduleService::class)->existsForStore($store->id)) {
                app(StoreService::class)->createSchedule($store->id);
            }
            $admin_website_builder_status = app(BusinessSettingService::class)->value('admin_website_builder_status');
            $toggle_veg_non_veg = BusinessRules::vegNonVegEnabled();
            $switches = $this->storeSettingSwitches($store);
            $deliveryTime = $this->deliveryTimeParts((string) $store->delivery_time);
            $moduleConfig = config('module.'.$store->module->module_type);
            // A store follows its vendor's common hours unless the vendor allows store-specific
            // hours and this store keeps its own (multi-store plan, decision #21).
            $vendorAllowsOwnHours = $store->vendor ? (bool) app(VendorSettingsService::class)->configFor($store->vendor)->store_specific_hours : false;
            $followsVendor = ! $vendorAllowsOwnHours || $store->follows_vendor_schedule;

            return view('admin-views.vendor.view.settings', compact('store', 'admin_website_builder_status', 'toggle_veg_non_veg',
                'switches', 'deliveryTime', 'moduleConfig', 'vendorAllowsOwnHours', 'followsVendor'));
        }

    /**
     * The store's on/off settings, in the order the page shows them: id (the toggle-settings
     * menu key), label, hint and whether it is on. Each one only while the platform offers it.
     */
    private function storeSettingSwitches(Store $store): array
    {
        $settings = app(BusinessSettingService::class);
        $type = $store->module->module_type;
        $switch = fn (string $id, string $label, string $hint, mixed $on) => compact('id', 'label', 'hint') + ['on' => (bool) $on];

        return array_values(array_filter([
            $switch('item_section', translate('messages.Item setup'), translate('When enabled, the store owner can manage items from their panel.'), $store->item_section),
            $settings->value('review_section') ? $switch('reviews_section', translate('messages.Reviews'), translate('When enabled, the store owner sees customer reviews in the panel and app.'), $store->reviews_section) : null,
            $switch('pos_system', translate('messages.POS'), translate('Point of sale in the store panel.'), $store->pos_system),
            $switch('self_delivery_system', translate('messages.Store-managed delivery'), translate('The store delivers with its own delivery men. Turning it off also ends free delivery.'), $store->self_delivery_system),
            $settings->value('can_vendor_edit_order') ? $switch('can_edit_order', translate('messages.Can edit order'), translate('The store may change the items and amounts of an order after it is placed.'), $store->storeConfig?->can_edit_order) : null,
            $settings->value('schedule_order') ? $switch('schedule_order', translate('messages.Scheduled order'), translate('When enabled, store owner can take scheduled orders from customers.'), $store->schedule_order) : null,
            $settings->value('home_delivery_status') ? $switch('delivery', translate('Home delivery'), translate('When enabled, customers can make home delivery orders from this store.'), $store->delivery) : null,
            $settings->value('takeaway_status') ? $switch('take_away', translate('messages.takeaway'), translate('When enabled, customers can place takeaway orders from this store.'), $store->take_away) : null,
            in_array($type, ['grocery', 'food'], true) ? $switch('halal_tag_status', translate('Halal tag status'), translate('If enabled, customers can see halal tag on product'), $store->storeConfig?->halal_tag_status == 1) : null,
            $type === 'pharmacy' && $settings->value('prescription_order_status', false) ? $switch('prescription_order', translate('messages.prescription_order'), translate('When enabled, customers can place prescription-based orders at this store.'), $store->prescription_order) : null,
            $type === 'pharmacy' && $settings->value('repeat_order_status') ? $switch('repeat_order', translate('messages.Repeat Order'), translate('When enabled, customers can place weekly, monthly or custom repeat orders at this store.'), $store->storeConfig?->repeat_order ?? 1) : null,
        ]));
    }

    /** "10-20 min" as its three form fields; a malformed value leaves the fields empty. */
    private function deliveryTimeParts(string $deliveryTime): array
    {
        [$min, $rest] = array_pad(explode('-', $deliveryTime, 2), 2, '');
        [$max, $unit] = array_pad(explode(' ', trim($rest), 2), 2, '');

        return ['min' => trim($min), 'max' => $max, 'unit' => $unit];
    }

    private function vendorViewOrder($filter, $key, $store)
    {
            $orders = app(OrderService::class)->ordersForStoreTab($store, $key, $filter);

            return view('admin-views.vendor.view.order', compact('store', 'orders'));
        }

    private function vendorViewItem($sub_tab, $key, $store)
    {
            if ($store->module?->module_type === 'pharmacy') {
                return redirect()->route('admin.item.list', ['module_id' => $store->module_id, 'store_id' => $store->id]);
            }

            $taxData = app(SystemTaxSetupService::class)->getTaxSystemType(getTaxVatList: false);
            $productWiseTax = $taxData['productWiseTax'];

            if ($sub_tab == 'pending-items' || $sub_tab == 'rejected-items') {

                $foods = app(TempProductService::class)->pendingFoodsForStoreTab($productWiseTax, $store, $key, $sub_tab);
            } else {

                $foods = app(ItemService::class)->foodsForStoreTab($productWiseTax, $store, $key, $sub_tab);
            }

            return view('admin-views.vendor.view.product', compact('store', 'foods', 'sub_tab', 'productWiseTax'));
        }

    private function vendorViewReviews($sub_tab, $store)
    {
            $ratings = $store->rating ?: [0, 0, 0, 0, 0];
            $storeRating = app(StoreService::class)->calculateRating($ratings);
            $user_rating = $storeRating['rating'];
            $total_reviews = $storeRating['total'];
            [$five, $four, $three, $two, $one] = $ratings;
            $total_rating = ($one + $two + $three + $four + $five) ?: 1;

            $reviews = $store->storeReviews()
                ->with([
                    'item' => fn ($query) => $query->withoutGlobalScope(StoreScope::class)->withStorage(),
                    'customer',
                ])
                ->latest()->paginate(25);

            return view('admin-views.vendor.view.review', compact('store', 'sub_tab', 'reviews',
                'user_rating', 'total_reviews', 'five', 'four', 'three', 'two', 'one', 'total_rating'));
        }

    private function vendorViewReels(Request $request, $store)
    {
            if (!$this->canAccessStoreReelsTab($store)) {
                Toastr::error(translate('messages.Unknown tab'));

                return back();
            }

            $filteredQuery = $this->getStoreReelsFilteredQuery($request, $store->id);
            $reels = $this->applyStoreReelSorting(clone $filteredQuery, $request)
                ->paginate(config('default_pagination'))
                ->appends($request->query());

            // Every reel here belongs to the store being viewed — hand it the instance we
            // already have rather than letting the view resolve a second one.
            $reels->getCollection()->each(fn ($reel) => $reel->setRelation('store', $store));

            // Unfiltered, the paginator has already counted every reel for this store.
            $unfilteredReelCount = $this->storeReelsAreFiltered
                ? $filteredQuery->getModel()->newQuery()->where('store_id', $store->id)->count()
                : $reels->total();

            $overview = $this->getStoreReelsOverview($store->id, $unfilteredReelCount);
            $filterCount = $this->getStoreReelFilterCount($request);

            return view('reelsmodule::admin.vendor-view.reels', compact('store', 'reels', 'overview', 'filterCount'));

        }

    private function vendorViewConversations($sub_tab, $store)
    {
            // toBase() keeps this to the id: hydrating a UserInfo would repeat the storage
            // read the conversation list below already performs for the same row.
            // This store's chat identity — not every store of the vendor (multi-store plan, decision #27).
            $userInfoId = app(UserInfoService::class)->adminIdForStore($store->id);
            if ($userInfoId) {
                // UserInfo appends image_full_url, which resolves through the user or
                // delivery_man the row points at. The list always renders the non-vendor
                // side, so those two are what it reads — eager-load them rather than
                // lazy loading one per conversation.
                $conversations = app(ConversationService::class)->pageForUserInfo($userInfoId);
            } else {
                $conversations = [];
            }

            return view('admin-views.vendor.view.conversations', compact('store', 'sub_tab', 'conversations'));
        }

    private function vendorViewDisbursements($key, $store)
    {
            $disbursements = app(DisbursementDetailService::class)
                ->adminVendorHistoryQuery($store->vendor_id, request()->search, $key)
                ->latest()->paginate(config('default_pagination'));

            return view('admin-views.vendor.view.disbursement', compact('store', 'disbursements'));
        }

    private function vendorViewBusinessPlan($store)
    {

            $store->loadMissing([
                'store_sub_update_application.package', 'vendor', 'store_sub_update_application.last_transcations', 'module:id,module_type',
            ])->loadCount('items');
            if ($store->module_type == 'rental') {
                $store->loadCount('vehicles as items_count');
            } elseif ($store->module_type == 'service') {
                $store->loadCount('services as items_count');
            }
            $packages = app(SubscriptionPackageService::class)->getActiveForStore($store);
            $admin_commission = app(BusinessSettingService::class)->value('admin_commission', false);
            $business_name = app(BusinessSettingService::class)->value('business_name', false);
            try {
                $index = $store->store_business_model == 'commission' ? 0 : 1 + array_search($store?->store_sub_update_application?->package_id ?? 1, array_column($packages->toArray(), 'id'));
            } catch (\Throwable $th) {
                $index = 2;
            }

            return view('admin-views.vendor.view.subscription', compact('store', 'packages', 'business_name', 'admin_commission', 'index'));

        }
}
