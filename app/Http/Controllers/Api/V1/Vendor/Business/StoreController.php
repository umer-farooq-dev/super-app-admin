<?php

namespace App\Http\Controllers\Api\V1\Vendor\Business;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use App\Http\Requests\Vendor\Business\BusinessStoreRequest;
use App\Http\Resources\Vendor\Business\StoreCardResource;
use App\Models\Store;
use App\Services\Order\OrderTransactionService;
use App\Services\Store\StorePlanService;
use App\Services\Store\StoreService;
use App\Support\Vendor\StoreContext;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\System\BusinessSettingService;
use App\Services\Order\OrderService;
use App\Services\System\ModuleService;
use App\Services\Zone\ZoneService;

/**
 * Store Management in the vendor app (multi-store plan, Phase 7): Store List / Requested List,
 * a store's details, add (details, then the plan step), edit, delete, open/closed. The same rules
 * as the web panel's Business level — StoreService, StorePlanService.
 */
class StoreController extends BaseApiController
{
    use ApiRequestContextTrait;

    private const RUNNING_ORDERS = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'];

    public function __construct(
        private readonly StoreService $storeService,
        private readonly StorePlanService $plans,
    ) {}

    /**
     * ?type=approved (Store List, default) or requested (waiting for the admin); ?search.
     *
     * The requested list is pending only, as the panel's is: a denied store cannot be sent back
     * for review (settled 2026-11-01), so it is not listed to the vendor (Vendor-23).
     */
    public function index(Request $request): JsonResponse
    {
        $requested = $request->query('type') === 'requested';

        $stores = app(StoreService::class)->vendorAppStoresPage($requested, $request->query('search'), $this->perPage($request), $this->page($request));

        return $this->responseFormatter(config('response.default_200'), [
            'type' => $requested ? 'requested' : 'approved',
            'stores' => StoreCardResource::renderList($stores->items()),
            'pagination' => $this->paginateFormatter($stores),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $store = $this->ownedStore($request);
        $store->loadMissing(['zone:id,name', 'store_sub_update_application.package', 'discount', 'storeConfig']);
        $orders = app(OrderService::class)->vendorAppStoreOrdersBase($store->id);
        $plan = $store->store_sub_update_application;
        $ratings = $this->storeService->calculateRating($store->rating);

        return $this->responseFormatter(config('response.default_200'), (new StoreCardResource($store))->toArray($request) + [
            'avg_rating' => (float) $ratings['rating'],
            'rating_count' => (int) $ratings['total'],
            'positive_rating' => (float) $ratings['positive_rating'],
            // Count per star, 5 down to 1.
            'ratings' => $store->rating,
            'zone_name' => $store->zone?->name,
            'latitude' => $store->latitude,
            'longitude' => $store->longitude,
            'delivery_time' => $store->delivery_time,
            'tin' => $store->tin,
            'tin_expire_date' => $store->tin_expire_date,
            'tin_certificate_image_full_url' => $store->tin_certificate_image_full_url ?? null,
            'business_plan' => [
                'model' => $store->store_business_model,
                'package_name' => $plan?->package?->package_name,
                // Null while the store waits for approval: the period starts then (decision #15).
                'expiry_date' => $plan?->expiry_date,
                'commission' => $store->store_business_model === 'commission'
                    ? (float) ($store->comission ?? app(BusinessSettingService::class)->value('admin_commission')) : null,
            ],
            'stats' => [
                'total_orders' => (clone $orders)->count(),
                'ongoing_orders' => (clone $orders)->whereIn('order_status', self::RUNNING_ORDERS)->count(),
                'delivered_orders' => (clone $orders)->where('order_status', 'delivered')->count(),
                'total_earning' => app(OrderTransactionService::class)->storeWalletSummary($store->id)['total_earning'],
            ],
            'discount' => $store->discount,
        ]);
    }

    /** The choices the add/edit form needs: business types and zones. */
    public function formData(): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'modules' => app(ModuleService::class)->vendorAppStoreModules(BusinessStoreRequest::moduleTypes()),
            'zones' => app(ZoneService::class)->vendorAppActiveZones(),
        ]);
    }

    /**
     * Add a store. The business model comes WITH the details, not after them.
     *
     * A store with no business model cannot trade and gives the admin nothing to judge, so one is
     * never created without it (multi-store plan, decision #12). This used to be two calls, and
     * the first of them left exactly such a store in the admin's requested list. The app now
     * collects the plan before it posts: `planOptions` takes a `module_id` so the choices can be
     * shown while the store is still a form.
     *
     * Send the form plus either `business_plan=commission`, or `package_id` + `payment`. A
     * gateway answers with `redirect_link`; the store is made either way, because the payment has
     * to have something to come back to.
     */
    public function store(Request $request): JsonResponse
    {
        if ($errors = $this->validationErrors($request, null)) {
            return $this->responseFormatter(config('response.unprocessable_entity_422'), errors: $errors);
        }

        // Asked of the choice alone, before anything is written: a refused plan leaves no store.
        $error = $this->plans->validateChoice(
            $this->draftStore($request),
            $request->input('business_plan'),
            $request->input('package_id'),
            $request->input('payment')
        );

        if ($error) {
            return $this->errorResponse(config('response.bad_request_400'), $error, 'business_plan');
        }

        $store = $this->storeService->createByVendor($request->input('vendor'), $this->asForm($request));

        $result = $this->plans->choose($store, $request->input('business_plan'), $request->input('package_id'),
            $request->input('payment'), (string) $request->input('callback', ''), 'app');

        if (isset($result['error'])) {
            return $this->errorResponse(config('response.bad_request_400'), $result['error'], 'plan');
        }

        return $this->responseFormatter(config('response.default_store_201'), [
            'store_id' => $store->id,
            'approval_status' => $store->approval_status,
            'store_business_model' => $store->fresh()->store_business_model,
        ] + (isset($result['redirect']) ? ['redirect_link' => $result['redirect']] : []));
    }

    /** An unsaved Store carrying just enough of the form for the plan rules to read. */
    private function draftStore(Request $request): Store
    {
        $store = new Store;
        $store->vendor_id = $request->input('vendor')?->id;
        $store->module_id = $request->input('module_id');
        $store->store_business_model = 'none';

        return $store;
    }

    public function update(Request $request): JsonResponse
    {
        $store = $this->ownedStore($request);

        if ($errors = $this->validationErrors($request, $store)) {
            return $this->responseFormatter(config('response.unprocessable_entity_422'), errors: $errors);
        }

        // A denied store goes back for review on save (decision #5).
        $store = $this->storeService->updateByVendor($store, $this->asForm($request));

        return $this->responseFormatter(config('response.default_200'), [
            'store_id' => $store->id,
            'approval_status' => $store->approval_status,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $store = $this->ownedStore($request);

        if ($error = $this->storeService->deleteByVendor($store)) {
            return $this->errorResponse(config('response.forbidden_403'), $error, 'running_orders');
        }

        return $this->responseFormatter(config('response.default_delete_200'));
    }

    /** Open / closed; not while the store is under review (decision #32). */
    public function toggleActive(Request $request): JsonResponse
    {
        $store = $this->ownedStore($request);

        if (! $store->isApproved()) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.This store is under review'), 'store_under_review');
        }

        $store->active = ! $store->active;
        $store->save();

        return $this->responseFormatter(config('response.default_200'), ['store_id' => $store->id, 'active' => (bool) $store->active]);
    }

    /**
     * The plans on offer. `store_id` for a store that exists; `module_id` for one still being
     * filled in, which is what the add flow uses now that the plan is chosen before the store
     * is created.
     */
    public function planOptions(Request $request): JsonResponse
    {
        $store = $request->filled('store_id') ? $this->ownedStore($request) : $this->draftStore($request);

        return $this->responseFormatter(config('response.default_200'),
            ['store_id' => $store->id] + $this->plans->options($store));
    }

    /**
     * business_plan=commission, or package_id + payment (free_trial | wallet | a gateway, which
     * answers with `redirect_link` and returns to `callback`).
     */
    public function choosePlan(Request $request): JsonResponse
    {
        $store = $this->ownedStore($request);
        $result = $this->plans->choose($store, $request->input('business_plan'), $request->input('package_id'), $request->input('payment'),
            (string) $request->input('callback', ''), 'app');

        if (isset($result['error'])) {
            return $this->errorResponse(config('response.bad_request_400'), $result['error'], 'plan');
        }

        return $this->responseFormatter(config('response.default_200'), isset($result['redirect'])
            ? ['redirect_link' => $result['redirect']]
            : ['store_id' => $store->id, 'store_business_model' => $store->fresh()->store_business_model]);
    }

    private function ownedStore(Request $request): Store
    {
        $id = (int) $request->input('store_id', $request->query('store_id'));
        abort_unless(StoreContext::canAccess($id), 404);

        return app(StoreService::class)->vendorAppFindStore($id);
    }

    /**
     * The app may send name/address as plain strings; the shared form code reads the web form's
     * name[] / address[] / lang[] arrays.
     */
    private function asForm(Request $request): Request
    {
        if (! is_array($request->input('name'))) {
            $request->merge(['name' => [$request->input('name')], 'address' => [$request->input('address')], 'lang' => ['default']]);
        }

        return $request;
    }

    private function validationErrors(Request $request, ?Store $store): array
    {
        $this->asForm($request);

        if ($errors = BusinessStoreRequest::errors($request->all(), $store?->id)) {
            return $errors;
        }

        $moduleId = $store?->module_id ?? (int) $request->input('module_id');

        if ($errors = BusinessStoreRequest::pickupZoneErrors($request->all(), $moduleId)) {
            return $errors;
        }

        return collect(AdminStoreAddRequest::placementErrors($request, $moduleId))
            ->map(fn ($message, $code) => ['code' => $code, 'message' => $message])->values()->all();
    }
}
