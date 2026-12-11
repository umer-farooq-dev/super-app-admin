<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Customer\Cart;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\Zone\ZoneService;
use Illuminate\Http\JsonResponse;
use Modules\Rental\Http\Requests\Customer\Cart\CartListRequest;
use Modules\Rental\Http\Requests\Customer\Cart\CartRemoveManyRequest;
use Modules\Rental\Http\Requests\Customer\Cart\CartStoreRequest;
use Modules\Rental\Http\Requests\Customer\Cart\CartUpdateRequest;
use Modules\Rental\Http\Requests\Customer\Cart\CartUserDataRequest;
use Modules\Rental\Services\Cart\RentalCartService;
use Modules\Rental\Services\Trip\TripHoldService;
use Modules\Rental\Support\RentalTripLimits;
use Modules\Rental\Support\RentalTripTypes;

class CartController extends BaseApiController
{

    private const ITEM_ERROR = 'cart_item';

    public function __construct(
        private readonly RentalCartService $rentalCartService,
        private readonly ZoneService $zoneService
    ) {
    }

    public function index(CartListRequest $request): JsonResponse
    {
        $context = $request->context();

        if (! $this->rentalCartService->findUserData($context)) {
            // No draft left: a trip held for its deposit has nothing to be paid from.
            $this->clearHolds($context);

            return $this->responseFormatter(config('response.default_200'), ['carts' => [], 'user_data' => [], 'held_trip' => null, 'draft_version' => null]);
        }

        return $this->cartResponse($context, $request->inputs());
    }

    public function store(CartStoreRequest $request): JsonResponse
    {
        $context = $request->context();
        $inputs = $request->inputs();
        $userData = $this->rentalCartService->findUserData($context);
        $pickupTime = $this->rentalCartService->resolvePickupTime($inputs, $userData);
        $vehicle = $this->rentalCartService->findAvailableVehicle($request->input('vehicle_id'), $pickupTime);

        // A client that sends `driven_by` runs the hidden-cart checkout: the draft holds the one
        // vehicle being checked out, so adding replaces it. Builds released before the flow split
        // keep their multi-vehicle cart.
        $replacing = ! $request->isLegacyClient();

        $rejection = $this->rentalCartService->additionRejection(
            $vehicle,
            [
                'vehicle_id' => $request->input('vehicle_id'),
                'quantity' => $request->quantity(),
                'rental_type' => $inputs['rental_type'],
                'driven_by' => $inputs['driven_by'],
            ],
            $context,
            $this->pickupZones($context, $inputs),
            $userData,
            $pickupTime,
            $replacing
        );

        if ($rejection) {
            return $this->itemError($rejection['message']);
        }

        if ($replacing) {
            $this->rentalCartService->clearLines($context);
        }

        [$drivenBy, $measure] = $this->rentalCartService->measure($inputs, $userData);

        if ($limit = RentalTripLimits::violation($vehicle->provider_id, $measure)) {
            return $this->itemError($limit);
        }

        $this->rentalCartService->add([
            'vehicle_id' => $request->input('vehicle_id'),
            'provider_id' => $vehicle->provider_id,
            'quantity' => $request->quantity(),
            'reel_id' => $request->reelId(),
            'price' => $this->rentalCartService->unitPrice($vehicle, $drivenBy, $measure),
        ], $context);

        return $this->cartResponse($context, $inputs);
    }

    public function update(CartUpdateRequest $request): JsonResponse
    {
        $context = $request->context();
        $inputs = $request->inputs();
        $cart = $this->rentalCartService->findLine($request->input('cart_id'), $context);

        if (! $cart) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'cart');
        }

        $userData = $this->rentalCartService->findUserData($context);

        if (! $userData) {
            return $this->itemError(translate('messages.Booking details not found'));
        }

        $pickupTime = $this->rentalCartService->resolvePickupTime($inputs, $userData);
        $vehicle = $this->rentalCartService->findAvailableVehicle($cart->vehicle_id, $pickupTime);

        if (! $vehicle) {
            return $this->itemError(translate('messages.Vehicle currently unavailable!'));
        }

        if ($vehicle->total_vehicle_count <= 0) {
            return $this->itemError(translate('This vehicle is not available on this pickup time'));
        }

        if ($vehicle->total_vehicle_count < $request->input('quantity')) {
            return $this->itemError(translate('messages.Max vehicle available quantity is') . ' ' . $vehicle->total_vehicle_count);
        }

        [$drivenBy, $measure] = $this->rentalCartService->measure([], $userData);

        $this->rentalCartService->updateLine($cart, [
            'quantity' => $request->input('quantity'),
            'price' => $this->rentalCartService->unitPrice($vehicle, $drivenBy, $measure),
        ], $context);

        return $this->cartResponse($context, $inputs);
    }

    public function updateUserData(CartUserDataRequest $request): JsonResponse
    {
        $context = $request->context();
        $userData = $this->rentalCartService->findUserData($context);
        $inputs = $this->draftFlowInputs($request, $userData);
        $pickupTime = $this->rentalCartService->resolvePickupTime($inputs, $userData);

        if ($error = $this->userDataError($request, $context, $userData, $pickupTime)) {
            return $error;
        }

        return $this->cartResponse($context, $inputs);
    }

    public function destroy(CartListRequest $request, mixed $cartId): JsonResponse
    {
        $context = $request->context();
        $this->rentalCartService->removeLine($cartId, $context);

        return $this->cartResponse($context, $request->inputs());
    }

    public function destroyMany(CartRemoveManyRequest $request): JsonResponse
    {
        $context = $request->context();
        $this->rentalCartService->removeLines($request->cartIds(), $context);

        return $this->cartResponse($context, $request->inputs());
    }

    public function clear(CartListRequest $request): JsonResponse
    {
        $this->rentalCartService->clear($request->context());
        $this->clearHolds($request->context());

        return $this->responseFormatter(config('response.default_200'), [
            'carts' => [],
            'user_data' => [],
            'held_trip' => null,
            'draft_version' => null,
            'status' => 'success',
        ]);
    }

    private function cartResponse(array $context, array $inputs): JsonResponse
    {
        $cart = $this->rentalCartService->refresh($context, $inputs, $this->pickupZones($context, $inputs));
        $charges = $cart['charges'];

        // Every cart call ends here, so this is where a changed draft (another vehicle, a new time,
        // a reprice) drops the trip held for its deposit; an unchanged one keeps it.
        app(TripHoldService::class)->clearStale($context);

        return $this->responseFormatter(config('response.default_200'), [
            'carts' => $cart['carts'],
            'user_data' => $cart['user_data'],
            'charges' => $charges,
            'held_trip' => $this->heldTripBlock($context),
            // Sent back as `draft_version` on trip-booking, which refuses a draft changed since.
            'draft_version' => $this->rentalCartService->draftFingerprint($context),
        ]);
    }

    private function clearHolds(array $context): void
    {
        if (! $context['is_guest'] && $context['user_id']) {
            app(TripHoldService::class)->clearFor($context['user_id'], $context['checkout_key']);
        }
    }

    /** The trip booked from this draft and waiting for its deposit: the app offers "Complete payment". */
    private function heldTripBlock(array $context): ?array
    {
        $trip = $context['is_guest'] ? null : app(TripHoldService::class)->heldTripFor($context['user_id'], $context['checkout_key']);

        return $trip ? [
            'trip_id' => $trip->id,
            'security_deposit' => (float) ($trip->deposit?->amount ?? 0),
            'trip_amount' => (float) $trip->trip_amount,
            'schedule_at' => $trip->schedule_at,
            'scheduled' => (int) $trip->scheduled,
            'created_at' => $trip->created_at,
        ] : null;
    }


    /**
     * `CartListRequest::inputs()` reads an omitted `driven_by` as a client that predates the flow
     * split and defaults it to driver-driven -- right for a brand new draft, wrong for confirming
     * details on one that already has a flow: it would silently switch an existing self-driven
     * draft to driver-driven the moment a current-build client resends `rental_type` alone.
     */
    private function draftFlowInputs(CartUserDataRequest $request, mixed $userData): array
    {
        $inputs = $request->inputs();
        if (! $request->filled('driven_by') && $userData) {
            $inputs['driven_by'] = $userData->driven_by;
        }

        return $inputs;
    }

    private function userDataError(CartUserDataRequest $request, array $context, mixed $userData, mixed $pickupTime): ?JsonResponse
    {
        $unsupported = [];
        $reason = null;
        $inputs = $this->draftFlowInputs($request, $userData);

        if ($inputs['driven_by'] === RentalTripTypes::SELF && ! RentalTripTypes::selfDrivenBookable()) {
            return $this->itemError(translate('messages.Self driven booking is currently unavailable'));
        }

        [, $measure] = $this->rentalCartService->measure($inputs, $userData);

        foreach ($this->rentalCartService->linesWithVehicles($context) as $line) {
            if ($limit = RentalTripLimits::violation($line->provider_id, $measure)) {
                return $this->itemError($limit);
            }

            $store = $this->rentalCartService->findOpenProvider($line->provider_id, $pickupTime);

            if (! $store || ! $store->open) {
                return $this->itemError(translate('messages.Provider is closed at trip time'));
            }

            $rejection = $userData?->rental_type !== $inputs['rental_type'] || $userData?->driven_by !== $inputs['driven_by']
                ? $this->rentalCartService->unsupportedRentalType($line->vehicle, $inputs['rental_type'], $inputs['driven_by'])
                : null;

            if ($rejection) {
                $unsupported[] = $line->id;
                $reason ??= trim(($line->vehicle?->name ? $line->vehicle->name . ': ' : '') . translate($rejection));
            }
        }

        return $unsupported
            ? $this->responseFormatter(
                config('response.forbidden_403'),
                $unsupported,
                [['code' => self::ITEM_ERROR, 'message' => $reason]]
            )
            : null;
    }


    private function pickupZones(array $context, array $inputs): array
    {
        $location = $inputs['pickup_location']
            ?: $this->rentalCartService->findUserData($context)?->pickup_location;

        return $this->zoneService->findIdsByCoordinates(data_get($location, 'lat'), data_get($location, 'lng'));
    }

    private function itemError(string $message): JsonResponse
    {
        return $this->errorResponse(config('response.forbidden_403'), $message, self::ITEM_ERROR);
    }
}
