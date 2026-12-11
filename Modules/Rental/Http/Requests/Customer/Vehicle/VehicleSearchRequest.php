<?php

namespace Modules\Rental\Http\Requests\Customer\Vehicle;

use App\CentralLogics\Helpers;
use App\Http\Requests\BaseRequest;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Validation\Rule;
use Modules\Rental\Services\Vehicle\VehicleService;
use Modules\Rental\Support\RentalTripTypes;

class VehicleSearchRequest extends BaseRequest
{
    use ApiRequestContextTrait;

    public function rules(): array
    {
        return [
            'limit' => 'nullable|integer|min:1',
            'offset' => 'nullable|integer|min:1',
            'sortby_price' => 'nullable|in:asc,desc',
            'trip_type' => ['nullable', Rule::in(array_merge(RentalTripTypes::DRIVER_TYPES, [RentalTripTypes::LEGACY_DISTANCE_WISE, 'provider_wise']))],
            // `any`: vehicles offering either option (self-driven only while it can be booked).
            'driven_by' => ['nullable', Rule::in(array_merge(RentalTripTypes::FLOWS, [VehicleService::ANY]))],
            'date' => 'nullable|date',
            'min_price' => 'nullable|numeric|min:0',
            'max_price' => 'nullable|numeric|min:0',
            // Minimum average rating: 4 = "4+", 5 = "only 5".
            'rating' => 'nullable|numeric|min:0|max:5',
        ];
    }

    public function filters(): array
    {
        [$minPrice, $maxPrice] = $this->priceFilter();

        return [
            'zone_id' => $this->zoneIds($this),
            'user_id' => auth('api')->id(),
            'name' => $this->input('name'),
            'trip_type' => $this->input('trip_type'),
            'driven_by' => $this->filled('driven_by') ? $this->input('driven_by') : $this->defaultDrivenBy(),
            'provider_id' => $this->input('provider_id'),
            'date' => $this->input('date'),
            'max_price' => $maxPrice,
            'min_price' => $minPrice,
            'brand_ids' => Helpers::decodeJsonToArray($this->input('brand_ids')),
            'category_ids' => Helpers::decodeJsonToArray($this->input('category_ids')),
            'seating_capacity' => Helpers::decodeJsonToArray($this->input('seating_capacity')),
            'air_condition' => $this->input('air_condition'),
            'no_air_condition' => $this->input('no_air_condition'),
            'transmission_type' => $this->listInput('transmission_type'),
            'rating' => $this->filled('rating') ? (float) $this->input('rating') : null,
            'vehicle_type' => $this->input('vehicle_type'),
            'fuel_type' => $this->input('fuel_type'),
            'sortby_price' => $this->input('sortby_price'),
            'top_rated' => $this->input('top_rated'),
        ];
    }

    /**
     * With no `driven_by`: a category browse (categories, no trip type, no pickup time) lists
     * every option (`any`); any other search stays driver-driven, as builds released before the
     * flow split expect.
     */
    protected function defaultDrivenBy(): ?string
    {
        $browsingCategory = Helpers::decodeJsonToArray($this->input('category_ids'))
            && ! $this->filled('trip_type') && ! $this->filled('date');

        return $browsingCategory ? VehicleService::ANY : null;
    }

    /** [min, max]: Min alone works; a Min above the Max is read the other way round. */
    private function priceFilter(): array
    {
        $min = $this->filled('min_price') ? (float) $this->input('min_price') : 0.0;
        $max = $this->filled('max_price') ? (float) $this->input('max_price') : null;

        return $max !== null && $max > 0 && $min > $max ? [$max, $min] : [$min, $max];
    }

    public function pickupLocation(): array
    {
        $location = Helpers::decodeJsonToArray($this->input('pickup_location'));

        return [data_get($location, 'lat'), data_get($location, 'lng')];
    }

    /** One value, a JSON array or a comma list (`automatic,manual`) — any of them gives a list. */
    private function listInput(string $key): array
    {
        $value = $this->input($key);
        if (is_array($value)) {
            return array_values(array_filter($value, 'filled'));
        }
        if (! filled($value)) {
            return [];
        }
        $decoded = is_string($value) && str_starts_with(trim($value), '[') ? Helpers::decodeJsonToArray($value) : null;

        return array_values(array_filter(is_array($decoded) ? $decoded : array_map('trim', explode(',', (string) $value)), 'filled'));
    }
}
