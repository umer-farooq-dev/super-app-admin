<?php

namespace App\Http\Controllers\Admin\Subscription;

use App\Events\Store\StoreSubscriptionCanceled;
use App\Events\Store\SubscriptionPackageUpdated;
use App\Exports\SubscriptionSubscriberListExport;
use App\Exports\SubscriptionTransactionsExport;
use App\Exports\SubscritionPackageListExport;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionPackage;
use App\Services\Payment\SettingService;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\Payment\SubscriptionBillingAndRefundHistoryService;
use App\Services\Payment\SubscriptionPackageService;
use App\Services\Payment\SubscriptionTransactionService;
use App\Services\Store\StoreService;
use App\Services\Store\StoreWalletService;
use App\Services\System\BusinessSettingService;
use App\Services\System\PdfService;
use App\Services\Zone\ZoneService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The admin subscription screens: packages, subscribers, transactions and settings
 * (doc section 73).
 *
 * All four existing services were already here for the vendor and storefront side, so nothing new
 * was created -- the logic moved onto `SubscriptionPackageService`, `StoreSubscriptionService`,
 * `SubscriptionTransactionService` and `SubscriptionBillingAndRefundHistoryService` under `admin*`
 * names, kept apart from their vendor-facing twins (§15 D15). Each says in its docblock what it is
 * *not*.
 *
 * Five `Helpers::subscription*` calls are gone from here: each was a one-line wrapper over the very
 * services this controller now holds.
 *
 * **Two different `{module}` vocabularies share these routes.** The package screens map the query
 * string to `all` / `rental` / `service` and match `subscription_packages.module_type`, where `all`
 * is a stored value. The subscriber screens map it to `order` / `rental` / `service` and match the
 * *store's* module, where `order` means "not rental and not service". They look like the same
 * helper and are not, which is why they live on different services.
 */
class SubscriptionController extends Controller
{
    public function __construct(
        protected SubscriptionPackageService $packageService,
        protected StoreSubscriptionService $subscriptionService,
        protected SubscriptionTransactionService $transactionService,
        protected SubscriptionBillingAndRefundHistoryService $billingService,
    ) {
    }

    // ---------------------------------------------------------------- packages

    public function index(Request $request)
    {
        $moduleType = $this->packageService->adminModuleType($request);

        return view('admin-views.subscription.package.index', [
            'packages' => $this->packageService->adminList($request['search'], $moduleType),
            'package_sell_count' => $this->packageService->adminSellCounts($moduleType, $request['statistics']),
        ]);
    }

    public function create(Request $request)
    {
        return view('admin-views.subscription.package.create', [
            'language' => getWebConfig('language'),
            'module' => $request->module ?? 'all',
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(...$this->packageService->adminRules($request));

        $package = $this->packageService->adminCreate($request);

        Toastr::success(translate('Added successfully'));

        return redirect()->route('admin.business-settings.subscriptionackage.index', ['module' => $package->module_type]);
    }

    public function statusChange(SubscriptionPackage $subscriptionackage)
    {
        $this->packageService->adminToggleStatus($subscriptionackage);

        Toastr::success($subscriptionackage->status == 1
            ? translate('messages.Package Activated successfully')
            : translate('Package Deactivated successfully'));

        return back();
    }

    public function show(SubscriptionPackage $subscriptionackage)
    {
        return view('admin-views.subscription.package.package-details', [
            'subscriptionackage' => $subscriptionackage,
            'over_view_data' => $this->packageService->adminOverview($subscriptionackage),
            'packages' => $this->packageService->adminActiveForType($subscriptionackage),
        ]);
    }

    public function edit(SubscriptionPackage $subscriptionackage)
    {
        // The chained `withoutGlobalScope(...)->with(...)` after `load()` is a no-op -- `load()`
        // has already filled the relation and the rest builds a query nobody runs. Left as it was.
        $subscriptionackage->load('translations')->withoutGlobalScope('translate')->with('translations');

        return view('admin-views.subscription.package.edit', [
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
            'subscriptionackage' => $subscriptionackage,
        ]);
    }

    public function update(SubscriptionPackage $subscriptionackage, Request $request)
    {
        $request->validate(...$this->packageService->adminRules($request, $subscriptionackage->id));

        $this->packageService->adminUpdate($subscriptionackage, $request);

        Toastr::success(translate('Updated successfully'));

        // Stores on this package have to be told their limits moved; a listener that fails must not
        // take the save down with it.
        try {
            SubscriptionPackageUpdated::dispatch($subscriptionackage);
        } catch (\Exception $ex) {
            Log::error('subscription.subscription_controller.update_failed', [
                'error' => $ex->getMessage(),
                'file' => $ex->getFile().':'.$ex->getLine(),
            ]);
        }

        return redirect()->route('admin.business-settings.subscriptionackage.show', $subscriptionackage->id);
    }

    public function overView(SubscriptionPackage $subscriptionackage, Request $request)
    {
        $over_view_data = $this->packageService->adminOverview($subscriptionackage, $request?->type);

        return response()->json([
            'view' => view('admin-views.subscription.package.partial._over-view-data', compact('over_view_data'))->render(),
        ]);
    }

    public function packageExport(Request $request)
    {
        $data = [
            'data' => $this->packageService->adminExportRows(
                $request['search'],
                $this->packageService->adminModuleType($request),
            ),
            'search' => $request['search'],
        ];

        return $this->download($request, new SubscritionPackageListExport($data), 'SubscritionPackageListExport');
    }

    /**
     * Two ways only, and xlsx is the fallback -- unlike the exports elsewhere in the panel, omitting
     * `export_type` here downloads the xlsx rather than nothing.
     */
    private function download(Request $request, $export, string $name)
    {
        return Excel::download($export, $name.($request->export_type == 'excel' ? '.xlsx' : '.csv'));
    }

    // ---------------------------------------------------------------- transactions

    public function transaction($id, Request $request)
    {
        return view('admin-views.subscription.package.transaction', [
            'transactions' => $this->transactionService->adminPackageList($id, $request),
            'id' => $id,
            'filter' => $request['filter'],
            'subscription_deadline_warning_days' => $this->warningDays(),
        ]);
    }

    public function TransactionExport(Request $request)
    {
        $request->validate(['id' => 'required']);

        $data = [
            'data' => $this->transactionService->adminPackageExportRows($request['id'], $request),
            'plan_type' => $request['plan_type'] ?? 'all',
            'filter' => $request['filter'] ?? 'all',
            'search' => $request['search'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'package_name' => $this->packageService->adminFindName($request['id']),
        ];

        return $this->download($request, new SubscriptionTransactionsExport($data), 'SubscriptionTransactionsExport');
    }

    public function subscriberTransactions($id, Request $request)
    {
        $store = $this->subscriptionService->adminFindForWallet($id);

        if (! $store) {
            Toastr::error(translate('No data found'));

            return back();
        }

        return view('admin-views.subscription.subscriber.transaction', [
            'store' => $store,
            'transactions' => $this->transactionService->adminStoreList($id, $request),
            'id' => $id,
            'filter' => $request['filter'],
            'subscription_deadline_warning_days' => $this->warningDays(),
            'summary' => $this->transactionService->adminStoreSummary($id, $request),
        ]);
    }

    public function subscriberTransactionExport(Request $request)
    {
        $request->validate(['id' => 'required']);

        $store = $this->subscriptionService->adminFindForWallet($request['id']);

        if (! $store) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $data = [
            'data' => $this->transactionService->adminStoreExportRows($store->id, $request),
            'plan_type' => $request['plan_type'] ?? 'all',
            'filter' => $request['filter'] ?? 'all',
            'search' => $request['search'],
            'start_date' => $request['start_date'],
            'end_date' => $request['end_date'],
            'store' => $store->name,
        ];

        return $this->download($request, new SubscriptionTransactionsExport($data), 'SubscriptionTransactionsExport');
    }

    public function invoice($id)
    {
        $transaction = $this->transactionService->adminFindForInvoice($id);

        if (! $transaction) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $settings = app(BusinessSettingService::class);

        $mpdf_view = View::make('subscription-invoice', [
            'transaction' => $transaction,
            'BusinessData' => $settings->valuesFor(['admin_commission', 'business_name', 'address', 'phone', 'logo', 'email_address']),
            'logo' => $settings->findByKey('logo'),
        ]);

        // Writes the PDF straight to the output stream. Nothing may follow it: mPDF's 'D' output
        // returns rather than exiting, so a redirect's HTML would be appended to the PDF (D-99).
        app(PdfService::class)->download($mpdf_view, 'Subscription', $id);

        return response()->noContent();
    }

    // ---------------------------------------------------------------- subscribers

    public function subscriberList(Request $request)
    {
        $scope = $this->subscriptionService->adminModuleScope(
            $this->subscriptionService->adminModuleFilter($request->module)
        );

        return view('admin-views.subscription.subscriber.list', [
            'subscribers' => $this->subscriptionService->adminSubscriberList($request, $scope),
            'data' => $this->subscriptionService->adminSubscriberStats($request, $scope),
        ]);
    }

    public function subscriberListExport(Request $request)
    {
        $scope = $this->subscriptionService->adminModuleScope(
            $this->subscriptionService->adminModuleFilter($request->module)
        );

        $data = [
            'data' => $this->subscriptionService->adminSubscriberExportRows($request, $scope),
            'zone' => app(ZoneService::class)->find($request->zone_id)?->name ?? 'all',
            'filter' => $request->subscription_type ?? 'all',
            'search' => $request['search'],
        ];

        return $this->download($request, new SubscriptionSubscriberListExport($data), 'SubscriptionSubscriberListExport');
    }

    public function subscriberDetail($id)
    {
        $store = $this->subscriptionService->adminFindSubscriber($id);

        if (! $store) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $packages = $this->packageService->adminActiveForType($store, latest: true);
        $settings = app(BusinessSettingService::class);

        return view('admin-views.subscription.subscriber.vendor-subscription', [
            'store' => $store,
            'packages' => $packages,
            'business_name' => $settings->value('business_name', false),
            'admin_commission' => $settings->value('admin_commission', false),
            'index' => $this->subscriptionService->adminHighlightIndex($store, $packages),
        ]);
    }

    public function subscriberWalletTransactions($id, Request $request)
    {
        $store = $this->subscriptionService->adminFindForWallet($id);

        if (! $store) {
            Toastr::error(translate('No data found'));

            return back();
        }

        return view('admin-views.subscription.subscriber.wallet-transaction', [
            'store' => $store,
            'transactions' => $this->billingService->adminRefundList($id, $request['search']),
            'summary' => $this->billingService->adminRefundSummary($id, $request['search']),
        ]);
    }

    // ---------------------------------------------------------------- subscription actions

    public function cancelSubscription(Request $request, $id)
    {
        $this->subscriptionService->adminCancelSubscription($id, $request->subscription_id);

        try {
            StoreSubscriptionCanceled::dispatch(app(StoreService::class)->find($id));
        } catch (\Throwable $ex) {
            Log::error('subscription.subscription_controller.cancel_subscription_failed', [
                'error' => $ex->getMessage(),
                'file' => $ex->getFile().':'.$ex->getLine(),
            ]);
        }

        return response()->json(200);
    }

    public function switchToCommission($id)
    {
        $store = app(StoreService::class)->findWithRelations($id, ['store_sub']);

        if (! $store) {
            return response()->json(['message' => translate('No data found')], 404);
        }

        $this->subscriptionService->switchStoreToCommission($store);

        return response()->json(200);
    }

    public function packageView($id, $store_id)
    {
        $package = $this->packageService->adminFindActiveOrFail($id);
        $store = app(StoreService::class)->find($store_id);
        abort_if(! $store, 404);

        $viewData = $this->subscriptionService->adminPackageViewData($store, $package);

        return response()->json([
            'disable_item_count' => $viewData['disable_item_count'],
            'view' => view('admin-views.subscription.subscriber.partials._package_selected', [
                'store_subscription' => $viewData['store_subscription'],
                'package' => $package,
                'store_id' => $store_id,
                'balance' => app(BusinessSettingService::class)->value('wallet_status', false) == 1
                    ? app(StoreWalletService::class)->findForVendor($store->vendor_id)?->balance ?? 0
                    : 0,
                'payment_methods' => app(SettingService::class)->getActiveGateways(),
                'pending_bill' => $this->billingService->pendingBillTotal($store->id),
                'store_business_model' => $store->store_business_model,
                'admin_commission' => app(BusinessSettingService::class)->value('admin_commission', false) ?? 0,
                'cash_backs' => $viewData['cash_backs'],
            ])->render(),
        ]);
    }

    public function packageBuy(Request $request)
    {
        $request->validate([
            'package_id' => 'required',
            'store_id' => 'required',
            'payment_gateway' => 'required',
        ]);

        $store = app(StoreService::class)->find($request->store_id);
        $package = $this->packageService->adminFindWithTranslations($request->package_id);
        $pendingBill = $this->billingService->pendingBillTotal($store->id);

        // A real gateway cannot be settled here -- the admin is sent to it and brought back to the
        // subscriber screen.
        if (! in_array($request->payment_gateway, ['wallet', 'manual_payment_by_admin'])) {
            return redirect()->away($this->subscriptionService->generatePaymentLink(
                store_id: $store->id,
                package_id: $package->id,
                payment_gateway: $request->payment_gateway,
                url: route('admin.business-settings.subscriptionackage.subscriberDetail', ['id' => $store->id, 'module' => $store->module_id]),
                pending_bill: $pendingBill,
                type: $request?->type,
            ));
        }

        $result = $this->subscriptionService->adminBuyPackage(
            $store, $package, $request->payment_gateway, $request?->type, $pendingBill
        );

        if ($result['insufficient'] ?? false) {
            Toastr::error(translate('messages.Insufficient wallet balance'));

            return back();
        }

        $result['ok']
            ? Toastr::success($request?->type == 'renew'
                ? translate('Subscription package renewed successfully.')
                : translate('Subscription package shifted successfully.'))
            : Toastr::error(translate('Something went wrong'));

        return back();
    }

    public function switchPlan(Request $request)
    {
        $request->validate(['package_id' => 'required']);

        $this->packageService->adminSwitchPlan($request->turn_off_package_id, $request->package_id);

        Toastr::success(translate('messages.Plan Switch Successful'));

        return back();
    }

    // ---------------------------------------------------------------- settings

    private const SETTING_KEYS = [
        'subscription_deadline_warning_days',
        'subscription_deadline_warning_message',
        'subscription_free_trial_days',
        'subscription_free_trial_type',
        'subscription_free_trial_status',
        'subscription_usage_max_time',
    ];

    public function settings()
    {
        return view('admin-views.subscription.settings.setting', [
            'settings' => app(BusinessSettingService::class)->valuesFor(self::SETTING_KEYS),
        ]);
    }

    public function trialStatus()
    {
        $on = app(BusinessSettingService::class)->toggleValue('subscription_free_trial_status');

        Toastr::success($on
            ? translate('messages.Free Trial Activated Successfully')
            : translate('messages.Free Trial Disabled Successfully'));

        return back();
    }

    public function settingUpdate(Request $request)
    {
        $settings = app(BusinessSettingService::class);

        // Whatever the form posted, in the order it posted it, filtered to the keys this screen
        // owns -- a stray field cannot write a business setting.
        foreach ($request->all() as $key => $value) {
            if (! in_array($key, self::SETTING_KEYS)) {
                continue;
            }

            // The trial length is stored in days, whichever unit the form chose.
            if ($key == 'subscription_free_trial_days') {
                $value = match ($request->subscription_free_trial_type) {
                    'year' => $value * 365,
                    'month' => $value * 30,
                    default => $value,
                };
            }

            $settings->saveValue($key, $value);
        }

        Toastr::success(translate('Saved successfully'));

        return back();
    }

    private function warningDays()
    {
        return app(BusinessSettingService::class)->value('subscription_deadline_warning_days', false) ?? 7;
    }
}
