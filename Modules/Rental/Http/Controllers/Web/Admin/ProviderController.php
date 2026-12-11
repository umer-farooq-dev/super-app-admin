<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;


use App\Models\Item;
use Modules\Rental\Services\Report\ProviderEarningStatisticsService;
use App\Models\Zone;
use App\Models\Order;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\Store\StoreApprovalService;
use App\Models\UserInfo;
use App\Models\StoreWallet;
use App\Models\TempProduct;
use App\Models\Conversation;
use App\Services\Store\StoreService;
use Modules\Rental\Http\Requests\Admin\ProviderStoreOrUpdateRequest;
use Modules\Rental\Services\Provider\ProviderPanelService;
use App\Services\System\BusinessSettingService;
use App\Services\System\CurrencyService;
use App\Services\Store\StoreConfigService;
use App\Services\Admin\AdminService;
use Modules\Rental\Services\Provider\ProviderBulkService;
use Illuminate\Http\Request;
use App\Models\BusinessSetting;
use App\Models\WithdrawRequest;
use Illuminate\Routing\Controller;
use Modules\Rental\Entities\Trips;
use App\Models\DisbursementDetails;
use App\Models\SubscriptionPackage;
use Illuminate\Contracts\View\View;
use Brian2694\Toastr\Facades\Toastr;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Entities\Vehicle;
use Rap2hpoutre\FastExcel\FastExcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Facades\Config;
use Modules\Rental\Entities\VehicleDriver;
use Modules\Rental\Entities\VehicleReview;
use Illuminate\Contracts\Support\Renderable;
use Modules\Rental\Entities\TripTransaction;
use Modules\Rental\Exports\VehicleReviewExport;
use Illuminate\Contracts\Foundation\Application;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Events\Store\StoreRegistered;
use App\Events\Store\StoreStatusChanged;
use App\Support\Storage\FileStorage;
use Modules\Rental\Http\Requests\Admin\RentalProviderOptionsRequest;
use Modules\Rental\Services\RentalProviderSettingsService;

class ProviderController extends Controller
{
    private BusinessSetting $businessSetting;
    private Zone $zone;
    private Vendor $vendor;
    private Store $store;
    private VehicleDriver $vehicleDriver;
    private Vehicle $vehicle;
    private SubscriptionPackage $subscriptionPackage;
    private Order $order;
    private StoreWallet $storeWallet;
    private TempProduct $tempProduct;
    private Item $item;
    private UserInfo $userInfo;
    private Conversation $conversation;
    private DisbursementDetails $disbursementDetails;
    private Trips $trips;
    private VehicleReview $vehicleReview;
    private TripTransaction $tripTransaction;
    private WithdrawRequest $withdrawRequest;

    /**
     * @param BusinessSetting $businessSetting
     * @param StoreWallet $storeWallet
     * @param Item $item
     * @param DisbursementDetails $disbursementDetails
     * @param Conversation $conversation
     * @param UserInfo $userInfo
     * @param TempProduct $tempProduct
     * @param Zone $zone
     * @param Order $order
     * @param Vendor $vendor
     * @param Store $store
     * @param SubscriptionPackage $subscriptionPackage
     * @param VehicleDriver $vehicleDriver
     * @param Vehicle $vehicle
     * @param Trips $trips
     * @param VehicleReview $vehicleReview
     * @param TripTransaction $tripTransaction
     * @param WithdrawRequest $withdrawRequest
     */
    public function __construct(BusinessSetting $businessSetting, StoreWallet $storeWallet, Item $item, DisbursementDetails $disbursementDetails, Conversation $conversation, UserInfo $userInfo, TempProduct $tempProduct, Zone $zone, Order $order, Vendor $vendor, Store $store, SubscriptionPackage $subscriptionPackage, VehicleDriver $vehicleDriver, Vehicle $vehicle, Trips $trips,  VehicleReview $vehicleReview,  TripTransaction $tripTransaction, WithdrawRequest $withdrawRequest)
    {
        $this->businessSetting = $businessSetting;
        $this->zone = $zone;
        $this->vendor = $vendor;
        $this->store = $store;
        $this->subscriptionPackage = $subscriptionPackage;
        $this->order = $order;
        $this->storeWallet = $storeWallet;
        $this->tempProduct = $tempProduct;
        $this->item = $item;
        $this->userInfo = $userInfo;
        $this->conversation = $conversation;
        $this->disbursementDetails = $disbursementDetails;
        $this->vehicleDriver = $vehicleDriver;
        $this->vehicle = $vehicle;
        $this->trips = $trips;
        $this->vehicleReview = $vehicleReview;
        $this->tripTransaction = $tripTransaction;
        $this->withdrawRequest = $withdrawRequest;
    }

    /**
     * @param Request $request
     * @return Renderable
     */
    public function list(Request $request): Renderable
    {
        $key = explode(' ', $request['search'] ?? '');
        $zone_id = $request->query('zone_id', 'all');
        $type = $request->query('type', 'all');
        // This route is always scoped to the rental module by CurrentModule, so the
        // request's module_id is that same module — filtering on both only produced a
        // repeated module_id predicate on every query below.
        $moduleId = Config::get('module.current_module_id');

        $stores = $this->store->withStorage()->with('vendor','module','zone')->approved()
            ->when(is_numeric($zone_id), function($query)use($zone_id){
                return $query->where('zone_id', $zone_id);
            })
            ->when($request['search'], function($query)use($key,$request){
                return $query->where(function($query)use($key){
                    $query->orWhereHas('vendor',function ($q) use ($key) {
                        $q->where(function($q)use($key){
                            foreach ($key as $value) {
                                $q->orWhere('f_name', 'like', "%{$value}%")
                                    ->orWhere('l_name', 'like', "%{$value}%")
                                    ->orWhere('email', 'like', "%{$value}%")
                                    ->orWhere('phone', 'like', "%{$value}%");
                            }
                        });
                    })->orWhere(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('name', 'like', "%{$value}%")
                                ->orWhere('email', 'like', "%{$value}%")
                                ->orWhere('phone', 'like', "%{$value}%");
                        }
                    });
                })->orderByRaw("FIELD(name, ?) DESC", [$request->search]);
            })
            ->module($moduleId)
            ->type($type)
            ->withCount([
                'vehicles',
                'trips',
                'trips as trips_completed_count' => fn ($q) => $q->completed(),
                'trips as trips_ongoing_count' => fn ($q) => $q->ongoing(),
                'trips as trips_canceled_count' => fn ($q) => $q->canceled(),
            ])
            ->latest()->paginate(config('default_pagination'));

        $providerStats = $this->providerStats($moduleId);

        $transactionTotals = $this->tripTransaction->where('module_id', $moduleId)->toBase()->selectRaw("
            count(*) as total_rows,
            sum(case when status is null then admin_commission else 0 end) as commission_earned
        ")->first();
        $totalTransaction = (int) ($transactionTotals->total_rows ?? 0);
        $comissionEarned = (float) ($transactionTotals->commission_earned ?? 0);
        $storeWithdraws = $this->withdrawRequest
            ->wherehas('store', function($query) use ($moduleId) {
                $query->where('module_id', $moduleId);
            })
            ->where(['approved'=>1])
            ->sum('amount');

        $zone = is_numeric($zone_id) ? $this->zone->findOrFail($zone_id) : null;

        return view('rental::admin.provider.list', compact('stores', 'zone', 'type', 'totalTransaction', 'comissionEarned', 'storeWithdraws', 'providerStats'));
    }

    /**
     * The four cards above the list count the same module-wide provider rows with different
     * predicates, so resolve them in one pass instead of a count per card. select([]) drops
     * the advertisements-exists column the Store global scope adds, which an aggregate query
     * has no business selecting.
     */
    private function providerStats(int|string|null $moduleId): array
    {
        $row = $this->store
            ->approved()
            ->where('module_id', $moduleId)
            ->toBase()
            ->select([])
            ->selectRaw(
                'COUNT(*) as total, SUM(status = 1) as active, SUM(status = 0) as inactive, SUM(created_at >= ?) as recent',
                [now()->subDays(30)->toDateTimeString()]
            )
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'active' => (int) ($row->active ?? 0),
            'inactive' => (int) ($row->inactive ?? 0),
            'recent' => (int) ($row->recent ?? 0),
        ];
    }

    /**
     * @param Request $request
     * @param $store_id
     * @param null $tab
     * @param string $sub_tab
     * @return Application|Factory|View|RedirectResponse
     */
    public function details(Request $request, $store_id, $tab=null, $sub_tab='cash'): Application|Factory|View|RedirectResponse
    {
        $filter= $request?->filter;
        $key = explode(' ', request()->search ?? '');

        $store = $this->detailsStore($tab, $store_id);
        $wallet = $this->walletOrCreate($store);
        $language = getWebConfig('language') ?? [];

        if($tab == 'settings')
        {
            return $this->rentalDetailsSettings($store);
        }
        else if ($tab == 'driver'){
            return $this->rentalDetailsDriver($store_id, $key, $store);
        }
        else if ($tab == 'vehicle'){
            return $this->rentalDetailsVehicle($store_id, $key, $store);
        }
        else if($tab == 'order')
        {
            return $this->rentalDetailsOrder($key, $store);
        }
        else if($tab == 'discount')
        {
            return $this->rentalDetailsDiscount($store);
        }
        else if($tab == 'transaction')
        {
            return $this->rentalDetailsTransaction($store, $sub_tab);
        }

        else if($tab == 'reviews')
        {
            return $this->rentalDetailsReviews($sub_tab, $store);
        } else if ($tab == 'conversations') {
            return $this->rentalDetailsConversations($sub_tab, $store);
        } else if ($tab == 'meta-data') {
            return view('rental::admin.provider.details.meta-data', compact('store', 'sub_tab'));

        } else if ($tab == 'disbursements') {
            return $this->rentalDetailsDisbursements($key, $store);
        } else if ($tab == 'business_plan') {
            return $this->rentalDetailsBusinessPlan($store);
        }

        // getPickupZones() is a plain query method, not a cached relation — the view reads it
        // in three places, so resolve it once here.
        $pickupZones = $store->getPickupZones();
        $business_overview = app(ProviderEarningStatisticsService::class)->overviewFormatted($store->id);

        return view('rental::admin.provider.details.overview', compact('store', 'wallet', 'language', 'pickupZones', 'business_overview'));
    }


    private function detailsStore($tab, $store_id)
    {
        // The meta-data tab needs the untranslated row; fetching it here instead of
        // re-querying inside that branch keeps the store to a single hydration.
        return $this->store
            ->when($tab == 'meta-data', function ($query) {
                $query->withoutGlobalScope('translate')->with('translations');
            })
            ->when($tab == 'discount', function ($query) {
                $query->with('discount');
            })
            ->when($tab == 'settings', function ($query) {
                $query->with('schedules');
            })
            ->withStorage()
            ->with(['vendor.storage', 'vendor.wallet', 'zone', 'module.storage', 'store_sub'])
            ->findOrFail($store_id);
    }

    private function walletOrCreate($store)
    {
        $wallet = $store->vendor->wallet;

        if(!$wallet)
        {
            $wallet = $this->storeWallet;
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

    private function rentalDetailsTransaction($store, $sub_tab): View|Factory|RedirectResponse|Application
    {
        if (!app(AdminService::class)->canManageModule('sales_report')){
            Toastr::error(translate('messages.Access denied'));
            return back();
        }
        $vendorId = $store->vendor->id;
        $transactionQueries = [
            'cash' => app(ProviderPanelService::class)->cashCollectedQuery($vendorId),
            'digital' => $this->tripTransaction->where('vendor_id', $vendorId)->latest(),
            'withdraw' => $this->withdrawRequest->where('vendor_id', $vendorId),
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

        return view('rental::admin.provider.details.transaction', compact('store', 'sub_tab', 'transactions', 'transactionCounts'));
    }

    /**
     * @return View|Factory|RedirectResponse|Application
     */
    public function create(): View|Factory|RedirectResponse|Application
    {
        if (!$this->isStoreRegistrationEnabled()) {
            Toastr::error(translate('No data found'));
            return back();
        }

        $admin_commission = app(BusinessSettingService::class)->value('admin_commission');
        $business_name = app(BusinessSettingService::class)->value('business_name');
        $packages = $this->subscriptionPackage->where('module_type','rental')->ofStatus(1)->latest()->get();
        $zones = $this->zone->active(1)->latest()->get();
        // The same plan choices the service module's add-provider page offers.
        $settings = app(BusinessSettingService::class);
        $showPackages = (bool) $settings->businessModelFlag('subscription_business_model');
        $showCommission = (bool) $settings->businessModelFlag('commission_business_model') || ! $showPackages;
        $defaultPlan = $showCommission ? 'commission' : (string) $packages->first()?->id;
        // Tab labels and package prices ready to print, so the view calls no helpers.
        $languages = collect($settings->value('language') ?: [])
            ->mapWithKeys(fn ($code) => [$code => (LANGUAGE_NAMES[$code] ?? $code).'('.strtoupper($code).')'])->all();
        $packagePrices = $packages->mapWithKeys(fn ($package) => [$package->id => app(CurrencyService::class)->format($package->price)]);
        $defaultLocation = $settings->value('default_location') ?: null;
        $adminZoneId = auth('admin')->user()?->zone_id;

        return view('rental::admin.provider.create', compact('admin_commission','business_name', 'packages', 'zones',
            'showPackages', 'showCommission', 'defaultPlan', 'languages', 'packagePrices', 'defaultLocation', 'adminZoneId'));
    }


    /**
     * @param Request $request
     * @return View|Factory|RedirectResponse|Application
     */
    public function store(ProviderStoreOrUpdateRequest $request): View|Factory|RedirectResponse|Application
    {
        $vendor = $this->vendor->findOrFail($request->vendor_id);
        $store = $this->createStore($request, $vendor);

        app(ProviderPanelService::class)->syncPanelTranslations($request, $store);

        StoreRegistered::dispatch($vendor, $store->module);

        if(config('module.'.$store->module->module_type)['always_open'])
        {
            app(StoreService::class)->createSchedule($store->id);
        }

        return $this->handleBusinessPlan($request, $store);
    }


    /**
     * @param Request $request
     * @return View|Factory|RedirectResponse|Application
     */
    public function newRequests(Request $request): View|Factory|RedirectResponse|Application
    {
        $zone_id = $request->query('zone_id', 'all');
        $search_by = $request->query('search_by');
        $key = explode(' ', $search_by ?? '');
        $type = $request->query('type', 'all');
        $requestType = $request->query('request_type', 'pending_provider');
        $module_id = $request->query('module_id', 'all');

        $stores = $this->store->withStorage()->with('vendor','module','zone','package')
            // Each provider (store) is approved on its own, not through its vendor's status.
            ->when($requestType === 'pending_provider', fn ($query) => $query->pendingApproval())
            ->when($requestType === 'denied_provider', fn ($query) => $query->deniedApproval())
            ->when(is_numeric($zone_id), function($query)use($zone_id){
                return $query->where('zone_id', $zone_id);
            })
            ->when(is_numeric($module_id), function($query)use($request){
                return $query->module($request->query('module_id'));
            })
            ->when($search_by, function($query)use($key){
                return $query->where(function($query)use($key){
                    $query->orWhereHas('vendor',function ($q) use ($key) {
                        $q->where(function($q)use($key){
                            foreach ($key as $value) {
                                $q->orWhere('f_name', 'like', "%{$value}%")
                                    ->orWhere('l_name', 'like', "%{$value}%")
                                    ->orWhere('email', 'like', "%{$value}%")
                                    ->orWhere('phone', 'like', "%{$value}%");
                            }
                        });
                    })->orWhere(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('name', 'like', "%{$value}%")
                                ->orWhere('email', 'like', "%{$value}%")
                                ->orWhere('phone', 'like', "%{$value}%");
                        }
                    });
                });
            })
            ->module(Config::get('module.current_module_id'))
            ->type($type)->latest()->paginate(config('default_pagination'));
        $zone = app(ProviderPanelService::class)->zoneFromFilter($zone_id);
        return view('rental::admin.provider.new-request', compact('stores', 'zone','type', 'search_by'));
    }

    /**
     * @param Request $request
     * @param $store_id
     * @return Factory|\Illuminate\Foundation\Application|View|Application
     */
    public function newRequestsDetails(Request $request, $store_id): Factory|\Illuminate\Foundation\Application|View|Application
    {
        $store = $this->store->withStorage()->with(['vendor.storage', 'zone', 'module.storage'])->findOrFail($store_id);
        $store->pickupZones = app(ProviderPanelService::class)->pickupZoneNames($store);

        return view('rental::admin.provider.new-request-details', compact('store'));
    }

    /**
     * @param $id
     * @return Factory|\Illuminate\Foundation\Application|View|RedirectResponse|Application
     */
    public function editBasicSetup($id): Factory|\Illuminate\Foundation\Application|View|RedirectResponse|Application
    {
        if(getEnvMode()=='demo' && $id == 2)
        {
            Toastr::warning(translate('messages.You can not edit this provider please add a new provider to edit'));
            return back();
        }

        $zones = $this->zone->active(1)->latest()->get();
        $store = $this->store->withoutGlobalScope('translate')->withStorage()->with(['translations', 'vendor.storage', 'zone', 'module.storage', 'store_sub'])->findOrFail($id);

        return view('rental::admin.provider.edit-basic-setup', compact('store', 'zones'));
    }

    /**
     * @param $id
     * @return Factory|\Illuminate\Foundation\Application|View|RedirectResponse|Application
     */
    public function editBusinessSetup($id): Factory|\Illuminate\Foundation\Application|View|RedirectResponse|Application
    {
        $admin_commission = app(BusinessSettingService::class)->value('admin_commission');
        $business_name = app(BusinessSettingService::class)->value('business_name');
        $packages = $this->subscriptionPackage->ofStatus(1)->where('module_type','rental')->latest()->get();
        $zones = $this->zone->active(1)->latest()->get();
        $store = $this->store->withoutGlobalScope('translate')->with(['translations', 'vendor', 'zone', 'module', 'store_sub', 'package'])->findOrFail($id);


        try {
            $index=  $store->store_business_model == 'commission' ? 0 : 1+ array_search($store?->store_sub_update_application?->package_id??1 ,array_column($packages->toArray() ,'id') );
            $index=  $index > 0 ?  $index :1;
        } catch (\Throwable $th) {
            $index= 1;
        }


        return view('rental::admin.provider.edit-business-setup', compact('store', 'zones', 'business_name', 'admin_commission', 'packages','index'));
    }

    /**
     * @param Request $request
     * @param $id
     * @return Factory|\Illuminate\Foundation\Application|View|RedirectResponse|Application
     */
    public function updateBasicSetup(ProviderStoreOrUpdateRequest $request, $id): Factory|\Illuminate\Foundation\Application|View|RedirectResponse|Application
    {
        // Found, and proved to exist, by the request: a missing provider is reported before
        // anything about the form, which is the order this screen has always answered in.
        $store = $request->provider();

        // The provider only. Editing it used to rewrite the vendor's sign-in — and set the
        // password to a hash of an empty field whenever it was left blank.
        $this->updateStore($request, $store);

        app(ProviderPanelService::class)->syncPanelTranslations($request, $store);

        Toastr::success(translate('Updated successfully'));
        return redirect()->route('admin.rental.provider.edit-business-setup', $id);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function approveOrDeny(Request $request): RedirectResponse
    {
        $store = $this->store->findOrFail($request->id);
        $store->comment = $request->message;
        $store->save();

        // Decides this provider only; a still-pending vendor whose only store it is is settled
        // with it. The service also starts a chosen plan's period — on approval only.
        $approval = app(\App\Services\Store\StoreApprovalService::class);
        $request->status == 1 ? $approval->approve($store) : $approval->deny($store, $request->message);

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    /**
     * @param Request $request
     * @return BinaryFileResponse
     */
    public function exportReview(Request $request): BinaryFileResponse
    {
        $vehicles = $this->vehicleReview->where('provider_id', $request->provider_id)->latest()->get();

        $data = [
            'data' => $vehicles,
            'search' => $request['search'] ?? null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new VehicleReviewExport($data), 'Providers-reviews.csv');
        }
        return Excel::download(new VehicleReviewExport($data), 'Providers-reviews.xlsx');
    }

    /**
     * @return View|\Illuminate\Foundation\Application|Factory|Application
     */
    public function bulkImportIndex(): View|\Illuminate\Foundation\Application|Factory|Application
    {
        return view('rental::admin.provider.bulk-import', [
            'summary' => app(ProviderBulkService::class)->panelBulkSummary(),
        ]);
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function bulkImportData(Request $request): RedirectResponse
    {
        $request->validate([
            'products_file'=>'required|max:'.(MAX_FILE_SIZE * 1024)
        ]);

        try {
            $collections = (new FastExcel)->import($request->file('products_file'));
        } catch (\Exception $exception) {
            Toastr::error(translate('messages.You have uploaded a wrong format file'));
            return back();
        }

        $isImport = $request->button == 'import';
        $providers = app(ProviderBulkService::class);

        if ($duplicate = $providers->panelBulkDuplicateError($collections, $isImport)) {
            Toastr::error($duplicate);
            return back();
        }

        $result = $isImport
            ? $providers->panelBulkInsert($collections)
            : $providers->panelBulkUpdate($collections);

        if ($result['error']) {
            Toastr::error($result['error']);
            return back();
        }

        Toastr::success(translate('messages.provider_imported_successfully') . '. ' . translate('messages.Total') . ': ' . $result['total']);

        return back();
    }

    /**
     * @return View|\Illuminate\Foundation\Application|Factory|Application
     */
    public function bulkExportIndex(): View|\Illuminate\Foundation\Application|Factory|Application
    {
        return view('rental::admin.provider.bulk-export', [
            'summary' => app(ProviderBulkService::class)->panelBulkSummary(),
        ]);
    }


    public function bulkExportData(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse|string
    {
        $request->validate([
            'type'=>'required',
            'start_id'=>'required_if:type,id_wise',
            'end_id'=>'required_if:type,id_wise',
            'from_date'=>'required_if:type,date_wise',
            'to_date'=>'required_if:type,date_wise'
        ]);
        $rows = app(ProviderBulkService::class)->panelBulkExportRows(
            $request->only(['type', 'start_id', 'end_id', 'from_date', 'to_date'])
        );

        return (new FastExcel($rows))->download('Providers.xlsx');
    }

    /**
     * @return bool
     */
    private function isStoreRegistrationEnabled(): bool
    {
        $status = $this->businessSetting->where('key', 'toggle_store_registration')->first();
        return isset($status) && $status->value !== '0';
    }




    /**
     * @param Request $request
     * @param Vendor $vendor
     * @return mixed
     */
    private function createStore(Request $request, Vendor $vendor): mixed
    {
        $extension = $request->has('tin_certificate_image') ? $request->file('tin_certificate_image')->getClientOriginalExtension() : 'png';
        $store = $this->store->create([
            'name' => $request->name[array_search('default', $request->lang)],
            'phone' => $request->phone,
            'email' => $request->email,
            'logo' => FileStorage::upload('store/', $request->file('logo')),
            'cover_photo' => FileStorage::upload('store/cover/', $request->file('cover_photo')),
            'address' => $request->address[array_search('default', $request->lang)],
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'vendor_id' => $vendor->id,
            'zone_id' => $request->zone_id,
            'module_id' => config('module')['current_module_id'],
            'pickup_zone_id' => json_encode($request->pickup_zones ?? []),
            'tin' => $request->tin,
            'tin_expire_date' => $request->tin_expire_date,
            'tin_certificate_image' => FileStorage::upload('store/', $request->file('tin_certificate_image')),
            'delivery_time' => "{$request->minimum_delivery_time}-{$request->maximum_delivery_time} {$request->delivery_time_type}",
            'status' => 1,
            'store_business_model' => 'none',
        ]);

        // Created by the admin, so no review (decision #7). Approval is not mass-assignable.
        app(StoreApprovalService::class)->markCreatedByAdmin($store);
        $store->save();
        app(\App\Services\Vendor\VendorSettingsService::class)->applyToStore($store);

        return $store;
    }

    /**
     * @param Request $request
     * @param Store $store
     * @return mixed
     */
    private function updateStore(Request $request, Store $store): mixed
    {
        $extension = $request->has('tin_certificate_image') ? $request->file('tin_certificate_image')->getClientOriginalExtension() : 'png';
        return $store->update([
            'name' => $request->name[array_search('default', $request->lang)],
            'phone' => $request->phone,
            'email' => $request->email,
            'logo' => FileStorage::update('store/', $store->logo, $request->file('logo')),
            'cover_photo' => FileStorage::update('store/cover/', $store->cover_photo, $request->file('cover_photo')),
            'address' => $request->address[array_search('default', $request->lang)],
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'zone_id' => $request->zone_id,
            'module_id' => config('module')['current_module_id'],
            'pickup_zone_id' => json_encode($request->pickup_zones ?? []),
            'tin' => $request->tin,
            'tin_expire_date' => $request->tin_expire_date,
            'tin_certificate_image' => $request->has('tin_certificate_image') ? FileStorage::update('store/', $store->tin_certificate_image, $request->file('tin_certificate_image')) : $store->tin_certificate_image,
            'delivery_time' => "{$request->minimum_delivery_time}-{$request->maximum_delivery_time} {$request->delivery_time_type}",
            'store_business_model' => 'none',
        ]);
    }

    /**
     * @param Request $request
     * @param Store $store
     * @return RedirectResponse
     */
    private function handleBusinessPlan(Request $request, Store $store): RedirectResponse
    {
        if (app(BusinessSettingService::class)->businessModelFlag('subscription_business_model')){
            if ($request->business_plan == 'subscription-base' && $request->package_id != null ) {

                return $this->handleSubscriptionPlan($request, $store);

            } elseif ($request->business_plan == 'commission-base') {

                $store->update(['store_business_model' => 'commission']);

                Toastr::success(translate('messages.Your provider registration is successful'));
                return back();

            } else {
                $admin_commission = app(BusinessSettingService::class)->value('admin_commission');
                $business_name = app(BusinessSettingService::class)->value('business_name');
                $packages = $this->subscriptionPackage->ofStatus(1)->where('module_type','rental')->latest()->get();

                Toastr::error(translate('messages.Please follow the steps properly.'));
                return back();
            }
        }else{
            $store->update(['store_business_model' => 'commission']);

            Toastr::success(translate('messages.Your provider registration is successful'));
            return back();
        }
    }

    /**
     * @param Request $request
     * @param Store $store
     * @return RedirectResponse
     */
    private function handleSubscriptionPlan(Request $request, Store $store): RedirectResponse
    {
        app(StoreSubscriptionService::class)->applyPlan(
            store_id: $store->id,
            package_id: $request->package_id,
            payment_method: 'manual_payment_by_admin',
            discount: 0,
            reference: 'manual_payment_by_admin',
            type: 'new_join'
        );
        $store->update(['package_id' => $request->package_id]);
        Toastr::success(translate('messages.Your provider registration is successful'));
        return back();
    }

    /**
     * Removes a provider -- a rental store -- and what belongs to it.
     *
     * The route has always pointed here; the method was never written, so the admin's delete
     * answered a 500 (Part 1 D4). It follows the core store delete: refuse while a trip is still
     * running, give back the plan time the vendor paid for and will not use (decision #16), then
     * take the provider's own rows. The vendor, their sign-in and their other stores stay --
     * a vendor is deleted from their own page.
     */
    public function destroy($id): RedirectResponse
    {
        $store = $this->store->with('deliverymen')->findOrFail($id);

        if (getEnvMode() == 'demo') {
            Toastr::warning(translate('messages.You can not delete this store please add a new store to delete'));

            return back();
        }

        if (app(ProviderPanelService::class)->hasLiveTrips($store->id)) {
            Toastr::warning(translate('You can not delete this provider. Complete the ongoing and accepted trips first.'));

            return back();
        }

        app(StoreSubscriptionService::class)->refundOnRemoval($store);

        FileStorage::delete('store/', $store->logo);
        FileStorage::delete('store/cover/', $store->cover_photo);

        // A delivery man belongs to the VENDOR and works in one zone (multi-store decision #33):
        // `deliverymen()` is a hasMany on the legacy `store_id`, so this deleted people who still
        // serve the vendor's other stores -- and their photos and identity documents with them.
        // They are left alone now at every delete path, store and vendor alike: their wallet,
        // earnings and transaction rows depend on them existing, so removing the person would
        // orphan money.

        app(ProviderPanelService::class)->deleteVehicles($store->id);
        $store->discount()?->delete();
        $store->schedules()?->delete();
        $store->storeConfig()?->delete();
        $store->translations()?->delete();
        $store->delete();

        Toastr::success(translate('messages.Store removed'));

        return back();
    }

    public function status($store_id)
    {
        $store = $this->store->with('vendor')->findOrFail($store_id);

        // Live only once approved and while the vendor is switched on (decisions #3, #8).
        if (! $store->status && (! $store->isApproved() || ! $store->vendor?->status)) {
            Toastr::warning(! $store->isApproved()
                ? translate('messages.Approve the store before switching it on')
                : translate('messages.Switch the vendor on before their stores'));

            return back();
        }

        $store->status = !$store->status;
        $store->save();

        if ($store->status == 0) {
            $store->revokeApiTokens();
        }

        StoreStatusChanged::dispatch($store, active: (bool) $store->status);

        Toastr::success(translate('messages.Store status updated'));
        return back();
    }

    public function verifiedSeller($store_id)
    {
        $store = $this->store->with(['vendor', 'zone', 'module'])->findOrFail($store_id);
        $status = app(StoreConfigService::class)->toggleVerifiedSeller($store);

        Toastr::success($status ? translate('Verified badge given') : translate('Removed verified badge'));

        return back();
    }


    /** A provider's own driver-driven / self-driven switches. */
    public function updateRentalOptions(RentalProviderOptionsRequest $request, $id): RedirectResponse
    {
        app(RentalProviderSettingsService::class)->save($this->store->findOrFail($id), $request->settings());
        Toastr::success(translate('messages.successfully_updated'));

        return back();
    }

    /**
     * @param Store $store
     * @param Request $request
     * @return RedirectResponse
     */
    public function updateSettings(Request $request, $id): RedirectResponse
    {
        $request->validate([
            ...RentalProviderOptionsRequest::pickupTimeRules('minimum_pickup_time', 'maximum_pickup_time', 'pickup_time_type'),
            'schedule_order' => 'nullable|boolean',
        ], RentalProviderOptionsRequest::pickupTimeMessages('minimum_pickup_time', 'maximum_pickup_time'));

        // The settings tab saves the general setup and both rental flows in one form; the flows are
        // validated (resolving the request does that) before anything is saved.
        $rentalOptions = $request->hasAny(['driver', 'self']) ? app(RentalProviderOptionsRequest::class)->settings() : null;

        $store = $this->store->findOrFail($id);
        $store->delivery_time = $request->minimum_pickup_time .'-'. $request->maximum_pickup_time.' '.$request->pickup_time_type;
        $store->schedule_order = $request->boolean('schedule_order');
        if ($store->store_business_model == 'commission') {
            $store->reviews_section = $request->boolean('reviews_section');
        }
        $store->save();

        if ($rentalOptions !== null) {
            app(RentalProviderSettingsService::class)->save($store, $rentalOptions);
        }

        Toastr::success(translate('messages.Vendor settings updated'));
        return back();
    }

    private function rentalDetailsSettings($store)
    {
            $admin_website_builder_status = 0;
            $rentalOptions = app(RentalProviderSettingsService::class)->forStore($store);

            return view('rental::admin.provider.details.settings', compact('store', 'admin_website_builder_status', 'rentalOptions'));
        }

    private function rentalDetailsDriver($store_id, $key, $store)
    {
            if (!app(AdminService::class)->canManageModule('driver')){
                Toastr::error(translate('messages.Access denied'));
                return back();
            }

            $query = $this->vehicleDriver->forStore($store_id);
            $activeDrivers = (clone $query)->ofStatus(1)->count();
            $inactiveDrivers = (clone $query)->ofStatus(0)->count();

            $searching = (bool) request()->search;
            if ($searching) {
                $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('first_name', 'like', "%{$value}%")
                            ->orWhere('last_name', 'like', "%{$value}%");
                    }
                });
            }


            $drivers = $query->withCount(['trips', 'completedTrips', 'canceledTrips'])->latest()->paginate(config('default_pagination'));
            // Unsearched, the paginator already counted every driver — don't count them twice.
            $totalDrivers = $searching
                ? $this->vehicleDriver->forStore($store_id)->count()
                : $drivers->total();
            return view('rental::admin.provider.details.driver-list', compact('store', 'drivers', 'totalDrivers', 'activeDrivers', 'inactiveDrivers'));
        }

    private function rentalDetailsVehicle($store_id, $key, $store)
    {
            if (!app(AdminService::class)->canManageModule('vehicle')){
                Toastr::error(translate('messages.Access denied'));
                return back();
            }

            $query = $this->vehicle->where('provider_id', $store_id);
            $activeVehicles = (clone $query)->ofStatus(1)->count();
            $inactiveVehicles = (clone $query)->ofStatus(0)->count();
            $ongoingVehicles = $this->trips->where('provider_id', $store_id)->Ongoing()->count();

            $searching = (bool) request()->search;
            if ($searching) {
                $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            }

            $vehicles = $query->with(['category', 'brand', 'prices'])->withCount('tripDetails')->latest()->paginate(config('default_pagination'));
            // Unsearched, the paginator already counted every vehicle — don't count them twice.
            $totalVehicles = $searching
                ? $this->vehicle->where('provider_id', $store_id)->count()
                : $vehicles->total();
            return view('rental::admin.provider.details.vehicle-list', compact('store', 'vehicles', 'totalVehicles', 'activeVehicles', 'inactiveVehicles', 'ongoingVehicles'));
        }

    private function rentalDetailsOrder($key, $store)
    {
            if (!app(AdminService::class)->canManageModule('trip')){
                Toastr::error(translate('messages.Access denied'));
                return back();
            }
            $trips = $this->trips->where('provider_id', $store->id)->latest()
                ->with([
                    'customer',
                    'assignedVehicle',
                    'assignedDriver.driver',
                    'trip_details' => function ($query) {
                        $query->with('vehicle')->withCount('tripVehicleDetails');
                    },
                ])
                ->when(isset($key ), function ($q) use ($key){
                    $q->where(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('id', 'like', "%{$value}%");
                        }
                    });
                })->latest()->paginate(config('default_pagination'));
            $tripStatusCounts = app(ProviderPanelService::class)->tripStatusCounts($store->id);

            return view('rental::admin.provider.details.trip', compact('store','trips','tripStatusCounts'));
        }

    private function rentalDetailsDiscount($store)
    {
            if (!app(AdminService::class)->canManageModule('promotion')){
                Toastr::error(translate('messages.Access denied'));
                return back();
            }
            return view('rental::admin.provider.details.discount', compact('store'));
        }

    private function rentalDetailsReviews($sub_tab, $store)
    {
            $tripReviews = $this->vehicleReview->with(['vehicle', 'customer'])->where('provider_id', $store->id)->latest()->paginate(config('default_pagination'));
            $reviews = $store->vehicle_reviews()
                            ->selectRaw('
                                COUNT(*) as total_reviews,
                                ROUND(AVG(rating), 1) as avg_rating,
                                SUM(rating) as total_rating,
                                SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as excellent_count,
                                SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as good_count,
                                SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as average_count,
                                SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as below_average_count,
                                SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as poor_count
                            ')
                            ->first();

            $avgRating = $reviews->avg_rating;
            $totalRating = $reviews->total_rating;
            $totalReviews = $reviews->total_reviews;
            $excellentCount = $reviews->excellent_count;
            $goodCount = $reviews->good_count;
            $averageCount = $reviews->average_count;
            $belowAverageCount = $reviews->below_average_count;
            $poorCount = $reviews->poor_count;

            return view('rental::admin.provider.details.review', compact('totalRating', 'store', 'sub_tab', 'tripReviews', 'avgRating', 'totalReviews', 'excellentCount', 'goodCount', 'averageCount', 'belowAverageCount', 'poorCount'));

        }

    private function rentalDetailsConversations($sub_tab, $store)
    {
            $user = $this->userInfo->where(['store_id' => $store->id])->first();
            if ($user) {
                $conversations = $this->conversation->with(['sender', 'receiver', 'last_message'])->WhereUser($user->id)
                    ->paginate(8);
            } else {
                $conversations = [];
            }
            return view('rental::admin.provider.details.conversations', compact('store', 'sub_tab', 'conversations'));

        }

    private function rentalDetailsDisbursements($key, $store)
    {
            $disbursements = $this->disbursementDetails->with(['vendor.stores:id,vendor_id,name,phone', 'withdraw_method'])->where('vendor_id', $store->vendor_id)
                ->when(request()->search, function ($q) use ($key){
                    $q->where(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('disbursement_id', 'like', "%{$value}%")
                                ->orWhere('status', 'like', "%{$value}%");
                        }
                    });
                })
                ->latest()->paginate(config('default_pagination'));
            return view('rental::admin.provider.details.disbursement', compact('store','disbursements'));

        }

    private function rentalDetailsBusinessPlan($store)
    {

            $store->loadMissing([
                'store_sub_update_application.package','vendor','store_sub_update_application.last_transcations'
            ])->loadCount('vehicles');

            $packages = $this->subscriptionPackage->where('module_type','rental')->where('status',1)->latest()->get();
            $admin_commission = app(BusinessSettingService::class)->value('admin_commission', false);
            $business_name = app(BusinessSettingService::class)->value('business_name', false);

            try {
                $index=  $store->store_business_model == 'commission' ? 0 : 1+ array_search($store?->store_sub_update_application?->package_id??1 ,array_column($packages->toArray() ,'id') );
            } catch (\Throwable $th) {
                $index= 2;
            }
            return view('rental::admin.provider.details.subscription',compact('store','packages','business_name','admin_commission','index'));
        }
}
