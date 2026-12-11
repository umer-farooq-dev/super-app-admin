<?php

namespace Modules\Rental\Services\Cart;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Rental\Entities\RentalCart;
use Modules\Rental\Entities\RentalCartUserData;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Services\Cart\RentalCartUserDataService;
use Modules\Rental\Services\Vehicle\VehicleService;
use App\Services\Store\StoreService;
use Modules\Rental\Support\CheckoutKey;
use Modules\Rental\Support\RentalPriceCalculator;
use Modules\Rental\Support\RentalTripCharges;
use Modules\Rental\Support\RentalTripTypes;
use Modules\Rental\Support\TripMeasure;

class RentalCartService extends BaseService
{
    private const PRICE_SCALE = 8;
    private const LINE_MEDIA_RELATIONS = ['vehicle.storage', 'vehicle.translations', 'provider.storage', 'provider.translations'];
    /**
     * Sign-in: the guest's drafts become the customer's, each under its own checkout key, and
     * replace the customer's draft under that key only — the draft on the customer's other device
     * is kept. Guest rows only: guest and user ids share one number space.
     */
    public function adoptGuestDraft(mixed $guestId, mixed $userId): void
    {
        $userDataService = app(RentalCartUserDataService::class);
        $guestLines = RentalCart::where('user_id', $guestId)->where('is_guest', 1);
        $guestUserData = RentalCartUserData::where('user_id', $guestId)->where('is_guest', 1);

        foreach ((clone $guestLines)->distinct()->pluck('checkout_key') as $key) {
            $this->ownerScopedQuery($userId, 0, $key)->delete();
        }
        foreach ((clone $guestUserData)->distinct()->pluck('checkout_key') as $key) {
            $userDataService->ownerScopedQuery($userId, 0, $key)->delete();
        }

        $guestLines->update(['user_id' => $userId, 'is_guest' => 0]);
        $guestUserData->update(['user_id' => $userId, 'is_guest' => 0]);
    }
    public function findLine(mixed $cartId, array $context): ?RentalCart
    {
        return $this->ownedLineQuery($cartId, $context)->with('vehicle')->first();
    }
    public function findUserData(array $context): ?RentalCartUserData
    {
        return app(RentalCartUserDataService::class)->find($context);
    }
    public function findAvailableVehicle(mixed $vehicleId, Carbon $pickupTime): ?Vehicle
    {
        return app(VehicleService::class)->findActiveWithQuantity($vehicleId, $pickupTime);
    }
    public function add(array $data, array $context): void
    {
        $cart = new RentalCart();
        $cart->user_id = $context['user_id'];
        $cart->is_guest = $context['is_guest'];
        $cart->checkout_key = $context['checkout_key'] ?? null;
        $cart->vehicle_id = $data['vehicle_id'];
        $cart->provider_id = $data['provider_id'];
        $cart->quantity = $data['quantity'];
        $cart->module_id = $context['module_id'];
        $cart->reel_id = Helpers::resolve_reel_vehicle_id($data['reel_id'], (int) $data['vehicle_id']);
        $cart->price = $this->roundPrice($data['price'] * $cart->quantity);
        $cart->save();
    }
    public function updateLine(RentalCart $cart, array $data, array $context): void
    {
        $cart->user_id = $context['user_id'];
        $cart->is_guest = $context['is_guest'];
        $cart->quantity = $data['quantity'];
        $cart->price = $this->roundPrice($data['price'] * $cart->quantity);
        $cart->save();
    }
    public function removeLine(mixed $cartId, array $context): void
    {
        $this->ownedLineQuery($cartId, $context)->delete();
    }
    public function removeLines(array $cartIds, array $context): void
    {
        $this->ownedLineQuery($cartIds, $context)->delete();
    }
    public function clear(array $context): void
    {
        app(RentalCartUserDataService::class)->delete($context);
        $this->ownerScopedQuery($context['user_id'], $context['is_guest'], $context['checkout_key'] ?? null)->delete();
    }
    public function linesWithVehicles(array $context): Collection
    {
        return $this->moduleScopedQuery($context)
            ->with([
                'vehicle' => fn ($query) => $query->withStorage(),
                'vehicle.prices',
                'vehicle.provider.storeConfig',
            ])
            ->get();
    }
    /** One vehicle's price after its flow's discount — a cart line stores this × quantity. */
    public function unitPrice(Vehicle $vehicle, string $drivenBy, TripMeasure $measure): float
    {
        return RentalPriceCalculator::lineTotal($vehicle, $drivenBy, $measure, 1);
    }

    /**
     * The trip as the request describes it, falling back to the saved draft for whatever the
     * request leaves out — get-cart and quantity changes send nothing about the trip itself.
     */
    public function measure(array $inputs, ?RentalCartUserData $userData): array
    {
        $type = $inputs['rental_type'] ?? null;
        $drivenBy = $inputs['driven_by'] ?? null;
        // Old builds repeat rental_type on get-cart / update without the hours; a request naming
        // the draft's own type and flow still falls back to the draft field by field, as before.
        $sameTrip = $type === null || (
            $userData !== null
            && RentalTripTypes::normalize($drivenBy ?? $userData->driven_by, $type)[1] === RentalTripTypes::normalize(null, $userData->rental_type)[1]
            && ($drivenBy === null || $drivenBy === ($userData->driven_by ?? RentalTripTypes::DRIVER))
        );

        [$drivenBy, $type] = RentalTripTypes::normalize(
            $drivenBy ?? ($sameTrip ? $userData?->driven_by : null),
            $type ?? $userData?->rental_type ?? RentalTripTypes::HOURLY
        );

        $pick = fn (string $key) => $inputs[$key] ?? ($sameTrip ? $userData?->{$key} : null);
        $start = ($inputs['pickup_time'] ?? null) ? Carbon::parse($inputs['pickup_time']) : ($userData?->pickup_time ? Carbon::parse($userData->pickup_time) : now());

        return [$drivenBy, TripMeasure::from($type, [
            'duration' => $pick('duration'),
            'estimated_hours' => $pick('estimated_hours'),
            'distance' => $inputs['distance'] ?? $userData?->distance,
            'destination_time' => $inputs['destination_time'] ?? $userData?->destination_time,
            'return_at' => $pick('return_at'),
        ], $start)];
    }

    /**
     * What the checkout draft says, as one hash: its lines (vehicle, quantity, price) and the trip
     * it describes. A held trip keeps the hash it was booked from, and any later change — another
     * vehicle, a new time, a reprice — gives a different one, which clears the hold.
     */
    public function draftFingerprint(array $context): ?string
    {
        $userData = $this->findUserData($context);
        if (! $userData) {
            return null;
        }

        $lines = $this->moduleScopedQuery($context)->orderBy('id')->get(['vehicle_id', 'quantity', 'price'])
            ->map(fn ($line) => [(int) $line->vehicle_id, (int) $line->quantity, round((float) $line->price, 2)])
            ->all();

        $trip = collect(['driven_by', 'rental_type', 'pickup_time', 'duration', 'estimated_hours', 'distance',
            'destination_time', 'return_at', 'pickup_location', 'destination_location'])
            ->mapWithKeys(fn ($key) => [$key => (string) $userData->getRawOriginal($key)])
            ->all();

        return hash('sha256', json_encode([$lines, $trip]));
    }

    /** A customer's checkout draft in one module, on one device: its lines and the trip details. */
    public function deleteDraft(mixed $userId, mixed $moduleId, ?string $checkoutKey): void
    {
        $this->ownerScopedQuery($userId, 0, $checkoutKey)->where('module_id', $moduleId)->delete();
        app(RentalCartUserDataService::class)->deleteForCustomer($userId, $checkoutKey);
    }

    /** Hidden-cart checkout: a new client's draft holds one vehicle, so adding one replaces it. */
    public function clearLines(array $context): void
    {
        $this->moduleScopedQuery($context)->delete();
    }
    public function refresh(array $context, array $inputs, array $zones = []): array
    {
        $userData = $this->buildUserData($context, $inputs);

        if ($zones && ($context['zone_ids'] ?? []) && ! array_intersect($context['zone_ids'], $zones)) {
            $this->ownerScopedQuery($context['user_id'], $context['is_guest'], $context['checkout_key'] ?? null)->delete();
        }

        $userData->total_cart_price = $this->repriceLines($context, $inputs, $userData, $zones);
        $userData->save();

        $carts = $this->loadLines($context, $this->resolvePickupTime($inputs, $userData));
        [$drivenBy, $measure] = $this->measure([], $userData);


        $charges = RentalTripCharges::forCart($carts, $drivenBy, $measure);
        // Self-driven: the customer's pickup point stays the search point (it picked this provider);
        // the trip starts at the provider's location, shown here for checkout (C-D25).
        if ($drivenBy === RentalTripTypes::SELF && $carts->isNotEmpty()) {
            $charges['pickup_location'] = app(\Modules\Rental\Services\Trip\TripService::class)->selfDrivenPickup($carts->first()->provider_id);
        }

        return [
            'carts' => $carts,
            'user_data' => $userData,
            'charges' => $charges,
        ];
    }
    public function resolvePickupTime(array $inputs, ?RentalCartUserData $userData): Carbon
    {
        if ($inputs['pickup_time'] ?? null) {
            return Carbon::parse($inputs['pickup_time']);
        }

        return $userData?->pickup_time ? Carbon::parse($userData->pickup_time) : now();
    }
    public function existingProviderId(array $context): mixed
    {
        return $this->moduleScopedQuery($context)->first()?->provider_id;
    }
    public function hasVehicle(mixed $vehicleId, array $context): bool
    {
        return $this->moduleScopedQuery($context)->where('vehicle_id', $vehicleId)->exists();
    }
    public function findOpenProvider(mixed $providerId, Carbon $pickupTime): ?Store
    {
        return app(StoreService::class)->findActiveOpenAt($providerId, $pickupTime);
    }
    public function rebuildFromTrip(mixed $trip, array $context, array $pickupZones = []): array
    {
        $this->deleteDraft($context['user_id'], $context['module_id'], $context['checkout_key'] ?? null);

        $first = $trip->trip_details->first();
        $rentalType = $first?->rental_type ?? 'hourly';
        $estimatedHours = (float) ($first?->estimated_hours ?? $trip->estimated_hours ?? 0);
        $distance = (float) ($first?->distance ?? $trip->distance ?? 0);
        $pickupLocation = $trip->pickup_location ?? [];
        $pickupTime = Carbon::now();

        $userData = new RentalCartUserData();
        $userData->user_id = $context['user_id'];
        $userData->is_guest = 0;
        $userData->pickup_location = json_encode($pickupLocation);
        $userData->destination_location = json_encode($trip->destination_location ?? []);
        $userData->pickup_time = $pickupTime;
        // A trip from before the flow split is driver-driven, and its distance_wise reorders as one-way.
        [$drivenBy, $rentalType] = RentalTripTypes::normalize($trip->driven_by ?? RentalTripTypes::DRIVER, $rentalType);
        $userData->rental_type = $rentalType;
        $userData->driven_by = $drivenBy;
        $userData->duration = $first?->duration;
        $userData->estimated_hours = $estimatedHours;
        $userData->distance = $distance;
        // A one-way trip keeps its drive time (hours, from its booked start to end), so the rebooked
        // vehicle stays held until it is back instead of being freed at pickup.
        $userData->destination_time = $rentalType === RentalTripTypes::ONE_WAY ? $this->bookedDriveHours($trip) : 0;
        $userData->return_at = null;
        $userData->total_cart_price = 0;
        $userData->save();
        [, $measure] = $this->measure([], $userData);

        $added = [];
        $unavailable = [];

        foreach ($trip->trip_details as $detail) {
            $vehicleId = (int) $detail->vehicle_id;
            $quantity = max(1, (int) ($detail->quantity ?? 1));
            $detailType = $rentalType;
            $vehicle = $this->findAvailableVehicle($vehicleId, $pickupTime);

            if (! $vehicle) {
                $unavailable[] = $this->unavailableRow($vehicleId, $detail->vehicle?->name, 'vehicle_not_found');

                continue;
            }

            $rejection = $this->additionRejection(
                $vehicle,
                ['vehicle_id' => $vehicleId, 'quantity' => $quantity, 'rental_type' => $detailType, 'driven_by' => $drivenBy],
                $context,
                $pickupZones,
                $userData,
                $pickupTime
            );

            if ($rejection) {
                $unavailable[] = $this->unavailableRow($vehicleId, $vehicle->name, $rejection['code']);

                continue;
            }

            $this->add([
                'vehicle_id' => $vehicleId,
                'provider_id' => $vehicle->provider_id,
                'quantity' => $quantity,
                'reel_id' => null,
                'price' => $this->unitPrice($vehicle, $drivenBy, $measure),
            ], $context);

            $added[] = ['id' => $vehicleId, 'name' => $vehicle->name];
        }

        return [
            'cart_count' => $this->moduleScopedQuery($context)->count(),
            'added_count' => count($added),
            'skipped_count' => count($unavailable),
            'unavailable_items' => $unavailable,
            'skipped_items' => [],
        ];
    }
    /**
     * Why a vehicle can't go into the draft, or null. `$replacing` is the hidden-cart checkout of
     * a new client: the draft is about to be emptied, so what is already in it doesn't matter.
     */
    public function additionRejection(mixed $vehicle, array $data, array $context, array $pickupZones, mixed $userData, Carbon $pickupTime, bool $replacing = false): ?array
    {
        if (! $vehicle) {
            return ['code' => 'cart_item', 'message' => translate('Vehicle currently unavailable!')];
        }

        if (($data['driven_by'] ?? RentalTripTypes::DRIVER) === RentalTripTypes::SELF && ! RentalTripTypes::selfDrivenBookable()) {
            return ['code' => 'cart_item', 'message' => translate('Self driven booking is currently unavailable')];
        }

        if (! $replacing && $this->hasVehicle($data['vehicle_id'], $context)) {
            return ['code' => 'cart_item', 'message' => translate('Vehicle already exists')];
        }

        if ($vehicle->total_vehicle_count <= 0) {
            return ['code' => 'cart_item', 'message' => translate('This vehicle is not available on this pickup time')];
        }

        if ($vehicle->total_vehicle_count < $data['quantity']) {
            return ['code' => 'cart_item', 'message' => translate('Max vehicle available quantity is') . ' ' . $vehicle->total_vehicle_count];
        }

        $store = $this->findOpenProvider($vehicle->provider_id, $pickupTime);

        if (! $store) {
            return ['code' => 'cart_item', 'message' => translate('No data found')];
        }

        $providerZones = $store->pickupZoneIds();

        if (! $providerZones) {
            return ['code' => 'cart_item', 'message' => translate('Provider pickup zone not found')];
        }

        if ($pickupZones && ! array_intersect($providerZones, $pickupZones)) {
            return ['code' => 'cart_item', 'message' => translate('This vehicle is not available for this pickup location. Please choose a different vehicle or location')];
        }

        if (! $store->open) {
            return ['code' => 'cart_item', 'message' => translate('Provider is closed at trip time')];
        }

        if ($unsupported = $this->unsupportedRentalType($vehicle, $data['rental_type'] ?? null, $data['driven_by'] ?? null)) {
            return ['code' => 'cart_item', 'message' => $vehicle->name . ': ' . translate($unsupported)];
        }

        if ($replacing) {
            return null;
        }

        $providerId = $this->existingProviderId($context);

        if ($providerId && $userData?->rental_type && $userData->rental_type !== ($data['rental_type'] ?? null)) {
            return ['code' => 'cart_item', 'message' => $vehicle->name . ' ' . translate('does_not_support') . ' ' . translate($userData->rental_type)
                . ' ' . translate('You cannot add a vehicle with a different rental type')];
        }

        if ($providerId && $providerId != $vehicle->provider_id) {
            return ['code' => 'cart_item', 'message' => translate('You can not add different provider vehicles')];
        }

        return null;
    }
    /**
     * The three-level gate (platform, provider, vehicle) as a customer-facing reason. The vehicle
     * needs `prices` and `provider.storeConfig` loaded.
     */
    public function unsupportedRentalType(mixed $vehicle, ?string $rentalType, ?string $drivenBy = null): ?string
    {
        if (! $vehicle || $rentalType === null) {
            return null;
        }

        [$drivenBy, $rentalType] = RentalTripTypes::normalize($drivenBy, $rentalType);

        // Self-driven while booking is closed is refused earlier, with its own message.
        return RentalTripTypes::offered($vehicle, $drivenBy, $rentalType)
            ? null
            : 'messages.This vehicle does not offer this trip type';
    }
    private function bookedDriveHours(mixed $trip): float
    {
        if (! $trip->schedule_at || ! $trip->estimated_trip_end_time) {
            return 0.0;
        }

        return round(max(0, Carbon::parse($trip->schedule_at)->diffInMinutes(Carbon::parse($trip->estimated_trip_end_time), false) / 60), 2);
    }
    private function ownedLineQuery(mixed $cartIds, array $context): Builder
    {
        return $this->ownerScopedQuery($context['user_id'], $context['is_guest'], $context['checkout_key'] ?? null)
            ->whereIn('id', (array) $cartIds);
    }
    private function ownerScopedQuery(mixed $userId, mixed $isGuest, ?string $checkoutKey): Builder
    {
        return CheckoutKey::scope(RentalCart::where('user_id', $userId)->where('is_guest', $isGuest), $checkoutKey);
    }
    private function moduleScopedQuery(array $context): Builder
    {
        return $this->ownerScopedQuery($context['user_id'], $context['is_guest'], $context['checkout_key'] ?? null)->where('module_id', $context['module_id']);
    }
    private function unavailableRow(int $vehicleId, ?string $name, ?string $code): array
    {
        return [
            'id' => $vehicleId,
            'name' => $name,
            'code' => $code,
            'message' => trim(($name ?: translate('messages.Car')) . ' ' . translate('messages.Is not available')),
        ];
    }
    private function buildUserData(array $context, array $inputs): RentalCartUserData
    {
        $userData = app(RentalCartUserDataService::class)->findOrNew($context);

        $userData->user_id = $context['user_id'];
        $userData->is_guest = $context['is_guest'];
        $userData->checkout_key = $context['checkout_key'] ?? null;
        $userData->pickup_location = json_encode($inputs['pickup_location'] ?? $userData->pickup_location);
        $userData->destination_location = json_encode($inputs['destination_location'] ?? $userData->destination_location);
        $userData->pickup_time = ($inputs['pickup_time'] ?? null)
            ? Carbon::parse($inputs['pickup_time'])
            : ($userData->pickup_time ?? now());
        [$drivenBy, $measure] = $this->measure($inputs, $userData->exists ? $userData : null);
        $userData->rental_type = $measure->type;
        $userData->driven_by = $drivenBy;
        $userData->duration = $measure->duration();
        $userData->return_at = $measure->returnAt;
        // Hours for every type, so readers that only know `estimated_hours` (the vendor trip edit,
        // availability) see the real length: a 2-day trip is 48, a month 720.
        $userData->estimated_hours = $measure->type === RentalTripTypes::ONE_WAY ? (float) ($inputs['estimated_hours'] ?? $userData->estimated_hours ?? 0) : $measure->hours;
        $userData->distance = $inputs['distance'] ?? $userData->distance ?? 0;
        $userData->destination_time = $inputs['destination_time'] ?? $userData->destination_time ?? 0;

        return $userData;
    }
    private function repriceLines(array $context, array $inputs, RentalCartUserData $userData, array $zones): float
    {
        $total = 0;

        $lines = $this->moduleScopedQuery($context)
            ->with([
                'vehicle' => fn ($query) => $query->withCount('vehicleIdentities as total_vehicle_count'),
                'vehicle.prices',
                'provider:id,name,address,tax',
                'provider.discount',
            ])
            ->get();

        [$drivenBy, $measure] = $this->measure([], $userData);

        foreach ($lines as $line) {
            if ($line->vehicle && $line->vehicle->status == 1) {
                $line->user_id = $context['user_id'];
                $line->is_guest = $context['is_guest'];
                $line->price = $this->roundPrice($this->unitPrice($line->vehicle, $drivenBy, $measure) * $line->quantity);
                $line->save();
                $total += $line->price;
            } else {
                $line->delete();
            }

        }

        $this->deleteUnavailableLines($lines, $zones);

        return $total;
    }
    private function roundPrice(mixed $price): float
    {
        return round((float) $price, self::PRICE_SCALE);
    }
    private function deleteUnavailableLines(Collection $lines, array $zones): void
    {
        $vehicleIds = $lines->pluck('vehicle_id')->filter()->unique();

        if ($vehicleIds->isEmpty()) {
            return;
        }

        $serviceable = app(VehicleService::class)->getServiceableIds($vehicleIds->all(), $zones);

        foreach ($lines as $line) {
            if (! in_array($line->vehicle_id, $serviceable)) {
                $line->delete();
            }
        }
    }
    private function loadLines(array $context, Carbon $pickupTime): Collection
    {
        $lines = $this->moduleScopedQuery($context)
            ->with([
                'vehicle' => fn ($query) => $query->withAvailableCount($pickupTime, $pickupTime),
                'provider:id,name,address,tax,pickup_zone_id',
                'provider.storeConfig:id,store_id,verified_seller',
                'provider.discount' => fn ($query) => $query->validate(),
            ])
            ->get();

        $lines->loadMissing(self::LINE_MEDIA_RELATIONS);

        $lines->each(function ($line) {
            // `thumbnail_full_url` is an accessor, not a column, and Vehicle stopped carrying
            // an $appends list when the module moved to resources -- so a cart line shipped the
            // bare `thumbnail` filename with nothing that resolved it. Every other rental
            // endpoint spells the key out in a resource; this one hands the models over as they
            // are, so it appends here instead. Per instance, off the `vehicle.storage` already
            // loaded above, rather than on the model: appending there would put a storage lookup
            // on every vehicle payload in the app to fix a key only this endpoint is short of.
            $line->vehicle?->append('thumbnail_full_url');

            if (! $line->provider) {
                return;
            }

            $line->provider['verified_seller'] = Helpers::get_verified_seller_status($line->provider, $line->provider->storeConfig);
            $line->provider->pickup_zone_id = $line->provider->pickupZoneIds();
        });

        return $lines;
    }
}
