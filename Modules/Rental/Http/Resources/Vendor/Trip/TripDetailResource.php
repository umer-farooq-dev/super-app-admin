<?php

namespace Modules\Rental\Http\Resources\Vendor\Trip;

use Illuminate\Http\Request;
use Modules\Rental\Http\Resources\Concerns\PresentsTripCharges;
use Modules\Rental\Services\Vehicle\VehicleService;
use Modules\Rental\Support\RentalCustomerDocuments;

class TripDetailResource extends TripResource
{
    use PresentsTripCharges;

    public function toArray(Request $request): array
    {
        $charges = $this->chargesBlock($this->resource);
        // The document type's display name ("Driving license", "National ID", "Passport") next to the raw key.
        if (is_array($charges['customer_documents'] ?? null)) {
            $charges['customer_documents'] = array_map(
                fn (array $document) => $document + ['label' => RentalCustomerDocuments::label((string) $document['type'])],
                $charges['customer_documents']
            );
        }

        return array_merge(parent::toArray($request), [
            'customer' => $this->whenLoaded('customer', fn () => $this->customer()),
            'provider' => $this->whenLoaded('provider', fn () => $this->provider()),
            'vehicle_identity' => $this->whenLoaded('vehicle_identity', fn () => $this->vehicleIdentities()),
            'trip_details' => $this->whenLoaded('trip_details', fn () => $this->tripDetails()),
        ], $charges);
    }

    private function customer(): mixed
    {
        return $this->resource->customer?->append('image_full_url');
    }

    private function provider(): mixed
    {
        return $this->resource->provider?->append(['logo_full_url', 'cover_photo_full_url']);
    }

    /** Add URL companions to the immutable vehicle media snapshot and the current vehicle. */
    private function tripDetails(): array
    {
        return $this->resource->trip_details->map(function ($detail) {
            $detail->vehicle?->append('thumbnail_full_url');
            $payload = $detail->toArray();
            $snapshot = $payload['vehicle_details'] ?? null;
            $thumbnailUrl = VehicleService::snapshotThumbnailUrl($snapshot)
                ?? $detail->vehicle?->thumbnail_full_url;
            $imageUrls = VehicleService::snapshotImageUrls($snapshot);

            if (is_array($snapshot)) {
                $snapshot['thumbnail_full_url'] = $thumbnailUrl;
                $snapshot['images_full_url'] = $imageUrls;
                $payload['vehicle_details'] = $snapshot;
            }

            $payload['vehicle_image_full_url'] = $thumbnailUrl;
            $payload['vehicle_images_full_url'] = $imageUrls;

            return $payload;
        })->values()->all();
    }

    /** Assigned driver and vehicle-unit rows are raw models, so append their media URLs explicitly. */
    private function vehicleIdentities(): array
    {
        return $this->resource->vehicle_identity->map(function ($identity) {
            $identity->driver_data?->append('image_full_url');
            $identity->vehicles?->append('thumbnail_full_url');

            return $identity->toArray();
        })->values()->all();
    }
}
