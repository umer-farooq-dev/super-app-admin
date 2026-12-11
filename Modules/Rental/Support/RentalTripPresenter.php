<?php

namespace Modules\Rental\Support;

use Modules\Rental\Entities\TripDetails;
use Modules\Rental\Http\Resources\Concerns\PresentsVehiclePrices;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\Vehicle;

/**
 * How a trip's type, length and per-unit rate read on the panels and the invoice.
 *
 * The rate comes from the vehicle snapshot frozen on the trip line, never the live vehicle: since
 * the flow split the snapshot carries `prices` (every flow × type); a line booked before it has
 * only the single legacy set (hourly_price, day_wise_price, distance_price).
 */
class RentalTripPresenter
{
    /**
     * The trip line's vehicle image: the live vehicle's thumbnail, or — once the vehicle is
     * deleted — the thumbnail named in the frozen snapshot (its file is kept while trips use it).
     */
    public static function vehicleImage(?TripDetails $detail, ?string $fallback = null): string
    {
        $fallback ??= asset('public/assets/admin/img/160x160/img2.jpg');
        if (! $detail) {
            return $fallback;
        }

        return data_get($detail->vehicle, 'thumbnailFullUrl')
            ?? \Modules\Rental\Services\Vehicle\VehicleService::snapshotThumbnailUrl($detail->vehicle_details)
            ?? $fallback;
    }

    public static function unitPrice(TripDetails $detail): float
    {
        $snapshot = (array) $detail->vehicle_details;
        $type = $detail->rental_type;
        $drivenBy = $detail->driven_by ?? RentalTripTypes::DRIVER;

        foreach ((array) ($snapshot['prices'] ?? []) as $row) {
            if (($row['driven_by'] ?? null) === $drivenBy && ($row['trip_type'] ?? null) === $type) {
                return (float) $row['price'];
            }
        }

        return (float) match ($type) {
            RentalTripTypes::HOURLY => $snapshot['hourly_price'] ?? 0,
            RentalTripTypes::DAY_WISE => $snapshot['day_wise_price'] ?? 0,
            default => $snapshot['distance_price'] ?? 0,
        };
    }

    /** "Hr", "Day", "Month" or the distance unit — what one unit of the rate is. */
    public static function unitLabel(?string $type, string $distanceUnitLabel): string
    {
        return match ($type) {
            RentalTripTypes::HOURLY => 'Hr',
            RentalTripTypes::DAY_WISE => translate('Day'),
            RentalTripTypes::MONTHLY => translate('messages.Month'),
            default => $distanceUnitLabel,
        };
    }

    /** "5 Hrs", "3 days", "2 months", or the distance — plus the stay on a round-way trip. */
    public static function length(Trips|TripDetails $trip): string
    {
        $type = $trip instanceof Trips ? $trip->trip_type : $trip->rental_type;
        $hours = (float) $trip->estimated_hours;
        $duration = $trip->duration !== null ? (float) $trip->duration : null;
        $number = fn (float $value) => rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

        $length = match ($type) {
            RentalTripTypes::HOURLY => $number($duration ?? $hours).' Hrs',
            RentalTripTypes::DAY_WISE => (int) ($duration ?? max(1, round($hours / TripMeasure::HOURS_PER_DAY))).' '.translate('days'),
            RentalTripTypes::MONTHLY => (int) ($duration ?? max(1, round($hours / (TripMeasure::HOURS_PER_DAY * TripMeasure::DAYS_PER_MONTH)))).' '.translate('messages.months'),
            default => (string) ($trip->distance_label ?? translate('N/A')),
        };

        if ($type === RentalTripTypes::ROUND_WAY && (int) $trip->stay_days > 0) {
            $length .= ' · '.(int) $trip->stay_days.' '.translate('messages.day_stay');
        }

        return $length;
    }

    /** Enabled rates of one flow, type => price, in the flow's display order. Needs `prices` loaded. */
    public static function rates(Vehicle $vehicle, string $drivenBy): array
    {
        $rates = [];
        foreach (RentalTripTypes::typesFor($drivenBy) as $type) {
            if (RentalTripTypes::vehicleAllows($vehicle, $drivenBy, $type)) {
                $rates[$type] = $vehicle->priceFor($drivenBy, $type);
            }
        }

        return $rates;
    }

    /**
     * The list's "Start from": the same figure the customer API sends — the lowest discounted rate
     * among the types customers can book (PresentsVehiclePrices). Load `prices` and, for the
     * provider-level switches, `provider.storeConfig`.
     */
    public static function startFrom(Vehicle $vehicle): ?float
    {
        static $pricing;
        $pricing ??= new class {
            use PresentsVehiclePrices;

            public function startFrom(Vehicle $vehicle): ?float
            {
                $start = $this->pricingBlock($vehicle, true)['start_from'] ?? null;

                return $start === null ? null : (float) $start;
            }
        };

        return $pricing->startFrom($vehicle);
    }

    /**
     * The vehicle's fare alone, as reports show it: the total with discounts added back and tax,
     * the additional charge, extra time and fuel / toll (pass-through) taken out. Before the
     * completion charges existed this was the whole of `trip_amount − tax − additional charge`.
     */
    public static function vehicleFare(Trips $trip): float
    {
        return (float) $trip->trip_amount + (float) $trip->coupon_discount_amount + (float) $trip->discount_on_trip
            + (float) $trip->ref_bonus_amount + (float) ($trip->proDiscount?->amount_saved ?? 0)
            - (float) $trip->additional_charge - (float) $trip->tax_amount
            - (float) $trip->extra_time_charge - (float) $trip->pass_through_amount;
    }

    /**
     * The ready-to-print values of the vendor trip details header: times, rent type, the booked
     * fuel / toll terms, the deposit strip, the payment method and who canceled. A value that has
     * nothing to show is null, so the view prints it only when it is set.
     */
    public static function detailLabels(Trips $trip): array
    {
        $time = fn ($value) => $value ? \App\CentralLogics\Helpers::time_date_format($value) : null;
        $terms = collect(data_get($trip->charges_snapshot, 'lines', []));
        $term = fn (string $key) => $trip->charges_snapshot
            ? translate($terms->contains(fn ($line) => ! empty($line[$key])) ? 'messages.Customer pays' : 'messages.Included')
            : null;
        $deposit = $trip->deposit && $trip->deposit->amount > 0 ? $trip->deposit : null;
        // The status-change times the trip has actually reached, oldest first (the old stepper's times).
        $statusTimes = collect(['confirmed' => 'Confirmed at', 'ongoing' => 'Started at', 'completed' => 'Completed at', 'canceled' => 'Canceled at', 'payment_failed' => 'Payment failed'])
            ->filter(fn ($label, $status) => $trip->getAttribute($status))
            ->map(fn ($label, $status) => ['label' => translate($label), 'value' => $time($trip->getAttribute($status))])
            ->values()
            ->all();
        $canceledBy = $trip->trip_status === 'canceled' && $trip->canceled_by && $trip->canceled_by !== 'none' ? $trip->canceled_by : null;

        return [
            'placedAtLabel' => $time($trip->created_at),
            'pickupAtLabel' => $time($trip->schedule_at),
            'pickupTimingLabel' => $trip->scheduled ? translate('Scheduled') : translate('Instant'),
            'estimatedEndLabel' => $time($trip->estimated_trip_end_time),
            'statusTimes' => $statusTimes,
            'rentTypeLabel' => self::rentType($trip),
            'fuelTermLabel' => $term('customer_bears_fuel_cost'),
            'tollTermLabel' => $term('customer_bears_toll_cost'),
            'depositAmountLabel' => $deposit ? \App\CentralLogics\Helpers::format_currency($deposit->amount) : null,
            'depositMethodLabel' => $deposit && $deposit->payment_method ? str_replace('_', ' ', $deposit->payment_method) : null,
            'paymentMethodLabel' => $trip->payment_method ? payment_method_label($trip->payment_method) : null,
            'canceledByLabel' => $canceledBy ? translate($canceledBy === 'user' ? 'customer' : $canceledBy) : null,
        ];
    }

    /** "Driver driven" / "Self driven" for report columns. */
    public static function rentType(Trips $trip): string
    {
        return RentalTripTypes::flowLabel($trip->driven_by ?? RentalTripTypes::DRIVER);
    }
}
