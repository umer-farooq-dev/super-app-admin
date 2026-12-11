<?php

namespace Modules\Rental\Http\Requests\Customer\Cart;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;
use App\Traits\Api\ApiRequestContextTrait;
use Modules\Rental\Support\CheckoutKey;
use Modules\Rental\Support\RentalTripTypes;

class CartListRequest extends BaseRequest
{
    use ApiRequestContextTrait;

    public function rules(): array
    {
        return [
            'guest_id' => $this->cartUser() ? 'nullable' : 'required',
            'rental_type' => array_merge(['nullable'], RentalTripTypes::requestTypeRule()),
            'driven_by' => RentalTripTypes::drivenByRule(),
        ];
    }

    public function cartUser(): mixed
    {
        return $this->input('user');
    }

    public function context(): array
    {
        return [
            'user_id' => $this->cartUser() ? $this->cartUser()->id : $this->input('guest_id'),
            'is_guest' => $this->cartUser() ? 0 : 1,
            'module_id' => getModuleId($this->header('moduleId')),
            'zone_ids' => $this->zoneIds($this),
            'checkout_key' => CheckoutKey::fromRequest($this),
        ];
    }

    /**
     * `driven_by` is null when the client predates the flow split; such a client is driver-driven
     * and its `distance_wise` is read as one-way (RentalTripTypes::normalize). A request that sends
     * no `rental_type` at all (get-cart) leaves both as they are on the saved draft.
     */
    public function inputs(): array
    {
        $rentalType = $this->input('rental_type');
        $drivenBy = $this->filled('driven_by') ? $this->input('driven_by') : null;

        if ($rentalType !== null) {
            [$normalisedFlow, $rentalType] = RentalTripTypes::normalize($drivenBy, $rentalType);
            $drivenBy ??= $normalisedFlow;
        }

        return [
            'pickup_location' => $this->input('pickup_location'),
            'destination_location' => $this->input('destination_location'),
            'pickup_time' => $this->input('pickup_time'),
            'rental_type' => $rentalType,
            'driven_by' => $drivenBy,
            'estimated_hours' => $this->input('estimated_hours'),
            'duration' => $this->input('duration'),
            'distance' => $this->input('distance'),
            'destination_time' => $this->input('destination_time'),
            'return_at' => $this->input('return_at'),
        ];
    }

    /** New clients send `driven_by`; their checkout keeps one vehicle in the draft at a time. */
    public function isLegacyClient(): bool
    {
        return ! $this->filled('driven_by');
    }

    /** Shared rules for the requests that set the trip: type, flow and how long or how far. */
    protected function tripRules(): array
    {
        $type = fn () => $this->input('rental_type');
        $timeType = fn () => in_array($type(), RentalTripTypes::TIME_TYPES, true);
        $distanceType = fn () => ! $timeType();
        $oneWay = fn () => in_array($type(), [RentalTripTypes::ONE_WAY, RentalTripTypes::LEGACY_DISTANCE_WISE], true);

        // The length that prices the trip must be above 0 (decimals allowed, decision 11): hours for
        // time trips, kilometres for distance trips — a destination equal to the pickup is 0 km.
        return [
            'rental_type' => array_merge(['required'], RentalTripTypes::requestTypeRule()),
            'driven_by' => RentalTripTypes::drivenByRule(),
            'duration' => ['nullable', 'numeric', 'gt:0'],
            'estimated_hours' => [Rule::requiredIf(fn () => $timeType() && ! $this->filled('duration')), 'nullable', 'numeric', $timeType() ? 'gt:0' : 'gte:0'],
            'distance' => ['required_if:rental_type,distance_wise,one_way,round_way', 'nullable', 'numeric', $distanceType() ? 'gt:0' : 'gte:0'],
            // The drive time is what keeps the vehicle booked until it is back; without it a
            // one-way trip would free the vehicle at pickup.
            'destination_time' => ['required_if:rental_type,distance_wise,one_way', 'nullable', 'numeric', $oneWay() ? 'gt:0' : 'gte:0'],
            'return_at' => ['required_if:rental_type,round_way', 'nullable', 'date', 'after:'.($this->input('pickup_time') ?: 'now')],
        ];
    }

    protected function tripMessages(): array
    {
        return [
            'destination_time.required_if' => $this->input('rental_type') === 'one_way'
                ? translate('messages.Estimated drive time is required for a one way trip')
                : translate('Destination address is required when rental type is distance wise'),
            'estimated_hours.required' => match ($this->input('rental_type')) {
                'hourly' => translate('Estimated hours is required when rental type is hourly'),
                'monthly' => translate('messages.Number of months is required for a monthly trip'),
                default => translate('Estimated day is required when rental type is day wise'),
            },
            'distance.gt' => translate('messages.Distance must be greater than 0'),
            'estimated_hours.gt' => translate('messages.Trip duration must be greater than 0'),
            'duration.gt' => translate('messages.Trip duration must be greater than 0'),
            'destination_time.gt' => translate('messages.Estimated drive time must be greater than 0'),
            'return_at.required_if' => translate('messages.Return date and time is required for a round way trip'),
            'return_at.after' => translate('messages.Return time must be after the pickup time'),
        ];
    }
}
