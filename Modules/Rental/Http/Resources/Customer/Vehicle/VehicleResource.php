<?php

namespace Modules\Rental\Http\Resources\Customer\Vehicle;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;
use Modules\Rental\Http\Resources\Concerns\PresentsVehiclePrices;

class VehicleResource extends BaseResource
{
    use PresentsVehiclePrices;

    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'id' => $this->resource->id,
            'name' => $this->resource->name,
            'slug' => $this->resource->slug,
            'description' => $this->resource->description,
            'provider_id' => $this->resource->provider_id,
            'model' => $this->resource->model,
            'type' => $this->resource->type,
            'engine_capacity' => $this->resource->engine_capacity,
            'engine_power' => $this->resource->engine_power,
            'seating_capacity' => $this->resource->seating_capacity,
            'bag_capacity' => $this->resource->bag_capacity,
            'air_condition' => $this->resource->air_condition,
            'fuel_type' => $this->resource->fuel_type,
            'transmission_type' => $this->resource->transmission_type,
            'trip_hourly' => $this->resource->trip_hourly,
            'trip_distance' => $this->resource->trip_distance,
            'trip_day_wise' => $this->resource->trip_day_wise,
            'day_wise_price' => $this->resource->day_wise_price,
            'hourly_price' => $this->resource->hourly_price,
            'distance_price' => $this->resource->distance_price,
            'discount_type' => $this->resource->discount_type,
            'discount_price' => $this->resource->discount_price,
            'status' => $this->resource->status,
            'new_tag' => $this->resource->new_tag,
            'avg_rating' => $this->resource->avg_rating,
            'total_reviews' => $this->resource->total_reviews,
            'thumbnail_full_url' => $this->resource->thumbnail_full_url,
            'images_full_url' => $this->resource->images_full_url,
            'total_vehicle_count' => $this->whenHas('total_vehicle_count'),
            // Wishlist only: false for a saved vehicle that can't be booked now.
            'is_available' => $this->whenHas('is_available'),
            'verified_seller' => Helpers::get_verified_seller_status($this->resource->provider, $this->resource->provider?->storeConfig),
            'provider' => $this->whenLoaded('provider', fn () => array_merge(
                $this->resource->provider->append(Store::IMAGE_URL_APPENDS)->toArray(),
                ['is_open' => (bool) $this->resource->provider->is_open]
            )),
        ], $this->pricingBlock($this->resource, true));
    }
}
