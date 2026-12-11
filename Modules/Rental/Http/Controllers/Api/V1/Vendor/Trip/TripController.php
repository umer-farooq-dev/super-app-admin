<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Vendor\Trip;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\Zone\ZoneService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Modules\Rental\Events\TripPaymentStatusChanged;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Http\Requests\Vendor\Trip\AssignDriverRequest;
use Modules\Rental\Http\Requests\Vendor\Trip\AssignVehicleRequest;
use Modules\Rental\Http\Requests\Vendor\Trip\TripEditRequest;
use Modules\Rental\Http\Requests\Vendor\Trip\TripListRequest;
use Modules\Rental\Http\Requests\Vendor\Trip\TripPaymentRequest;
use Modules\Rental\Http\Requests\Vendor\Trip\TripStatusRequest;
use Modules\Rental\Http\Requests\Vendor\Trip\TripTargetRequest;
use Modules\Rental\Http\Resources\Vendor\Trip\TripDetailResource;
use Modules\Rental\Http\Resources\Vendor\Trip\TripResource;
use Modules\Rental\Http\Resources\Vendor\Trip\TripVehicleDetailResource;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Services\Trip\TripSettlementService;
use Modules\Rental\Support\RentalTripTypes;

class TripController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly TripService $tripService,
        private readonly ZoneService $zoneService
    ) {
    }

    public function index(TripListRequest $request, string $tripStatus): JsonResponse
    {
        $trips = $this->tripService->getProviderList($request->filters($tripStatus), $this->pageParams($request));

        return $this->pagedResponse($trips, TripResource::class);
    }

    /** Completed-trip counts for the Trip History header. */
    public function summary(TripListRequest $request): JsonResponse
    {
        return $this->responseFormatter(
            config('response.default_200'),
            $this->tripService->providerCompletedSummary($request->filters('all')['provider_id'])
        );
    }

    public function show(TripTargetRequest $request): JsonResponse
    {
        $trip = $this->tripService->findProviderDetail($request->tripId(), $request->providerId());

        if ($trip) {
            $this->markBusyUnits($trip);
        }

        return $trip
            ? $this->responseFormatter(config('response.default_200'), new TripDetailResource($trip))
            : $this->notFound(translate('No data found'));
    }

    public function updateStatus(TripStatusRequest $request): JsonResponse
    {
        $trip = $this->tripService->findForProvider(
            $request->tripId(),
            $request->providerId(),
            ['trip_details.vehicle', 'trip_transaction:id,trip_id']
        );

        if (! $trip) {
            return $this->notFound(translate('No data found'));
        }

        if ($this->tripService->isClosed($trip)) {
            return $this->forbidden(translate('You cannot change this trip status'), 'trip_status');
        }

        if (in_array($request->input('trip_status'), ['ongoing', 'completed'], true)
            && ! $this->tripService->hasAssignedVehicle($trip)
            && ! $this->tripService->hasDeletedVehicle($trip)) {
            return $this->forbidden(translate('At first assign a vehicle'), 'trip_status');
        }

        if ($error = $this->tripService->statusChangeBlocked($trip, $request->input('trip_status'))) {
            return $this->forbidden($error['message'], $error['code']);
        }

        if ($request->input('trip_status') === 'completed'
            && $error = app(TripSettlementService::class)->returnTimeRefusal($trip, $request->input('returned_at'))) {
            return $this->forbidden($error['message'], $error['code']);
        }

        if (! $this->tripService->updateStatus($trip, $request->payload())) {
            return $this->forbidden(translate('Failed to create transaction'), 'transaction');
        }

        TripStatusChanged::dispatch($trip);

        return $this->responseFormatter(config('response.default_update_200'));
    }

    /** What completing the trip now would add to the fare: extra time, fuel and toll. */
    public function settlementPreview(TripStatusRequest $request): JsonResponse
    {
        $trip = $this->tripService->findForProvider($request->tripId(), $request->providerId());

        if (! $trip) {
            return $this->notFound(translate('No data found'));
        }

        $settlement = app(TripSettlementService::class);
        if ($error = $settlement->returnTimeRefusal($trip, $request->input('returned_at'))) {
            return $this->forbidden($error['message'], $error['code']);
        }

        return $this->responseFormatter(config('response.default_200'), $settlement->preview($trip, $request->payload()));
    }

    public function updatePaymentStatus(TripPaymentRequest $request): JsonResponse
    {
        $trip = $this->tripService->findForProvider(
            $request->tripId(),
            $request->providerId(),
            ['trip_transaction:id,trip_id']
        );

        if (! $trip) {
            return $this->notFound(translate('No data found'));
        }

        if (($request->payload()['payment_status'] ?? null) === 'paid' && ! $this->tripService->fareIsPayable($trip)) {
            return $this->forbidden(translate('messages.The fare can be marked paid after the trip is completed'), 'trip_not_completed');
        }

        if ($refusal = $this->tripService->paymentStatusBlocked($trip, $request->payload()['payment_status'] ?? null)) {
            return $this->forbidden($refusal, 'payment_status');
        }

        if (! $this->tripService->updatePaymentStatus($trip, $request->payload())) {
            return $this->forbidden(translate('Failed to create transaction'), 'transaction');
        }

        TripPaymentStatusChanged::dispatch($trip);

        return $this->responseFormatter(config('response.default_update_200'));
    }

    public function assignDriver(AssignDriverRequest $request): JsonResponse
    {
        $trip = $this->tripService->findForProvider($request->tripId(), $request->providerId());

        if (! $trip) {
            return $this->notFound(translate('No data found'));
        }

        if (! $this->tripService->takesDrivers($trip)) {
            return $this->forbidden(translate('messages.A self driven trip has no driver'), 'driver');
        }

        if ($refusal = $this->tripService->driverAssignmentRefusal($trip, $request->driverMap())) {
            return $this->forbidden($refusal, 'driver');
        }

        $rows = $this->tripService->assignDrivers($trip, $request->driverMap());

        return $rows === null
            ? $this->notFound(translate('No data found'))
            : $this->responseFormatter(config('response.default_update_200'), TripVehicleDetailResource::collection($rows));
    }

    public function assignVehicle(AssignVehicleRequest $request): JsonResponse
    {
        $trip = $this->tripService->findForProvider($request->tripId(), $request->providerId());

        if (! $trip) {
            return $this->notFound(translate('No data found'));
        }

        if (! $this->tripService->providerOwnsVehicle($request->input('vehicle_id'), $request->providerId())) {
            return $this->notFound(translate('No data found'));
        }

        $payload = $request->payload();
        if ($refusal = $this->tripService->vehicleAssignmentRefusal($trip, $payload['vehicle_id'], $payload['trip_details_id'], $payload['vehicle_identity_ids'])) {
            return $this->forbidden($refusal, 'vehicle');
        }

        $rows = $this->tripService->assignVehicles($trip, $payload);

        return $rows === null
            ? $this->notFound(translate('No data found'))
            : $this->responseFormatter(config('response.default_update_200'), TripVehicleDetailResource::collection($rows));
    }

    public function edit(TripEditRequest $request): JsonResponse
    {
        $trip = $this->tripService->findForProvider($request->tripId(), $request->providerId(), ['trip_details']);

        if (! $trip) {
            return $this->forbidden(translate('No data found'), 'coordinates');
        }

        if ($this->tripService->isClosed($trip)) {
            return $this->forbidden(translate('messages.You can not edit this'), 'coordinates');
        }

        $pickup = $request->pickupLocation($trip);

        // A self-driven trip starts at the provider's own location and its pickup can't be edited
        // (C-D25, C-D32), so there is no pickup point to check against the pickup zones.
        if ($trip->driven_by !== RentalTripTypes::SELF && $this->zoneService->outOfServiceArea(
            $trip->provider?->pickupZoneIds() ?? [],
            $this->zoneService->findIdsByCoordinates(data_get($pickup, 'lat'), data_get($pickup, 'lng'))
        )) {
            return $this->forbidden(translate('messages.Pickup location is out of zone'), 'coordinates');
        }

        $updated = $this->tripService->applyEdit($request, $trip, $request->payload($trip));

        return is_array($updated) && isset($updated['errors'])
            ? $this->forbidden($updated['errors'], 'trip')
            : $this->responseFormatter(config('response.default_200'), new TripDetailResource($updated));
    }

    /**
     * The units the vendor can pick for each line (`trip_details[].vehicle.vehicle_identities`), each
     * with `busy`: already on another open trip whose time overlaps this one. Two queries in all.
     */
    private function markBusyUnits(Trips $trip): void
    {
        $trip->trip_details->loadMissing(['vehicle.vehicleIdentities:id,vehicle_id,provider_id,vin_number,license_plate_number']);
        $identities = $trip->trip_details->pluck('vehicle')->filter()->flatMap(fn ($vehicle) => $vehicle->vehicleIdentities);

        $busy = $identities->isEmpty() ? [] : $this->tripService->busyIdentityIds($trip, $identities->pluck('id')->unique()->values()->all());
        $identities->each(fn ($identity) => $identity->setAttribute('busy', in_array((int) $identity->id, $busy, true)));
    }

    private function notFound(string $message): JsonResponse
    {
        return $this->errorResponse(config('response.default_404'), $message, 'trip');
    }

    private function forbidden(string $message, string $code): JsonResponse
    {
        return $this->errorResponse(config('response.forbidden_403'), $message, $code);
    }
}
