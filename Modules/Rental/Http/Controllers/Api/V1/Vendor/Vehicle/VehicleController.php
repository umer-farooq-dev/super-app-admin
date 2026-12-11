<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Vendor\Vehicle;

use App\Http\Controllers\Api\BaseApiController;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Rental\Http\Requests\Vendor\Vehicle\ReviewReplyRequest;
use Modules\Rental\Http\Requests\Vendor\Vehicle\VehicleListRequest;
use Modules\Rental\Http\Requests\Vendor\Vehicle\VehicleStoreRequest;
use Modules\Rental\Http\Requests\Vendor\Vehicle\VehicleUpdateRequest;
use Modules\Rental\Http\Resources\Vendor\Vehicle\VehicleResource;
use Modules\Rental\Http\Resources\Vendor\Vehicle\VehicleReviewResource;
use Modules\Rental\Services\Vehicle\VehicleReviewService;
use Modules\Rental\Services\Vehicle\VehicleService;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\VehicleSeoMeta;

class VehicleController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly VehicleService $vehicleService,
        private readonly VehicleReviewService $vehicleReviewService,
        private readonly TripService $tripService
    ) {
    }

    public function index(VehicleListRequest $request): JsonResponse
    {
        $vehicles = $this->vehicleService->getVendorList($request->filters(), $this->pageParams($request));

        return $this->pagedResponse($vehicles, VehicleResource::class);
    }

    public function show(Request $request, mixed $id): JsonResponse
    {
        $vehicle = $this->vehicleService->findVendorDetail($id, $this->vendorStoreId($request));

        if ($vehicle) {
            $this->markBusyUnits($vehicle, $request->query('trip_id'));
        }

        return $vehicle
            ? $this->responseFormatter(config('response.default_200'), new VehicleResource($vehicle))
            : $this->notFound();
    }

    public function edit(Request $request, mixed $id): JsonResponse
    {
        $vehicle = $this->vehicleService->findForEdit($id, $this->vendorStoreId($request))?->loadMissing('seoData');

        return $vehicle
            ? $this->responseFormatter(config('response.default_200'), new VehicleResource($vehicle))
            : $this->notFound();
    }

    public function store(VehicleStoreRequest $request): JsonResponse
    {
        $store = $this->vendorStore($request);

        if ($message = $this->vehicleService->vehicleLimitMessage($store)) {
            return $this->errorResponse(config('response.forbidden_403'), $message, 'vehicle_limit');
        }

        $vehicle = $this->vehicleService->create($request->payload());
        $this->saveSeoMeta($request, $vehicle->id);

        return $this->responseFormatter(config('response.default_store_201'));
    }

    public function update(VehicleUpdateRequest $request, mixed $id): JsonResponse
    {
        $vehicle = $this->vehicleService->findForProvider($id, $this->vendorStoreId($request));

        if (! $vehicle) {
            return $this->notFound();
        }

        $this->vehicleService->update($vehicle, $request->payload());
        $this->saveSeoMeta($request, $vehicle->id);

        return $this->responseFormatter(config('response.default_update_200'));
    }

    public function updateStatus(Request $request, mixed $id): JsonResponse
    {
        $vehicle = $this->vehicleService->findForProvider($id, $this->vendorStoreId($request));

        if (! $vehicle) {
            return $this->notFound();
        }

        if (! $vehicle->status && $vehicle->admin_suspended) {
            return $this->errorResponse(
                config('response.forbidden_403'),
                translate('messages.Suspended by admin. Contact admin to turn this vehicle on'),
                'admin_suspended'
            );
        }

        if (! $vehicle->status && $this->packageBlocksActivation($request)) {
            return $this->errorResponse(
                config('response.forbidden_403'),
                translate('messages.Your current package doesnot allow to activate more then allocated vehicles in your package.'),
                'vehicle_limit'
            );
        }

        $this->vehicleService->updateStatus($vehicle);

        return $this->responseFormatter(config('response.default_update_200'));
    }

    public function updateNewTag(Request $request, mixed $id): JsonResponse
    {
        $vehicle = $this->vehicleService->findForProvider($id, $this->vendorStoreId($request));

        if (! $vehicle) {
            return $this->notFound();
        }

        $this->vehicleService->toggleNewTag($vehicle);

        return $this->responseFormatter(config('response.default_update_200'));
    }

    public function destroy(Request $request, mixed $id): JsonResponse
    {
        $vehicle = $this->vehicleService->findForProvider($id, $this->vendorStoreId($request));

        if (! $vehicle) {
            return $this->errorResponse(config('response.default_404'), translate('messages.Failed to delete vehicle.'), 'vehicle');
        }

        if ($this->vehicleService->hasOpenTrips($vehicle->id)) {
            return $this->errorResponse(
                config('response.forbidden_403'),
                translate('messages.This vehicle has pending or running trips and can not be deleted'),
                'vehicle_has_open_trips'
            );
        }

        $this->vehicleService->delete($vehicle);

        return $this->responseFormatter(config('response.default_delete_200'));
    }

    public function reviews(VehicleListRequest $request): JsonResponse
    {
        $reviews = $this->vehicleReviewService->getProviderList(
            ['provider_id' => $this->vendorStoreId($request), 'search' => $request->input('search')],
            $this->pageParams($request)
        );

        return $this->pagedResponse($reviews, VehicleReviewResource::class);
    }

    public function updateReply(ReviewReplyRequest $request): JsonResponse
    {
        $review = $this->vehicleReviewService->findReplyTarget($request->input('id'), $this->vendorStoreId($request));

        if (! $review) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'review');
        }

        $this->vehicleReviewService->updateReply($review, $request->input('reply'));

        return $this->responseFormatter(config('response.default_update_200'));
    }

    /** The SEO step, saved as the panel saves it; old app builds that don't send it leave it as it was. */
    private function saveSeoMeta(Request $request, int $vehicleId): void
    {
        if (VehicleSeoMeta::sent($request)) {
            VehicleSeoMeta::save($request, $vehicleId);
        }
    }

    /**
     * `busy` on each unit: on an open trip whose time overlaps the given trip of this store (the
     * assignment picker), or now when no trip is given. One query (TripService::busyIdentityIds).
     */
    private function markBusyUnits(Vehicle $vehicle, mixed $tripId): void
    {
        $identities = $vehicle->vehicleIdentities;
        $trip = $tripId ? $this->tripService->findForProvider($tripId, $vehicle->provider_id) : null;
        if (! $trip) {
            $trip = new Trips();
            $trip->id = 0;
            $trip->schedule_at = now();
        }

        $busy = $identities->isEmpty() ? [] : $this->tripService->busyIdentityIds($trip, $identities->pluck('id')->all());
        $identities->each(fn ($identity) => $identity->setAttribute('busy', in_array((int) $identity->id, $busy, true)));
    }

    private function packageBlocksActivation(Request $request): bool
    {
        $check = $this->vendorStore($request)?->product_uploaad_check;

        return $check !== null && ! in_array($check, ['unlimited', 'commission'], true) && $check >= 0;
    }

    private function notFound(): JsonResponse
    {
        return $this->errorResponse(config('response.default_404'), translate('No data found'), 'vehicle');
    }
}
