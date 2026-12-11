<?php

namespace App\Http\Controllers\Api\V1\DeliveryMan\Profile;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\DeliveryMan\Order\OrderIdRequest;
use App\Http\Resources\DeliveryMan\Location\DeliveryHistoryResource;
use App\Services\DeliveryMan\DeliveryHistoryService;
use App\Support\Location\GpsPoints;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Modules\RideShare\Services\User\UserLastLocationService;

class LocationController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(protected DeliveryHistoryService $deliveryHistoryService) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate(['driver_heading' => ['nullable', 'numeric', 'between:0,360']]);

        $deliveryMan = $this->deliveryMan();
        $points = GpsPoints::parse($request->all());
        $newest = GpsPoints::newest($points);

        $this->deliveryHistoryService->record($deliveryMan->id, [
            'longitude' => $newest['longitude'] ?? $request->input('longitude'),
            'latitude' => $newest['latitude'] ?? $request->input('latitude'),
            'driver_heading' => $request->input('driver_heading'),
            'location' => $request->input('location'),
        ]);

        $this->syncRideShareLocation($request, $deliveryMan, $points, $newest);

        return $this->responseFormatter(['message' => translate('Location recorded')] + config('response.default_store_201'));
    }


    public function orderHistory(OrderIdRequest $request): JsonResponse
    {
        $history = $this->deliveryHistoryService->getOrderList([
            'order_id' => $request->input('order_id'),
            'delivery_man_id' => $this->deliveryManId(),
        ], $this->pageParams($request));

        return $this->pagedResponse($history, DeliveryHistoryResource::class);
    }

    public function lastLocation(OrderIdRequest $request): JsonResponse
    {
        $location = $this->deliveryHistoryService->findLastForOrder($request->input('order_id'));

        return $this->responseFormatter(
            config('response.default_200'),
            $location ? (new DeliveryHistoryResource($location))->toArray($request) : null
        );
    }

    private function syncRideShareLocation(Request $request, mixed $deliveryMan, array $points, ?array $newest): void
    {
        if (! addon_published_status('RideShare')
            || $deliveryMan->is_ride != 1
            || $newest === null) {
            return;
        }

        $data = [
            'type' => 'rider',
            'latitude' => $newest['latitude'],
            'longitude' => $newest['longitude'],
            'user_id' => $deliveryMan->id,
        ];

        if ($request->filled('zone_id')) {
            $data['zone_id'] = $request->input('zone_id');
        }

        app(UserLastLocationService::class)->upsertFor(
            userId: $deliveryMan->id,
            type: 'rider',
            data: $data,
        );

        app(RideTrackingService::class)->rememberPoints($deliveryMan->id, $points);
        app(RideTrackingService::class)->ingestForDriver($deliveryMan->id, GpsPoints::sample($newest, $request->all()));
    }
}
