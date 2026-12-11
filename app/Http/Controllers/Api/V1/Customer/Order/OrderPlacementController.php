<?php

namespace App\Http\Controllers\Api\V1\Customer\Order;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Customer\Order\CheckoutSummaryRequest;
use App\Http\Requests\Customer\Order\PlaceOrderRequest;
use App\Http\Requests\Customer\Order\SurgePriceRequest;
use App\Http\Resources\Customer\Order\CheckoutSummaryResource;
use App\Jobs\PlaceRepeatOrdersJob;
use App\Listeners\Notifications\SendOrderStatusNotification;
use App\Models\Order;
use App\Models\Store;
use App\Services\Item\PharmacyItemService;
use App\Services\Order\CartService;
use App\Services\Order\OrderService;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Store\StoreConfigService;
use App\Services\Store\StoreService;
use App\Support\Notification\NotificationConfig;
use App\Traits\Order\CartValidationTrait;
use App\Traits\Order\CheckoutSummaryTrait;
use App\Traits\Order\PlaceNewOrderTrait;
use App\Traits\Item\PharmacyBranchTrait;
use App\Traits\Order\POSDeliveryTypeTrait;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use App\Services\System\BusinessSettingService;
use App\Support\JsonArray;
use App\Services\Order\RepeatOrderService;

class OrderPlacementController extends BaseApiController
{
    use PlaceNewOrderTrait;
    use CartValidationTrait;
    // Reaches PlaceNewOrderTrait's own helpers, so the quote runs the pipeline the charge runs.
    use CheckoutSummaryTrait;
    // Only for buildDeliveryOptions() — the POS picker's Standard/Express/Slightly Delay rows,
    // reused so checkout-summary can never show a different window than the POS does.
    use POSDeliveryTypeTrait;
    use PharmacyBranchTrait;

    public function __construct(
        private readonly OrderService $orderService,
        private readonly StoreService $storeService,
        private readonly StoreConfigService $storeConfigService,
        private readonly PharmacyItemService $pharmacyItemService
    ) {}

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        if ($request->filled('prescription_offer_id')) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.Order a prescription offer through the prescription order endpoint'), 'prescription_offer_id');
        }

        if ($request->filled('repeat_type')) {
            return $this->placeRepeatOrder($request);
        }

        return $this->placeOrder($request);
    }

    public function storePrescription(PlaceOrderRequest $request): JsonResponse
    {
        $request->validate([
            'prescription_offer_id' => 'required|integer',
            'prescription_offer_item_ids' => 'required',
        ]);
        $this->withRequestCoverage($request);

        return $this->placeOrder($request);
    }

    private function placeOrder(PlaceOrderRequest $request): JsonResponse
    {
        $deliveryType = $this->orderService->resolveDeliveryType($request->input('delivery_type'));

        if ($deliveryType) {
            $request->merge(['delivery_type' => $deliveryType]);
        }

        return $this->envelope($this->placeNewOrder($request), config('response.default_store_201'));
    }

    private function placeRepeatOrder(PlaceOrderRequest $request): JsonResponse
    {
        if (is_string($request->input('dates'))) {
            $request->merge(['dates' => json_decode($request->input('dates'), true)]);
        }

        if ($errors = app(RepeatOrderService::class)->scheduleErrors($request->all())) {
            return $this->responseFormatter(config('response.unprocessable_entity_422'), errors: $errors);
        }

        if (! $this->isPharmacyCustomer() || ! auth('api')->id() || $request->boolean('partial_payment')) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Repeat order is available only for logged in pharmacy cash on delivery orders'), 'repeat_type');
        }

        if (! app(BusinessSettingService::class)->value('repeat_order_status') || ! ($this->storeConfigService->repeatOrderSetting($request->input('store_id')) ?? 1)) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Repeat order is turned off for this store'), 'repeat_type');
        }

        if ($this->repeatCartLines($request)->contains(fn ($line) => filled($line['item_campaign_id'] ?? null))) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.Campaign items cannot be added to a repeat order'), 'cart');
        }

        $dates = collect($request->input('dates'))->map(fn ($date) => Carbon::parse($date)->toDateTimeString())->unique()->sort()->values();

        $store = $this->storeService->findWithSubscription($request->input('store_id'));
        $remaining = $store?->is_valid_subscription && $store->store_sub && $store->store_sub->max_order != 'unlimited' ? (int) $store->store_sub->max_order : null;

        if ($remaining !== null && $remaining > 0 && $remaining < $dates->count()) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.This store can accept only :count more orders', ['count' => $remaining]), 'order-confirmation-error');
        }

        $closedDays = $dates->filter(fn ($date) => ! $this->storeService->findWithOpenStateAt($request->input('store_id'), Carbon::parse($date))?->open)->count();

        if ($store && $closedDays > 0) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Store is closed on :count of the selected days', ['count' => $closedDays]), 'order_time');
        }

        if (NotificationConfig::workerRunning()) {
            return $this->queueRepeatOrder($request, $store, $dates);
        }

        $input = $request->input();
        $orderIds = [];
        $first = null;

        DB::beginTransaction();

        $container = $this->newRepeatContainer($store, $request, $dates);

        foreach ($dates as $index => $date) {
            $request->replace(array_merge($input, [
                'schedule_at' => $date,
                'monthly_subscribe' => $index === 0 && $request->boolean('monthly_subscribe'),
            ]));

            $request->attributes->set('repeat_series', ['index' => $index, 'count' => $dates->count()]);
            $response = $this->placeOrder($request);

            if ($response->getStatusCode() >= 300) {
                DB::rollBack();

                return $response;
            }

            $orderIds[] = (int) $response->getData(true)['content']['order_id'];
            $first ??= $response;
        }

        foreach ($orderIds as $index => $orderId) {
            $this->orderService->attachToRepeatSeries($orderId, $input['repeat_type'], $container->id, $index);
        }

        $this->fillRepeatContainer($container, $orderIds[0], count($orderIds));

        DB::commit();

        $this->notifyRepeatPlaced($container);
        $this->clearRepeatCart($input);

        return $this->responseFormatter(config('response.default_store_201'), [
            'order_id' => $container->id,
            'total_ammount' => (float) $container->order_amount,
        ] + $first->getData(true)['content'] + [
            'repeat_type' => $input['repeat_type'],
            'order_ids' => $orderIds,
            'total_orders' => count($orderIds),
        ]);
    }

    private function newRepeatContainer(Store $store, PlaceOrderRequest $request, Collection $dates): Order
    {
        return $this->orderService->createRepeatContainer($store, $request->input('order_type'), $request->input('payment_method'), $request->input('repeat_type'), $dates[0]);
    }

    private function fillRepeatContainer(Order $container, int $firstOrderId, int $count): void
    {
        $first = $this->orderService->findIgnoringScopesOrFail($firstOrderId);
        $amounts = ['order_amount', 'coupon_discount_amount', 'store_discount_amount', 'ref_bonus_amount', 'total_tax_amount', 'delivery_charge'];

        $container->forceFill(Arr::except($first->getAttributes(), ['id', 'parent_order_id', 'display_id', 'repeat_type', 'order_status', 'checked', 'dm_tips', 'created_at', 'updated_at', ...$amounts]));

        foreach ($amounts as $amount) {
            $container->{$amount} = (float) $first->{$amount} * $count;
        }

        $container->display_id = (string) $container->id;
        $container->save();
    }

    private function queueRepeatOrder(PlaceOrderRequest $request, Store $store, Collection $dates): JsonResponse
    {
        if (! $this->repeatStockAvailable($request, $dates->count())) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Not enough stock for all repeat orders'), 'stock');
        }

        $deliveryType = $this->orderService->resolveDeliveryType($request->input('delivery_type'));

        if ($deliveryType) {
            $request->merge(['delivery_type' => $deliveryType]);
        }

        $input = $request->except(['user', 'saved_images', 'order_attachment']);
        $request->merge(['schedule_at' => $dates[0]]);
        $request->attributes->set('repeat_series', ['index' => 0, 'count' => $dates->count()]);
        $container = $this->newRepeatContainer($store, $request, $dates);
        $response = $this->placeOrder($request);

        if ($response->getStatusCode() >= 300) {
            $this->orderService->deleteIgnoringScopes($container->id);

            return $response;
        }

        $content = $response->getData(true)['content'];
        $this->orderService->attachToRepeatSeriesAsFirst($content['order_id'], $input['repeat_type'], $container->id);
        $this->fillRepeatContainer($container, (int) $content['order_id'], $dates->count());

        PlaceRepeatOrdersJob::dispatch(
            parentId: $container->id,
            userId: (int) auth('api')->id(),
            input: $input,
            headers: ['HTTP_MODULEID' => $request->header('moduleId'), 'HTTP_ZONEID' => $request->header('zoneId'), 'HTTP_ACCEPT' => 'application/json'],
            dates: $dates->slice(1)->all(),
            count: $dates->count(),
        );

        $this->notifyRepeatPlaced($container);
        $this->clearRepeatCart($input);

        return $this->responseFormatter(config('response.default_store_201'), [
            'order_id' => $container->id,
            'total_ammount' => (float) $container->order_amount,
        ] + $content + [
            'repeat_type' => $input['repeat_type'],
            'order_ids' => [(int) $content['order_id']],
            'total_orders' => $dates->count(),
            'processing' => 'queued',
        ]);
    }

    private function notifyRepeatPlaced(Order $container): void
    {
        // The series is already saved: a failed push must not answer 500, or the customer
        // places it again and gets a duplicate series.
        try {
            app(SendOrderStatusNotification::class)->repeatOrderPlaced($container->fresh(['customer', 'store', 'module']));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function clearRepeatCart(array $input): void
    {
        $itemIds = collect(JsonArray::decode(is_string($input['cart'] ?? null) ? json_decode($input['cart'], true) : ($input['cart'] ?? [])))
            ->pluck('item_id')->filter()->unique()->values()->all();

        if (! $itemIds || filter_var($input['is_buy_now'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        app(CartService::class)->clear([
            'user_id' => auth('api')->id(),
            'is_guest' => 0,
            'module_id' => getModuleId(request()->header('moduleId')),
            'store_id' => $input['store_id'] ?? null,
            'item_ids' => $itemIds,
        ]);
    }

    private function repeatCartLines(PlaceOrderRequest $request): Collection
    {
        return collect(JsonArray::decode(is_string($request['cart']) ? json_decode($request['cart'], true) : $request['cart']))
            ->filter(fn ($line) => is_array($line));
    }

    private function repeatStockAvailable(PlaceOrderRequest $request, int $count): bool
    {
        $lines = $this->repeatCartLines($request)
            ->groupBy(fn ($line) => ($line['item_id'] ?? '').'|'.json_encode($line['variant'] ?? ''));

        foreach ($lines as $group) {
            $line = $group->first();
            $listing = $this->pharmacyItemService->storeListingFor($request['store_id'], $line['item_id'] ?? null);
            $stock = filled($line['variant'] ?? null)
                ? (int) (collect($listing?->variations)->firstWhere('type', $line['variant'])['stock'] ?? 0)
                : (int) ($listing?->stock ?? 0);

            if ($stock < $group->sum('quantity') * $count) {
                return false;
            }
        }

        return true;
    }

    /**
     * §14.4 — everything the checkout page shows, in one call.
     *
     * `get-Tax` and `get-surge-price` remain for shipped clients; this answers both, plus the
     * delivery fee, the Pro benefit and the cashback, against one set of inputs — so the page
     * cannot assemble a total from four calls that each saw a slightly different basket.
     */
    public function checkoutSummary(CheckoutSummaryRequest $request): JsonResponse
    {
        $this->withRequestCoverage($request);
        $result = $this->buildCheckoutSummary($request);

        if ($result['status_code'] !== 200) {
            return $this->responseFormatter(
                $this->statusConfig($result['status_code']),
                errors: $result['errors'],
            );
        }

        return $this->responseFormatter(
            config('response.default_200'),
            new CheckoutSummaryResource($result['summary']),
        );
    }

    public function tax(Request $request): JsonResponse
    {
        return $this->envelope($this->getCalculatedTax($request, skipStockCheck: true, skipPrescriptionCheck: true), config('response.default_200'));
    }

    public function surgePrice(SurgePriceRequest $request): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), $this->getSurgePriceValue(
            $request->input('zone_id'),
            $request->input('module_id'),
            $request->input('date_time')
        ));
    }

    private function withRequestCoverage(Request $request): void
    {
        if (! $request->filled('prescription_offer_id')) {
            return;
        }

        $defaults = app(PrescriptionOfferService::class)->requestCoverage($request->input('prescription_offer_id'), $request->input('latitude'), $request->input('longitude'));

        if ($request->filled('area_id') || $request->filled('zip_code_id')) {
            unset($defaults['area_id'], $defaults['zip_code_id']);
        }

        if ($request->filled('distance')) {
            unset($defaults['distance']);
        }

        if ($request->filled('delivery_instruction')) {
            unset($defaults['delivery_instruction']);
        }

        $request->merge($defaults);
    }

    private function envelope(JsonResponse $legacy, array $success): JsonResponse
    {
        $status = $legacy->getStatusCode();
        $body = $legacy->getData(true);

        if ($status < 400) {
            $message = is_array($body) ? ($body['message'] ?? null) : null;
            unset($body['message']);

            return $this->responseFormatter($message ? ['message' => $message] + $success : $success, $body);
        }

        return $this->responseFormatter($this->statusConfig($status), errors: $this->errorRows($body));
    }

    private function errorRows(mixed $body): array
    {
        $errors = is_array($body) ? ($body['errors'] ?? null) : null;

        if (! is_array($errors)) {
            return [['code' => 'order', 'message' => translate('messages.Failed to place order')]];
        }

        return array_values(array_map(fn ($error) => [
            'code' => data_get($error, 'code', 'order'),
            'message' => data_get($error, 'message'),
        ], $errors));
    }
}
