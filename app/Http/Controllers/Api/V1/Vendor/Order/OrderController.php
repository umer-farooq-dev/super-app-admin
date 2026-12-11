<?php

namespace App\Http\Controllers\Api\V1\Vendor\Order;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Order\CompletedOrderRequest;
use App\Http\Requests\Vendor\Order\OrderIdRequest;
use App\Http\Requests\Vendor\Order\OrderStatusRequest;
use App\Http\Resources\Common\Order\OrderDetailResource;
use App\Http\Resources\Common\Order\ParcelOrderResource;
use App\Http\Resources\Vendor\Order\OrderResource;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Order\OrderService;
use App\Services\Order\RepeatOrderService;
use App\Support\Settings\BusinessRules;
use App\Traits\Api\ApiRequestContextTrait;
use App\Services\Order\EtaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly OrderService $orderService,
        private readonly EtaService $etaService,
        private readonly RepeatOrderService $repeatOrderService,
    ) {}

    /**
     * Running orders. ?status= one of the chips (pending, confirmed, processing,
     * ready_for_delivery, on_the_way; none = all), ?campaign_only=1; `counts` per chip.
     */
    public function current(Request $request): JsonResponse
    {
        $filters = $this->vendorFilters($request) + [
            'status' => $request->query('status'),
            'campaign_only' => $request->boolean('campaign_only'),
        ];
        $orders = $this->etaService->attach($this->orderService->getVendorCurrentList($filters, $this->pageParams($request)));

        return $this->responseFormatter(config('response.default_200'), [
            'data' => OrderResource::collection($orders),
            'pagination' => $this->paginateFormatter($orders),
            'counts' => $this->orderService->vendorRunningCounts($filters),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->pagedResponse(
            $this->etaService->attach($this->orderService->getVendorAllList($this->vendorFilters($request), $this->pageParams($request))),
            OrderResource::class
        );
    }

    public function completed(CompletedOrderRequest $request): JsonResponse
    {
        return $this->pagedResponse(
            $this->orderService->getVendorCompletedList(
                $this->vendorFilters($request) + ['status' => $request->input('status')],
                $this->pageParams($request)
            ),
            OrderResource::class
        );
    }

    public function canceled(Request $request): JsonResponse
    {
        return $this->pagedResponse(
            $this->orderService->getVendorCanceledList($this->vendorFilters($request), $this->pageParams($request)),
            OrderResource::class
        );
    }

    public function show(OrderIdRequest $request): JsonResponse
    {
        $order = $this->orderService->findForVendor(
            $request->input('order_id'),
            $this->vendorFilters($request),
            ['customer', 'details', 'delivery_man', 'payments', 'orderProDiscount', 'storage', 'module', 'store.storage', 'store.store_sub']
        );

        if (! $order) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'order_id');
        }

        $this->orderService->attachSeriesParent($order, $request->input('order_id'));
        $order->setAttribute('repeat_log', $this->repeatLogFor($order));

        return $this->responseFormatter(config('response.default_200'), new OrderResource($this->etaService->attach($order)));
    }

    public function details(OrderIdRequest $request): JsonResponse
    {
        $result = $this->orderService->findVendorOrderDetails($request->input('order_id'), $this->vendorFilters($request));

        if ($result['status_code'] !== 200) {
            return $this->serviceResponse($result);
        }

        $order = $result['order'];

        if ($result['details'] && app(OrderService::class)->isRepeatContainer($request->input('order_id'))) {
            $result['details'] = $this->repeatOrderService->seriesDetails((int) $request->input('order_id'))->whenEmpty(fn () => $result['details']);
        }

        $extras = [
            'is_guest' => (int) $order->is_guest,
            'pro_discount' => (float) ($order->orderProDiscount?->amount_saved ?? 0),
            'is_editable' => $order->is_editable,
        ];

        if ($result['details']) {
            app(PrescriptionOfferService::class)->labelOrderLines($result['details']);

            return $this->responseFormatter(config('response.default_200'), OrderDetailResource::renderList(
                $result['details'],
                $this->orderService->detailImages($result['details']),
                $extras
            ));
        }

        return $this->responseFormatter(
            config('response.default_200'),
            (new ParcelOrderResource($order, $extras, ['store', 'orderProDiscount', 'order_pro_discount', 'payments']))->toArray($request)
        );
    }

    public function updateStatus(OrderStatusRequest $request): JsonResponse
    {
        if (app(OrderService::class)->isRepeatContainer($request->input('order_id'))) {
            return $this->updateParentStatus($request);
        }

        return $this->serviceResponse(
            $this->orderService->updateStatusForVendor($request->payload(), $request->input('vendor')),
            config('response.default_update_200')
        );
    }

    private function updateParentStatus(OrderStatusRequest $request): JsonResponse
    {
        if (! $this->orderService->findForVendor($request->input('order_id'), $this->vendorFilters($request))) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'order_id');
        }

        if ($request->input('status') === 'canceled' && ! BusinessRules::canceledByStore()) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.You can not cancel a order'), 'status');
        }

        $error = $this->repeatOrderService->updateParentStatus(
            parentId: (int) $request->input('order_id'),
            status: $request->input('status'),
            canceledBy: 'store',
            reason: $request->input('reason'),
            cancelable: RepeatOrderService::STORE_CANCELABLE,
        );

        return $error
            ? $this->errorResponse(config('response.forbidden_403'), $error, 'status')
            : $this->responseFormatter(config('response.default_update_200'));
    }

    public function sendOtp(OrderIdRequest $request): JsonResponse
    {
        return $this->serviceResponse(
            $this->orderService->sendOtpForVendor($request->input('order_id'), $request->input('vendor'))
        );
    }

    private function repeatLogFor(mixed $order): ?array
    {
        return $order->repeat_type ? $this->repeatOrderService->payload(
            $this->repeatOrderService->series($order->repeatRootId(), ['delivery_man']),
            cancelable: BusinessRules::canceledByStore() ? RepeatOrderService::STORE_CANCELABLE : [],
        ) : null;
    }

    public function cancelRepeat(OrderIdRequest $request): JsonResponse
    {
        $order = $this->orderService->findForVendor($request->input('order_id'), $this->vendorFilters($request));

        if (! $order?->repeat_type) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'order_id');
        }

        if (! BusinessRules::canceledByStore()) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.You can not cancel a order'), 'status');
        }

        $series = $this->repeatOrderService->series($order->repeatRootId());

        if ($reason = $this->repeatOrderService->cancelBlockReason($series, RepeatOrderService::STORE_CANCELABLE)) {
            return $this->errorResponse(config('response.forbidden_403'), $reason, 'order_id');
        }

        $canceled = $this->repeatOrderService->cancelSeries($series, canceledBy: 'store', reason: $request->input('reason'), statuses: RepeatOrderService::STORE_CANCELABLE);

        return $this->responseFormatter(
            ['message' => translate('messages.Repeat order canceled')] + config('response.default_200'),
            ['canceled_orders' => $canceled],
        );
    }

    private function vendorFilters(Request $request): array
    {
        return [
            'vendor_id' => $this->vendorId($request),
            // The app's store level names its store; without the header the lists stay vendor-wide.
            'store_id' => $request->hasHeader(\App\Support\Vendor\StoreContext::HEADER) ? $this->vendorStoreId($request) : null,
            'sub_self_delivery' => (bool) $this->vendorStore($request)?->sub_self_delivery,
        ];
    }
}
