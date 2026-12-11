<?php

namespace Modules\Rental\Http\Resources\Customer\Trip;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;
use Modules\Rental\Http\Resources\Concerns\PresentsTripCharges;
use Modules\Rental\Services\Vehicle\VehicleService;

class TripResource extends BaseResource
{
    use PresentsTripCharges;

    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'id' => $this->resource->id,
            'trip_amount' => $this->resource->trip_amount,
            'discount_on_trip' => $this->resource->discount_on_trip,
            'coupon_discount_amount' => $this->resource->coupon_discount_amount,
            'pro_discount' => $this->resource->pro_discount,
            'trip_status' => $this->resource->trip_status,
            'payment_status' => $this->resource->payment_status,
            // The fare's method (cash_payment, wallet, digital_payment, partial_payment, or a
            // gateway key); the deposit's method is in the `deposit` block.
            'payment_method' => $this->resource->payment_method,
            // Drives the app's "Pay Now" button: `pending_confirmation` is cash chosen on a trip
            // whose provider must confirm receipt before it counts as paid (self-driven trips with
            // a security deposit) -- distinct from `none`, where no payment has been attempted yet.
            'payment_action_state' => $this->paymentActionState(),
            // Who cancelled (customer, vendor, admin), why, and the free note. A provider's deny
            // is a cancel with canceled_by = vendor.
            'canceled_by' => match ($this->resource->canceled_by) {
                'user', 'customer' => 'customer',
                'vendor' => 'vendor',
                'admin' => 'admin',
                default => null,
            },
            'cancellation_reason' => $this->resource->cancellation_reason,
            'cancellation_note' => $this->resource->cancellation_note,
            'tax_amount' => $this->resource->tax_amount,
            'tax_status' => $this->resource->tax_status,
            'tax_percentage' => $this->resource->tax_percentage,
            'trip_type' => $this->resource->trip_type,
            'driven_by' => $this->resource->driven_by ?? 'driver',
            // Self-driven deposit: `deposit_status` unpaid means the app shows "Pay deposit".
            'security_deposit' => (float) ($this->resource->deposit?->amount ?? 0),
            'deposit_status' => $this->resource->deposit?->status ?? 'none',
            // In the trip type's unit (hours, days, months); null for distance trips and for
            // trips booked before the flow split, which carry `estimated_hours` instead.
            'duration' => $this->resource->duration,
            'return_at' => $this->resource->return_at,
            'stay_days' => (int) $this->resource->stay_days,
            'additional_charge' => $this->resource->additional_charge,
            // `trips.distance` is MEASURED kilometres, always (D2), and stays as it is.
            'distance' => $this->resource->distance,
            // §3.4 — the same three keys the store payload carries, so a client is not left
            // holding a bare number it cannot name. Both units are always emitted; only
            // `distance_label` follows `distance_unit`. Additive, so older builds are unaffected.
            ...app(\App\Services\System\DistanceService::class)->keysFromKilometres($this->resource->distance),
            'distance_label' => $this->resource->distance_label,
            'estimated_hours' => $this->resource->estimated_hours,
            'pickup_location' => $this->resource->pickup_location,
            'destination_location' => $this->resource->destination_location,
            'trip_note' => $this->resource->trip_note,
            'schedule_at' => $this->resource->schedule_at,
            // 1 = booked for later, 0 = instant (its schedule_at is the booking time).
            'scheduled' => (int) $this->resource->scheduled,
            // The contact given at booking: contact_person_name / _number / _email.
            'user_info' => $this->userInfo(),
            'quantity' => $this->resource->quantity,
            'estimated_trip_end_time' => $this->resource->estimated_trip_end_time,
            'created_at' => $this->resource->created_at,
            'updated_at' => $this->resource->updated_at,
            'trip_details' => $this->whenLoaded('trip_details', fn () => $this->tripDetails()),
            'vehicle_identity' => $this->whenLoaded('vehicle_identity'),
            'provider' => $this->whenLoaded('provider', fn () => $this->provider()),
        ], $this->chargesBlock($this->resource));
    }

    /**
     * Keep the existing provider payload and add resolvable image URLs beside its filenames.
     */
    private function provider(): mixed
    {
        return $this->resource->provider?->append(['logo_full_url', 'cover_photo_full_url']);
    }

    /**
     * Add full vehicle image URLs without replacing the filename fields older clients use.
     *
     * The snapshot is the image that was booked and remains usable if the live vehicle is edited
     * or deleted. The live relation is retained for clients that already consume it.
     */
    private function tripDetails(): array
    {
        return $this->resource->trip_details->map(function ($detail) {
            $detail->vehicle?->append('thumbnail_full_url');
            $payload = $detail->toArray();
            $snapshot = $payload['vehicle_details'] ?? null;
            $snapshotUrl = VehicleService::snapshotThumbnailUrl($snapshot);
            $vehicleUrl = $snapshotUrl ?? $detail->vehicle?->thumbnail_full_url;

            if (is_array($snapshot)) {
                $snapshot['thumbnail_full_url'] = $vehicleUrl;
                $payload['vehicle_details'] = $snapshot;
            }

            $payload['vehicle_image_full_url'] = $vehicleUrl;

            return $payload;
        })->values()->all();
    }

    private function userInfo(): ?array
    {
        $info = $this->resource->user_info;
        $info = is_array($info) ? $info : json_decode((string) $info, true);

        return is_array($info) ? $info : null;
    }

    public static function paymentActionStateFor(mixed $trip): string
    {
        if ($trip->payment_status === 'unpaid' && $trip->payment_method === 'cash_payment') {
            return 'pending_confirmation';
        }

        return match ($trip->payment_status) {
            'paid' => 'paid',
            'partially_paid' => 'partially_paid',
            default => 'none',
        };
    }

    private function paymentActionState(): string
    {
        return self::paymentActionStateFor($this->resource);
    }
}
