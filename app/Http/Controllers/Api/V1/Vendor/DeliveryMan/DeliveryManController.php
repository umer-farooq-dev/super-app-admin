<?php

namespace App\Http\Controllers\Api\V1\Vendor\DeliveryMan;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\DeliveryMan\DeliveryManIdRequest;
use App\Http\Requests\Vendor\DeliveryMan\DeliveryManSearchRequest;
use App\Http\Requests\Vendor\DeliveryMan\DeliveryManStatusRequest;
use App\Http\Requests\Vendor\DeliveryMan\DeliveryManStoreRequest;
use App\Http\Requests\Vendor\DeliveryMan\DeliveryManUpdateRequest;
use App\Http\Resources\Vendor\DeliveryMan\DeliveryManResource;
use App\Services\DeliveryMan\DeliveryManService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\Request;

class DeliveryManController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(protected DeliveryManService $deliveryManService)
    {
        // Couriers are the vendor's (decision #33): available once any of the vendor's stores
        // runs its own delivery, whichever store -- if any -- the request names.
        $this->middleware(function (Request $request, \Closure $next) {
            if ($this->deliveryManService->eligibleStores(StoreContext::vendor()?->id)->isEmpty()) {
                return $this->errorResponse(config('response.forbidden_403'), translate('messages.Permission denied'), 'unauthorized');
            }

            return $next($request);
        });
    }

    public function index(Request $request): JsonResponse
    {
        $deliveryMen = $this->deliveryManService->getList(
            $this->vendorFilters(),
            $this->pageParams($request)
        );

        return $this->responseFormatter(config('response.default_200'), [
            'data' => DeliveryManResource::renderList($deliveryMen),
            'pagination' => $this->paginateFormatter($deliveryMen),
        ]);
    }

    public function search(DeliveryManSearchRequest $request): JsonResponse
    {
        $deliveryMen = $this->deliveryManService->searchList($request->filters(), $this->pageParams($request));

        return $this->pagedResponse($deliveryMen, DeliveryManResource::class);
    }

    public function show(DeliveryManIdRequest $request): JsonResponse
    {
        $deliveryMan = $this->deliveryManService->find($request->input('delivery_man_id'), $this->vendorFilters());

        if (! $deliveryMan) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'delivery_man_id');
        }

        return $this->responseFormatter(config('response.default_200'), (new DeliveryManResource($deliveryMan))->toArray($request));
    }

    /**
     * Add a courier to the vendor, in one zone: they carry the orders of every self-delivery
     * store of the vendor there (decision #33). No store list is taken.
     */
    public function store(DeliveryManStoreRequest $request): JsonResponse
    {
        $this->deliveryManService->create($request->payload() + ['vendor_id' => StoreContext::vendor()?->id]);

        return $this->responseFormatter(
            ['message' => translate('Added successfully')] + config('response.default_store_201')
        );
    }

    public function update(DeliveryManUpdateRequest $request, mixed $id): JsonResponse
    {
        if (! $this->deliveryManService->update($id, $request->payload(), $this->vendorFilters())) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'delivery_man_id');
        }

        return $this->responseFormatter(
            ['message' => translate('Updated successfully')] + config('response.default_update_200')
        );
    }

    public function updateStatus(DeliveryManStatusRequest $request): JsonResponse
    {
        if (! $this->deliveryManService->updateStatus($request->input('delivery_man_id'), $request->input('status'), $this->vendorFilters())) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'delivery_man_id');
        }

        return $this->responseFormatter(
            ['message' => translate('messages.deliveryman_status_updated')] + config('response.default_update_200')
        );
    }

    public function destroy(DeliveryManIdRequest $request): JsonResponse
    {
        if ($this->deliveryManService->hasRideHistory($request->input('delivery_man_id'))) {
            return $this->errorResponse(
                config('response.forbidden_403'),
                translate('This delivery man has rides on record and cannot be deleted'),
                'delivery_man_id',
            );
        }

        if (! $this->deliveryManService->delete($request->input('delivery_man_id'), $this->vendorFilters())) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'delivery_man_id');
        }

        return $this->responseFormatter(
            ['message' => translate('Deleted successfully')] + config('response.default_delete_200')
        );
    }

    private function vendorFilters(): array
    {
        return ['vendor_id' => StoreContext::vendor()?->id];
    }
}
