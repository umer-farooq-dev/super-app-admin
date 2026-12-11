<?php

namespace App\Http\Controllers\Vendor\Store;

use App\Services\System\CurrencyService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Store\AddScheduleRequest;
use App\Http\Requests\Panel\Vendor\Store\StockSetupRequest;
use App\Http\Requests\Panel\Vendor\Store\StoreSetupRequest;
use App\Models\Store;
use App\Services\Store\StoreConfigService;
use App\Services\Store\StoreNotificationSettingService;
use App\Services\Store\StoreScheduleService;
use App\Services\Store\StoreService;
use App\Services\System\BusinessSettingService;
use App\Services\System\DistanceService;
use App\Services\System\NotificationSettingService;
use App\Services\Vendor\VendorSettingsService;
use App\Support\Cache\ApiCache;
use App\Services\Zone\ZoneService;
use App\Support\Settings\BusinessRules;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The store's own trading settings, opening hours and notification preferences.
 *
 * **Every `{store}` route parameter is now checked against the signed-in store.** Five actions took
 * a route-bound `Store` and wrote to it with no ownership test at all, and `Store` carries only a
 * `ZoneScope` — see §10 for what a vendor could do to a neighbour's store with that.
 *
 * Stays on `Controller`: `index()` renders a form rather than a listing, and two of the actions
 * answer with JSON, neither of which `ControllerInterface`'s `index()` union covers (§5 D1).
 */
class BusinessSettingsController extends Controller
{
    /** Settings toggles that live on `store_configs` rather than on the store row. */
    private const CONFIG_FLAGS = ['halal_tag_status', 'extra_packaging_status', 'extra_packaging_amount', 'can_edit_order', 'repeat_order'];

    /**
     * The only switches the vendor panel offers on the store-setup screen and the shop page.
     * updateStatus() writes the menu name straight into a column, so without this list a crafted
     * URL could set any store column — commission, approval status, owner (multi-store plan).
     */
    private const VENDOR_TOGGLE_MENUS = [
        'schedule_order', 'delivery', 'take_away', 'prescription_order', 'repeat_order', 'free_delivery',
        'veg', 'non_veg', 'cutlery', 'announcement', 'halal_tag_status', 'extra_packaging_status',
    ];

    public function __construct(
        protected StoreService $storeService,
        protected StoreConfigService $storeConfigService,
        protected StoreScheduleService $storeScheduleService,
        protected StoreNotificationSettingService $storeNotificationSettingService,
        protected NotificationSettingService $notificationSettingService,
        protected BusinessSettingService $businessSettingService,
        protected ZoneService $zoneService,
        protected DistanceService $distanceService,
        protected CurrencyService $currencyService,
    ) {
    }

    public function index(): View
    {
        $store = $this->storeService->findForSetupForm(StoreContext::store());
        $websiteBuilderStatus = $this->businessSettingService->value('admin_website_builder_status');
        $canEditHours = app(VendorSettingsService::class)->storeMayEditHours($store);

        if ($store->module_type == 'rental') {
            return view('rental::provider.settings.settings', [
                'store' => $store,
                'zones' => $this->zoneService->getActiveBasicList(),
                'admin_website_builder_status' => 0,
                'canEditHours' => $canEditHours,
            ]);
        }

        $prescriptionOrderStatus = $this->businessSettingService->value('prescription_order_status', false) ?? 0;

        return view('vendor-views.business-settings.restaurant-index', [
            'store' => $store,
            'canEditHours' => $canEditHours,
            'admin_website_builder_status' => $websiteBuilderStatus,
            'currency_symbol' => $this->currencyService->symbol(),
            'prescription_order_status' => $prescriptionOrderStatus,
            'order_options' => $this->orderOptions($store, (bool) $prescriptionOrderStatus),
            'extra_packaging_data' => json_decode($this->businessSettingService->value('extra_packaging_data', false) ?? '', true),
            // §13.2 — the per-unit rate label follows `distance_unit` from a DYNAMIC key. A static
            // `delivery_charge_per_km` translation would keep saying "km" after the switch.
            'distanceUnitLabel' => $this->distanceService->unitLabel(),
        ]);
    }

    /**
     * The Order options switches: what a customer may ask for when they order here.
     *
     * Each carries the line that says what flipping it does, which is the whole point of the
     * card -- a vendor reading "Cutlery" alone cannot tell whether it is their own supply or the
     * customer's request. Built here so the view only prints.
     *
     * @return array<int, array{id: string, label: string, hint: string, on: bool}>
     */
    private function orderOptions(Store $store, bool $prescriptionOrderStatus): array
    {
        $moduleType = $store->module->module_type;
        $moduleConfig = config('module.'.$moduleType);

        // An option the admin has turned off for the whole platform is not offered at all: flipping
        // it here only ever answered with a warning.
        return [
            ...($this->businessSettingService->value('schedule_order') ? [
                ['id' => 'schedule_order', 'label' => translate('Scheduled order'), 'hint' => translate('Customers can order now for a later time.'), 'on' => (bool) $store->schedule_order],
            ] : []),
            ...($this->businessSettingService->value('home_delivery_status') && $store->homeDeliveryAllowed() ? [
                ['id' => 'delivery', 'label' => translate('Home delivery'), 'hint' => translate('Customers can have orders delivered to their address.'), 'on' => (bool) $store->delivery],
            ] : []),
            ...($this->businessSettingService->value('takeaway_status') ? [
                ['id' => 'take_away', 'label' => translate('Take away'), 'hint' => translate('Customers can collect orders from your store.'), 'on' => (bool) $store->take_away],
            ] : []),
            ...($moduleType === 'pharmacy' && $prescriptionOrderStatus ? [
                ['id' => 'prescription_order', 'label' => translate('Prescription order'), 'hint' => translate('Customers can upload a prescription to order.'), 'on' => (bool) $store->prescription_order],
            ] : []),
            ...($moduleType === 'pharmacy' && $this->businessSettingService->value('repeat_order_status') ? [
                ['id' => 'repeat_order', 'label' => translate('Repeat order'), 'hint' => translate('Customers can place weekly, monthly or custom repeat orders.'), 'on' => (bool) ($store->storeConfig?->repeat_order ?? 1)],
            ] : []),
            ...($store->sub_self_delivery == 1 && ! $this->noSelfDeliveryPlan($store) ? [
                ['id' => 'free_delivery', 'label' => translate('Free delivery'), 'hint' => translate('Customers pay no delivery charge on your orders.'), 'on' => (bool) $store->free_delivery],
            ] : []),
            ...(BusinessRules::vegNonVegEnabled() && $moduleConfig['veg_non_veg'] ? [
                ['id' => 'veg', 'label' => translate('Veg'), 'hint' => translate('You sell vegetarian items.'), 'on' => (bool) $store->veg],
                ['id' => 'non_veg', 'label' => translate('Non veg'), 'hint' => translate('You sell non-vegetarian items.'), 'on' => (bool) $store->non_veg],
            ] : []),
            ...($moduleConfig['cutlery'] ? [
                ['id' => 'cutlery', 'label' => translate('cutlery'), 'hint' => translate('Customers can ask for cutlery with their order.'), 'on' => (bool) $store->cutlery],
            ] : []),
            ...($moduleConfig['halal'] ? [
                ['id' => 'halal_tag_status', 'label' => translate('Halal tag status'), 'hint' => translate('Show the halal tag on items marked halal.'), 'on' => (bool) $store->storeConfig?->halal_tag_status],
            ] : []),
        ];
    }

    public function updateSetup(StoreSetupRequest $request, Store $store): RedirectResponse
    {
        $store = $this->ownStore($store);

        if ($request->deliveryChargeRangeIsInverted()) {
            Toastr::error(translate('Maximum delivery charge must be greater than minimum delivery charge.'));

            return back();
        }

        $this->storeService->updateSetupSettings($store, $request->all());
        $this->storeConfigService->updateSetupConfig($store->id, $request->all());

        return $this->settingsSaved($store);
    }

    public function updateStockSetup(StockSetupRequest $request, Store $store): RedirectResponse
    {
        $this->storeConfigService->updateStockSettings($this->ownStore($store)->id, $request->payload());

        Toastr::success(translate('messages.Stock settings updated'));

        return back();
    }

    public function updateStoreMetaData(Request $request, Store $store): RedirectResponse
    {
        $store = $this->ownStore($store);

        $this->storeService->updateMetaData($store, $request->all() + [
            'meta_image_file' => $request->file('meta_image'),
            'all' => $request->all(),
        ]);

        Toastr::success($this->isRentalProvider($store)
            ? translate('messages.Provider meta data updated!')
            : translate('messages.Store').' '.translate('messages.Meta data updated'));

        return back();
    }

    /** One toggle on the settings screen; `menu` names the column. */
    public function updateStatus(Request $request, Store $store): RedirectResponse
    {
        $store = $this->ownStore($store);
        abort_unless(in_array($request->menu, self::VENDOR_TOGGLE_MENUS, true), 404);
        $refusal = $this->toggleRefusal($store, $request->menu, $request->status);

        if ($refusal !== null) {
            $refusal === 'free_delivery'
                ? Toastr::error(translate('Your subscription plane does not have this feature'))
                : Toastr::warning($refusal);

            return back();
        }

        in_array($request->menu, self::CONFIG_FLAGS, true)
            ? $this->storeConfigService->setFlag($store->id, $request->menu, $request->status)
            : $this->storeService->setFlag($store, $request->menu, $request->status);

        return $this->settingsSaved($store);
    }

    public function updateWebsiteBuilderStatus(Request $request, Store $store): RedirectResponse
    {
        $store = $this->ownStore($store);

        // The store's own switch (settled 2026-10-19): this store's site only. The vendor's common
        // switch on the Business level still sets it for every store.
        $this->storeConfigService->setWebsiteBuilderStatus($store, (int) $request->status);
        ApiCache::bust('store');

        return $this->settingsSaved($store);
    }

    /** The temporarily-closed switch in the header. Always the signed-in store, never a parameter. */
    public function updateActiveStatus(Request $request): JsonResponse
    {
        $store = StoreContext::store();
        $active = $this->storeService->toggleActive($store);
        $noun = $this->isRentalProvider($store) ? translate('Provider') : translate('Store');

        return response()->json([
            'message' => $active
                ? $noun.' '.translate('messages.opened')
                : $noun.' '.translate('messages.Temporarily closed'),
        ], 200);
    }

    public function addSchedule(AddScheduleRequest $request): JsonResponse
    {
        $payload = $request->payload();

        if ($error = $this->hoursLockedError()) {
            return $error;
        }

        // A store on the common hours edits them for every store that follows them (multi-store
        // plan, decision #21); VendorSettingsService runs the same overlap check either way.
        $error = app(VendorSettingsService::class)->addStoreSlot(
            StoreContext::store(),
            (int) $payload['day'],
            $payload['opening_time'],
            $payload['closing_time'],
        );

        if ($error) {
            return response()->json(['errors' => [
                ['code' => 'time', 'message' => $error],
            ]]);
        }

        return $this->schedulePane();
    }

    public function removeSchedule(mixed $store_schedule): JsonResponse
    {
        if ($error = $this->hoursLockedError()) {
            return $error;
        }

        if (! app(VendorSettingsService::class)->removeStoreSlot(StoreContext::store(), (int) $store_schedule)) {
            return response()->json([], 404);
        }

        return $this->schedulePane();
    }

    /** The store's hours are the vendor's common hours unless the vendor allows store-specific ones. */
    private function hoursLockedError(): ?JsonResponse
    {
        if (app(VendorSettingsService::class)->storeMayEditHours(StoreContext::store())) {
            return null;
        }

        return response()->json(['errors' => [
            ['code' => 'schedule', 'message' => translate('messages.The vendor does not allow store-specific hours')],
        ]], 403);
    }

    public function siteDirection(Request $request): JsonResponse
    {
        session()->put('site_direction_vendor', $request->status == 1 ? 'ltr' : 'rtl');

        return response()->json();
    }

    public function notificationIndex(): View
    {
        $moduleType = StoreContext::store()->module->module_type;

        return view('vendor-views.business-settings.notification-index', [
            'business_name' => $this->businessSettingService->value('business_name', false),
            // Not the vendor's own topics (account, wallet): those are set at the Business level.
            'data' => $this->storeNotificationSettingService->getForStore(StoreContext::id(), $moduleType)
                ->filter(fn ($row) => app(VendorSettingsService::class)->isStoreTopic($row->key, $moduleType))->values(),
            'module_type' => $moduleType,
            'admin_notification_data' => $this->notificationSettingService->statusesForActor(
                in_array($moduleType, ['rental', 'service']) ? 'provider' : 'store'
            ),
        ]);
    }

    public function notificationStatusChange(mixed $key, string $type): RedirectResponse
    {
        $store = StoreContext::store();
        abort_unless(in_array($type, ['Mail', 'push_notification', 'SMS'], true), 404);
        abort_unless(app(VendorSettingsService::class)->isStoreTopic((string) $key, $store->module->module_type), 404);

        // A store's notification choices are its own (settled 2026-10-19): the flip is this store's
        // only, never the vendor's common choice or another store's.
        if (! $this->storeNotificationSettingService->toggleChannel($store->id, $store->module->module_type, $key, $type)) {
            Toastr::error(translate('No data found'));

            return back();
        }

        Toastr::success(translate('messages.Notification settings updated'));

        return back();
    }

    /**
     * The store in the URL, but only if it is the one signed in.
     *
     * `Store` has no vendor or store scope of its own, so route binding alone resolves any store in
     * the vendor's zone — and stores 1-6 all share zone 1 under different vendors. Returning the
     * authenticated instance rather than the bound one also means the relations the layout already
     * loaded are reused.
     */
    private function ownStore(Store $store): Store
    {
        $authStore = StoreContext::store();

        abort_unless($authStore && (int) $store->id === (int) $authStore->id, 404);

        return $authStore;
    }

    /** Why a toggle may not be applied, or null when it may. */
    private function toggleRefusal(Store $store, ?string $menu, mixed $status): ?string
    {
        if ($menu === 'schedule_order' && ! $this->businessSettingService->value('schedule_order')) {
            return translate('messages.Schedule order disabled warning');
        }

        if ($menu === 'repeat_order' && ! $this->businessSettingService->value('repeat_order_status')) {
            return translate('messages.Repeat order is turned off by admin');
        }

        if ($status == 0 && (($menu === 'delivery' && $store->take_away == 0) || ($menu === 'take_away' && $store->delivery == 0))) {
            return translate('messages.Can not disable both take away and delivery');
        }

        if ($status == 0 && (($menu === 'veg' && $store->non_veg == 0) || ($menu === 'non_veg' && $store->veg == 0))) {
            return translate('messages.Veg non veg disable warning');
        }

        if ($menu === 'announcement' && $status == 1 && ! isset($store->announcement_message)) {
            return translate('messages.You need to add announcement message first');
        }

        if ($menu === 'delivery' && $status == 1 && ! $store->homeDeliveryAllowed()) {
            return translate('messages.Permission denied');
        }

        if ($menu === 'free_delivery' && $this->noSelfDeliveryPlan($store)) {
            return 'free_delivery';
        }

        return null;
    }

    private function noSelfDeliveryPlan(Store $store): bool
    {
        return ($store->store_business_model == 'subscription' && $store?->store_sub?->self_delivery == 0)
            || $store->store_business_model == 'unsubscribed';
    }

    private function settingsSaved(Store $store): RedirectResponse
    {
        Toastr::success($this->isRentalProvider($store)
            ? translate('messages.Provider settings updated')
            : translate('messages.Store settings updated'));

        return back();
    }

    private function isRentalProvider(Store $store): bool
    {
        return $store->module->module_type == 'rental' && addon_published_status('Rental');
    }

    private function schedulePane(): JsonResponse
    {
        // Reloaded: a slot on the common hours is written through VendorSettingsService, after the
        // layout already loaded this store's schedules.
        $store = StoreContext::store()->load('schedules');

        return response()->json([
            'view' => view('vendor-views.business-settings.partials._schedule', compact('store'))->render(),
        ]);
    }
}
