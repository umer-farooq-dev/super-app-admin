<?php

namespace App\Http\Controllers\Vendor\Business;

use App\Services\Order\OrderService;
use App\Services\System\ModuleService;
use App\Services\Vendor\BusinessOverviewService;
use App\Services\Vendor\VendorLayoutService;
use App\Services\Zone\ZoneService;
use App\Services\System\CurrencyService;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use App\Http\Requests\Vendor\Business\BusinessStoreRequest;
use App\Models\Module;
use App\Models\Order;
use App\Models\Store;
use App\Models\SubscriptionPackage;
use App\Models\Zone;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\Store\StorePlanService;
use App\Services\Store\StoreService;
use App\Services\Store\StoreWalletService;
use App\Services\Order\OrderTransactionService;
use App\Services\System\BusinessSettingService;
use App\Services\Zone\ModuleZoneService;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use App\Services\System\DateTimeFormatService;

/**
 * Store Management at the Business level (multi-store plan, Phase 5): the vendor's stores, their
 * requests, and adding one — details first, then its business plan (decisions #12–#15). A store
 * the vendor adds waits for the admin; its plan is charged now and runs from approval.
 */
class StoreController extends BaseController
{
    /** Order statuses that block deleting a store, as on the admin side. */
    private const RUNNING_ORDERS = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'];

    /** Where the half-filled Add New Store form waits while the vendor picks a business model. */
    private const DRAFT_KEY = 'vendor_store_draft';

    /** How long after approval a store still counts as new, for the details page's welcome ribbon. */
    private const ACTIVE_BANNER_DAYS = 30;

    public function __construct(
        private readonly StoreService $storeService,
        protected CurrencyService $currencyService,
        protected BusinessSettingService $businessSettingService,
        protected ZoneService $zoneService,
        protected ModuleService $moduleService,
        protected OrderService $orderService,
        protected BusinessOverviewService $overviewService,
    ) {}

    public function index(?Request $request): View
    {
        $stores = $this->storeService->approvedListForVendor(
            StoreContext::vendor()->id,
            $request->input('search'),
            (int) config('default_pagination'),
        );

        return view('vendor-views.business.stores.index', [
            'stores' => $stores,
            'rows' => $this->listRows($stores, withPlan: true),
        ]);
    }

    /** Stores waiting for the admin. Denied ones are not the vendor's to act on (Vendor-23). */
    public function requests(Request $request): View
    {
        $stores = $this->storeService->approvalRequestListForVendor(
            StoreContext::vendor()->id,
            $request->input('search'),
            (int) config('default_pagination'),
        );

        return view('vendor-views.business.stores.requests', ['stores' => $stores, 'rows' => $this->listRows($stores)]);
    }

    public function create(): View
    {
        return view('vendor-views.business.stores.form', $this->formData(null));
    }

    /**
     * The business types available in a zone. A store in a module its zone does not serve could
     * never be reached by a customer -- AdminStoreAddRequest::placementErrors() rejects the pair --
     * so the form asks for the zone first and offers only what that zone connects to.
     */
    public function modules(Request $request): JsonResponse
    {
        return response()->json($this->modulesForZone($request['zone_id'])
            ->map(fn (Module $module) => ['id' => $module->id, 'name' => $module->module_name, 'type' => $module->module_type])
            ->values());
    }

    /**
     * Step one does NOT create the store. A store with no business model cannot trade and has
     * nothing for the admin to judge, so it is not a store yet and must not sit in the admin's
     * requested list -- the vendor commits to commission or a plan first, and the store is
     * created at that moment (multi-store plan, decision #12).
     *
     * The form is held in the session instead. Its three images cannot be held that way, so they
     * go to disk now and only their names travel; submitting the form again replaces them.
     */
    public function store(Request $request): JsonResponse
    {
        if ($errors = $this->validationErrors($request, null)) {
            return response()->json(['errors' => $errors]);
        }

        $previous = (array) session(self::DRAFT_KEY.'.files', []);

        session([self::DRAFT_KEY => [
            'input' => $request->except(['logo', 'cover_photo', 'tin_certificate_image', '_token']),
            'files' => $this->storeService->uploadVendorFormFiles($request, $previous),
        ]]);

        return response()->json(['redirect' => route('vendor.business.stores.plan-draft')]);
    }

    /** Step two for a store that does not exist yet: the plan the vendor has to pick first. */
    public function planDraft(): View|RedirectResponse
    {
        $draft = session(self::DRAFT_KEY);

        if (! $draft) {
            return redirect()->route('vendor.business.stores.create');
        }

        return view('vendor-views.business.stores.plan', $this->planView($this->draftStore($draft), null));
    }

    /**
     * The choice is checked, THEN the store is created, then the plan is applied. In that order:
     * a refused choice leaves nothing behind, and a store only ever exists with a model attached.
     */
    public function saveDraftPlan(Request $request): RedirectResponse
    {
        $draft = session(self::DRAFT_KEY);

        if (! $draft) {
            return redirect()->route('vendor.business.stores.create');
        }

        $planService = app(StorePlanService::class);
        $error = $planService->validateChoice($this->draftStore($draft), $request['business_plan'], $request['package_id'], $request['payment']);

        if ($error) {
            Toastr::error($error);

            return back();
        }

        $store = $this->storeService->createByVendor(
            StoreContext::vendor(),
            new Request($draft['input']),
            $draft['files'] ?? []
        );

        session()->forget(self::DRAFT_KEY);

        $result = $planService->choose($store, $request['business_plan'], $request['package_id'], $request['payment'],
            route('vendor.business.stores.show', $store->id));

        if (isset($result['error'])) {
            Toastr::error($result['error']);

            return redirect()->route('vendor.business.stores.plan', $store->id);
        }

        return isset($result['redirect']) ? redirect()->away($result['redirect']) : $this->planSaved($store);
    }

    /** An unsaved Store carrying just enough of the draft for the plan step to read. */
    private function draftStore(array $draft): Store
    {
        $store = new Store;
        $store->vendor_id = StoreContext::vendor()?->id;
        $store->module_id = $draft['input']['module_id'] ?? null;
        $store->store_business_model = 'none';

        return $store;
    }

    /** Step two: subscription or commission, the same choices the admin offers (decision #12). */
    /**
     * The plan step, reachable from the requested list for as long as the store is waiting: it
     * opens on whatever was picked before so the vendor can see it, rather than bouncing back
     * once a plan exists.
     */
    public function plan(Store $store): View|RedirectResponse
    {
        $this->authorizeStore($store);
        $store->load('store_sub');

        return view('vendor-views.business.stores.plan', $this->planView($store, $store));
    }

    /**
     * The plan step's data. $saved is the store when one exists and null while it is still a
     * draft -- it is what the form posts to and what the Back link returns to, and it is the only
     * difference between the two.
     */
    private function planView(Store $store, ?Store $saved): array
    {
        $options = app(StorePlanService::class)->options($store);
        $packages = $options['packages'];

        return [
            'store' => $saved,
            'formAction' => $saved
                ? route('vendor.business.stores.save-plan', $saved->id)
                : route('vendor.business.stores.save-draft-plan'),
            'backUrl' => $saved
                ? route('vendor.business.stores.show', $saved->id)
                : route('vendor.business.stores.create'),
            'chosenPlan' => $store->store_business_model === 'none' ? null : $store->store_business_model,
            'chosenPackageId' => (int) ($store->store_sub?->package_id ?? $store->package_id),
            'packages' => $packages->map(fn ($package) => $this->planCard($package, $this->currencyService->format($package->price)))->all(),
            'subscriptionOn' => $options['subscription_on'],
            'commissionOn' => $options['commission_on'],
            'commission' => (float) $options['commission'],
            'freeTrial' => $options['free_trial'],
            'walletBalance' => $options['wallet_balance'],
            'walletBalanceLabel' => $options['wallet_balance'] === null ? null : $this->currencyService->format($options['wallet_balance']),
            'paymentMethods' => $options['payment_methods'],
        ];
    }

    /** One plan card's worth of data, ready to print. */
    private function planCard(mixed $package, string $price): array
    {
        $features = [
            translate('Max Order').' ('.($package->max_order === 'unlimited' ? translate('Unlimited') : $package->max_order).')',
            translate('Max Item').' ('.($package->max_product === 'unlimited' ? translate('Unlimited') : $package->max_product).')',
        ];

        foreach (['mobile_app' => 'Mobile App', 'chat' => 'Chat', 'review' => 'Reviews'] as $flag => $label) {
            if ($package->{$flag}) {
                $features[] = translate($label);
            }
        }

        return [
            'id' => $package->id,
            'name' => $package->package_name,
            'price' => $price,
            'validity' => $package->validity,
            'features' => $features,
        ];
    }

    public function savePlan(Request $request, Store $store): RedirectResponse
    {
        $this->authorizeStore($store);

        // The step is reachable again from the requested list, so a second submit lands here.
        // Swapping a plan that was already paid for is a money question -- what happens to the
        // charge already taken -- so it is refused in words rather than with a 404.
        if ($store->store_business_model !== 'none') {
            Toastr::error(translate('messages.A business plan was already chosen for this store'));

            return back();
        }

        $result = app(StorePlanService::class)->choose($store, $request['business_plan'], $request['package_id'], $request['payment'],
            route('vendor.business.stores.show', $store->id));

        if (isset($result['error'])) {
            Toastr::error($result['error']);

            return back();
        }

        return isset($result['redirect']) ? redirect()->away($result['redirect']) : $this->planSaved($store);
    }

    public function show(Request $request, Store $store): View
    {
        $this->authorizeStore($store);

        // A gateway payment for the plan returns here with ?flag= (ProcessorTrait::paymentResponse).
        if ($request['flag'] === 'success') {
            Toastr::success(translate('messages.Store request sent. The admin will review it.'));
        }

        $store->load(['zone', 'module', 'discount', 'storage', 'store_sub_update_application.package']);

        // The rating column holds counts per star, five down to one.
        $stars = $store->rating;
        $votes = array_sum($stars);

        // A Rental / Service provider takes trips or bookings, not orders.
        $counts = $store->isProvider() ? $this->overviewService->providerCardCounts($store)
            : $this->orderService->storeCardCounts($store->id, self::RUNNING_ORDERS) + ['earning' => app(OrderTransactionService::class)->storeWalletSummary($store->id)['total_earning']];
        $plan = $store->store_sub_update_application;
        $discount = $store->discount;

        return view('vendor-views.business.stores.show', [
            'store' => $store,
            'labels' => $this->detailLabels($store),
            // No plan yet -- most often a plan whose payment was never completed. The page offers
            // the plan step until one is chosen.
            'needsPlan' => $store->store_business_model === 'none',
            // The welcome ribbon's own advice -- "before you begin taking orders" -- stops applying
            // once the store has begun, and a store approved a month ago is not newly active
            // either. Both reads are free: $counts is computed just above and approved_at is on the
            // row. Nothing is stored and there is nothing to dismiss, so an older store simply
            // never shows it. approved_at is not in Store::$casts, hence the parse.
            'isNewlyActive' => $counts['total'] === 0
                && $store->approved_at
                && Carbon::parse($store->approved_at)->gt(now()->subDays(self::ACTIVE_BANNER_DAYS)),
            'rating' => $votes ? number_format(round(array_sum(array_map(fn ($count, $i) => $count * (5 - $i), $stars, array_keys($stars))) / $votes, 1), 1) : '0.0',
            'stats' => $this->stats($store, $counts),
            'planLabel' => $this->planLabel($store, $plan),
            'createdAt' => app(DateTimeFormatService::class)->date($store->created_at),
            'tinExpiry' => $store->tin_expire_date ? app(DateTimeFormatService::class)->date($store->tin_expire_date) : translate('messages.N/A'),
            'tinIcon' => $this->tinCertificateIcon($store->tin_certificate_image),
            // `min_purchase` and `max_discount` used to be joined with a dash under one
            // "Purchase conditions" heading, which read as a price band the discount applied
            // between. They are two unrelated settings -- spend at least X, and the discount is
            // capped at Y -- so they get a row each. `max_discount` only caps a percentage, which
            // is why the coupon rules exclude it unless the type is percent, so a flat discount
            // does not show it at all.
            'discountRows' => $discount ? array_values(array_filter([
                [translate('Discount amount'), $this->discountLabel($discount->discount, $discount->discount_type)],
                [translate('Min purchase'), $this->currencyService->format($discount->min_purchase)],
                $discount->discount_type === 'percent'
                    ? [translate('Max discount'), $this->currencyService->format($discount->max_discount)]
                    : null,
                [translate('Discount duration'), app(DateTimeFormatService::class)->date($discount->start_date).' - '.app(DateTimeFormatService::class)->date($discount->end_date)],
            ])) : [],
        ]);
    }

    /**
     * A percentage reads as `10%`, an amount as money. The screen formatted both as money, so every
     * percentage discount was shown as a cash figure -- on this dataset that is all of them.
     *
     * Same shape as `TempProductService::discountLabel()` and the item view blade, including the
     * trimmed trailing zeros, so `10.00` reads as `10%`. The logic is small and now lives in three
     * places; worth pulling into one if a fourth appears.
     */
    private function discountLabel(mixed $discount, ?string $type): string
    {
        return $type === 'percent'
            ? rtrim(rtrim(number_format((float) $discount, 2, '.', ''), '0'), '.').'%'
            : $this->currencyService->format($discount);
    }

    /** What the store pays under, spelled out for the details page. */
    /** The details page's four counters, worded for what the store takes: orders, trips or bookings. */
    private function stats(Store $store, array $counts): array
    {
        $labels = match ($store->module_type) {
            'rental' => [translate('Total Trip'), translate('Ongoing Trip'), translate('Completed')],
            'service' => [translate('Total Booking'), translate('Ongoing Booking'), translate('Completed')],
            default => [translate('Total Order'), translate('Ongoing Order'), translate('Delivered')],
        };

        return [
            ['label' => $labels[0], 'tone' => 'total', 'value' => $counts['total']],
            ['label' => $labels[1], 'tone' => 'ongoing', 'value' => $counts['ongoing']],
            ['label' => $labels[2], 'tone' => 'delivered', 'value' => $counts['delivered']],
            ['label' => translate('Total Earning'), 'tone' => 'earning', 'value' => $this->currencyService->format($counts['earning'])],
        ];
    }

    /** The page's own wording: a Rental or Service store is a "provider" to its vendor. */
    private function detailLabels(Store $store): array
    {
        return $store->isProvider() ? [
            'title' => translate('Provider Details'),
            'delete' => translate('Delete Provider'),
            'deleteTitle' => translate('This deletes everything in it'),
            'deleteConfirm' => translate('Everything it holds goes with it: what you sell, plus coupons, ads, categories, reviews and wishlist entries. Past orders and payment records are kept. Plan time you paid for and did not use goes back to your wallet. This cannot be undone.'),
            'deleteConfirmButton' => translate('Continue anyway'),
            'deleteCancelButton' => translate('Cancel'),
            'reviewing' => translate("Hi! We're currently reviewing your provider request. Once everything is set, we'll send you an email to the address you provided during sign-up."),
            'active' => translate('Welcome! Your provider is active now.'),
            'closed' => translate('Provider temporarily closed'),
            'manage' => translate('Manage provider'),
        ] : [
            'title' => translate('Store Details'),
            'delete' => translate('Delete Store'),
            'deleteTitle' => translate('This deletes everything in it'),
            'deleteConfirm' => translate('Everything it holds goes with it: what you sell, plus coupons, ads, categories, reviews and wishlist entries. Past orders and payment records are kept. Plan time you paid for and did not use goes back to your wallet. This cannot be undone.'),
            'deleteConfirmButton' => translate('Continue anyway'),
            'deleteCancelButton' => translate('Cancel'),
            'reviewing' => translate("Hi! We're currently reviewing your store request. Once everything is set, we'll send you an email to the address you provided during sign-up."),
            'active' => translate('Welcome! Your store is active now.'),
            // The same words the Status toggle toasts when the vendor flips it (StoreController::active).
            'closed' => translate('messages.Store temporarily closed'),
            'manage' => translate('Manage store'),
        ];
    }

    private function planLabel(Store $store, mixed $plan): string
    {
        return match ($store->store_business_model) {
            'subscription' => $plan?->package?->package_name ?? translate('Subscription'),
            'commission' => translate('Commission Base').' ('.($store->comission ?? $this->businessSettingService->value('admin_commission')).'%)',
            default => translate('Not chosen yet'),
        };
    }

    /**
     * The certificate may be a pdf, a word file or a picture; the details row shows the matching
     * mark so the kind reads at a glance.
     */
    private function tinCertificateIcon(?string $file): string
    {
        return match (strtolower(pathinfo((string) $file, PATHINFO_EXTENSION))) {
            'pdf' => asset('public/assets/admin/svg/brands/pdf.svg'),
            'doc', 'docx' => asset('public/assets/admin/svg/brands/word.svg'),
            'jpg', 'jpeg', 'png', 'gif', 'webp' => asset('public/assets/admin/img/svg/picture.svg'),
            default => asset('public/assets/admin/img/document.svg'),
        };
    }

    /** Open or closed for customers; a store under review has nothing to open (decision #32). */
    public function active(Store $store): RedirectResponse
    {
        $this->authorizeStore($store);

        if (! $store->isApproved()) {
            Toastr::warning(translate('messages.This store is under review'));

            return back();
        }

        $store->active = ! $store->active;
        $store->save();
        Toastr::success($store->active ? translate('messages.Store opened') : translate('messages.Store temporarily closed'));

        return back();
    }

    public function destroy(Store $store): RedirectResponse
    {
        $this->authorizeStore($store);
        $wasApproved = $store->isApproved();

        if ($error = $this->storeService->deleteByVendor($store)) {
            Toastr::warning($error);

            return back();
        }

        if ((int) session(StoreContext::SESSION_KEY) === $store->id) {
            StoreContext::selectBusiness();
        }

        Toastr::success(translate('messages.Store removed'));

        // Back to the list the store was in. The requested list is where a pending or denied store
        // is deleted from, and sending the vendor to the approved list instead looked like the
        // store had moved rather than gone (Vendor-10/21). Read before the row is gone: the
        // service deletes it, so $store holds the last known status.
        return redirect()->route($wasApproved
            ? 'vendor.business.stores.index'
            : 'vendor.business.stores.requests');
    }

    private function planSaved(Store $store): RedirectResponse
    {
        Toastr::success(translate('messages.Store request sent. The admin will review it.'));

        return redirect()->route('vendor.business.stores.show', $store->id);
    }

    private function formData(?Store $store): array
    {
        $languages = (array) ($this->businessSettingService->value('language') ?? []);
        $translations = $store?->translations ?? collect();

        // "30-40 min" is stored as one string; the form edits the three parts separately.
        [$minTime, $rest] = array_pad(explode('-', (string) $store?->delivery_time, 2), 2, '');
        [$maxTime, $timeType] = array_pad(explode(' ', trim($rest), 2), 2, 'min');

        $languageLabels = $this->businessSettingService->languageLabels($languages);

        return [
            'store' => $store,
            'zones' => $this->zoneService->getActiveBasicList(),
            'modules' => $this->modulesForZone($store?->zone_id),
            'languages' => array_map(fn ($lang) => [
                'code' => $lang,
                'label' => $languageLabels[$lang] ?? $lang,
                'name' => $translations->where('key', 'name')->firstWhere('locale', $lang)?->value,
                'address' => $translations->where('key', 'address')->firstWhere('locale', $lang)?->value,
            ], $languages),
            'minTime' => $minTime,
            'maxTime' => $maxTime,
            'timeType' => $timeType,
            // The time label follows the business type, in the admin's words: a rental is
            // picked up, a service is done, everything else is delivered. The form swaps it when
            // the type is picked.
            'timeLabels' => self::timeLabels(),
            'timeLabel' => self::timeLabels()[$store?->module?->module_type] ?? self::timeLabels()['default'],
            // Rental only: the zones a customer may pick the vehicle up from (stores.pickup_zone_id).
            'pickupZoneIds' => array_map('intval', (array) json_decode((string) $store?->pickup_zone_id, true)),
            'isRental' => $store?->module?->module_type === 'rental',
            'defaultLocation' => $this->businessSettingService->value('default_location') ?? '',
        ];
    }

    private static function timeLabels(): array
    {
        return [
            'default' => translate('Approximate delivery time'),
            'rental' => translate('Approximate pickup time'),
            'service' => translate('Approximate service time'),
        ];
    }

    /**
     * Active modules of a business type the vendor may open, limited to the ones the zone is
     * connected to. No zone yet means nothing to offer.
     */
    private function modulesForZone(mixed $zoneId): Collection
    {
        return $this->moduleService->connectedActiveForZone($zoneId, BusinessStoreRequest::moduleTypes());
    }

    /**
     * The per-store strings a list prints, keyed by store id so each row looks its own up.
     * The plan columns are built only for the lists that show them -- the requested list does
     * not, and does not eager-load the subscription the plan string would need.
     */
    private function listRows(mixed $stores, bool $withPlan = false): array
    {
        $rows = [];
        // The same counter the header switcher uses, so a store cannot show one catalogue size
        // here and another there (Vendor-36/40). `items_count` was printed for every store, which
        // is 0 for a rental provider and a service store and the master list for a pharmacy one.
        $catalogue = app(VendorLayoutService::class)->catalogueCounts(collect($stores->items()));
        // A provider's `orders_count` is always 0: its sales are trips or bookings.
        $providerSales = $this->overviewService->providerSaleCounts(collect($stores->items())->filter->isProvider()->pluck('id')->all());

        foreach ($stores as $store) {
            // Clipped to what the name column holds.
            $row = [
                'name' => Str::limit($store->name, 28),
                'createdAt' => app(DateTimeFormatService::class)->date($store->created_at),
                'catalogue' => $catalogue[$store->id]['count'] ?? 0,
                'catalogueLabel' => $catalogue[$store->id]['label'] ?? translate('Items'),
                'orders' => $store->isProvider() ? ($providerSales[$store->id] ?? 0) : (int) $store->orders_count,
            ];

            if ($withPlan) {
                $package = $store->store_sub_update_application?->package;

                $row['plan'] = $store->store_business_model === 'subscription'
                    ? ($package?->package_name ?? translate('Subscription'))
                    : translate('Commission');
                $row['planNote'] = $store->store_business_model === 'subscription'
                    ? ($package ? $this->currencyService->format($package->price).' / '.$package->validity.' '.translate('days') : null)
                    : ($store->comission ?? $this->businessSettingService->value('admin_commission')).'%';
            }

            $rows[$store->id] = $row;
        }

        return $rows;
    }

    private function validationErrors(Request $request, ?Store $store): array
    {
        return BusinessStoreRequest::errorsFor($request, $store);
    }

    private function authorizeStore(Store $store): void
    {
        abort_unless(StoreContext::canAccess($store->id), 404);
    }
}
