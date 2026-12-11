<?php

namespace Modules\Rental\Support;

use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Rental\Entities\Vehicle;

/**
 * The price & charge part of a vehicle form, read the same way by the admin form, the vendor form
 * and the vendor app — before the flow split each of the three validated it inline, differently.
 *
 * New shape (both flows):
 *   driver_driven_status, self_driven_status                      0|1
 *   prices[driver|self][<trip type>][status|price]                e.g. prices[driver][monthly][price]
 *   driver_discount_type, driver_discount, self_discount_type, self_discount
 *   round_way_stay_charge, bag_capacity
 *   customer_bears_fuel_cost, customer_bears_toll_cost, security_deposit_status, security_deposit,
 *   extra_time_charge_status, extra_time_charge_unit, driver_extra_time_charge, self_extra_time_charge
 *     ("other charges": snapshotted on each trip at booking (RentalTripCharges) and charged at
 *     completion (TripSettlementService); a request without one leaves it as it was, so app
 *     builds that don't send them change nothing)
 * `prices` may also arrive as a JSON string (multipart requests from the apps).
 *
 * Legacy shape (app builds before the split, bulk import): trip_hourly + hourly_price,
 * trip_day_wise + day_wise_price, trip_distance + distance_price, discount_type + discount_price.
 * It is read as the driver-driven hourly, day-wise and one-way rates and the driver discount, and
 * leaves every other rate as it was.
 */
class VehiclePricingInput
{
    public const EXTRA_TIME_UNITS = ['minute', 'hour'];

    private const CHARGE_FLAGS = ['customer_bears_fuel_cost', 'customer_bears_toll_cost', 'security_deposit_status', 'extra_time_charge_status'];

    private const CHARGE_AMOUNTS = ['security_deposit', 'driver_extra_time_charge', 'self_extra_time_charge'];

    public static function rules(): array
    {
        return [
            'driver_driven_status' => 'nullable|boolean',
            'self_driven_status' => 'nullable|boolean',
            'driver_discount_type' => ['nullable', Rule::in(['percent', 'amount'])],
            'driver_discount' => 'nullable|numeric|min:0',
            'self_discount_type' => ['nullable', Rule::in(['percent', 'amount'])],
            'self_discount' => 'nullable|numeric|min:0',
            'round_way_stay_charge' => 'nullable|numeric|min:0',
            'bag_capacity' => 'nullable|integer|min:1|max:'.VehicleFormInput::BAG_CAPACITY_MAX,
            'customer_bears_fuel_cost' => 'nullable|boolean',
            'customer_bears_toll_cost' => 'nullable|boolean',
            'security_deposit_status' => 'nullable|boolean',
            'security_deposit' => 'nullable|numeric|min:0',
            'extra_time_charge_status' => 'nullable|boolean',
            'extra_time_charge_unit' => ['nullable', Rule::in(self::EXTRA_TIME_UNITS)],
            'driver_extra_time_charge' => 'nullable|numeric|min:0',
            'self_extra_time_charge' => 'nullable|numeric|min:0',
            'discount_type' => ['nullable', Rule::in(['percent', 'amount'])],
            'discount_price' => 'nullable|numeric|min:0',
        ];
    }

    public static function isLegacy(Request $request): bool
    {
        return ! $request->has('prices') && ! $request->has('driver_driven_status');
    }

    /**
     * On update (a `$vehicle`), a flow none of whose trip types is offered (platform or `$store` off) keeps
     * the vehicle's own switch whatever the request sends, and is listed in `kept_flows`.
     *
     * @return array{flows: array<string, int>, rows: list<array{driven_by: string, trip_type: string, price: float, status: int}>, discounts: array, round_way_stay_charge: ?float, bag_capacity: ?int, legacy: bool, kept_flows: list<string>}
     */
    public static function fromRequest(Request $request, ?Store $store = null, ?Vehicle $vehicle = null): array
    {
        if (self::isLegacy($request)) {
            return self::fromLegacy($request);
        }

        $prices = self::pricesArray($request);
        $rows = [];
        foreach (RentalTripTypes::FLOWS as $flow) {
            foreach (RentalTripTypes::typesFor($flow) as $type) {
                $entry = $prices[$flow][$type] ?? [];
                $rows[] = [
                    'driven_by' => $flow,
                    'trip_type' => $type,
                    'price' => max(0.0, (float) ($entry['price'] ?? 0)),
                    'status' => (int) filter_var($entry['status'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];
            }
        }

        $flows = [
            RentalTripTypes::DRIVER => (int) $request->boolean('driver_driven_status'),
            RentalTripTypes::SELF => (int) $request->boolean('self_driven_status'),
        ];
        $kept = [];
        if ($vehicle) {
            $allowed = self::allowedTypes($store);
            foreach ($flows as $flow => $on) {
                if ($allowed[$flow] === []) {
                    $flows[$flow] = (int) $vehicle->{"{$flow}_driven_status"};
                    $kept[] = $flow;
                }
            }
        }

        // The deposit belongs to self-driven trips only. A request that switches self driven off
        // also clears it, so a vehicle never keeps a deposit it can't charge; one that doesn't say
        // (an older app build) leaves it as it was.
        $charges = self::charges($request);
        if ($request->has('self_driven_status') && ! $flows[RentalTripTypes::SELF] && array_key_exists('security_deposit_status', $charges)) {
            $charges['security_deposit_status'] = 0;
        }

        return [
            'flows' => $flows,
            'rows' => $rows,
            'discounts' => [
                RentalTripTypes::DRIVER => [self::discountType($request->input('driver_discount_type')), (float) $request->input('driver_discount', 0)],
                RentalTripTypes::SELF => [self::discountType($request->input('self_discount_type')), (float) $request->input('self_discount', 0)],
            ],
            'round_way_stay_charge' => (float) $request->input('round_way_stay_charge', 0),
            'bag_capacity' => $request->filled('bag_capacity') ? (int) $request->input('bag_capacity') : null,
            'charges' => $charges,
            'legacy' => false,
            'kept_flows' => $kept,
        ];
    }

    /** Only the other charges the request carries, so a client that sends none changes none. */
    private static function charges(Request $request): array
    {
        $charges = [];
        foreach (self::CHARGE_FLAGS as $flag) {
            if ($request->has($flag)) {
                $charges[$flag] = (int) $request->boolean($flag);
            }
        }
        foreach (self::CHARGE_AMOUNTS as $amount) {
            if ($request->has($amount)) {
                $charges[$amount] = max(0.0, (float) $request->input($amount, 0));
            }
        }
        if ($request->has('extra_time_charge_unit')) {
            $charges['extra_time_charge_unit'] = in_array($request->input('extra_time_charge_unit'), self::EXTRA_TIME_UNITS, true)
                ? $request->input('extra_time_charge_unit')
                : self::EXTRA_TIME_UNITS[0];
        }

        return $charges;
    }

    /**
     * The trip types a vehicle of this provider may be priced for, as {driver: [...], self: [...]}:
     * what the admin allows for the whole platform (Rental Booking Setup) and, once the provider
     * has saved its Rental settings (a store_configs row), what the provider offers as well. A
     * store with no row yet has made no choice, so only the platform limits it. `null` = platform only.
     */
    public static function allowedTypes(?Store $store): array
    {
        $platform = RentalTripTypes::platform();
        if ($store && ! $store->relationLoaded('storeConfig')) {
            $store->load('storeConfig');
        }
        $provider = $store?->storeConfig ? RentalTripTypes::providerSettings($store) : null;

        $allowed = [];
        foreach (RentalTripTypes::FLOWS as $flow) {
            $types = $platform[$flow]['status'] ? $platform[$flow]['types'] : [];
            if ($provider !== null) {
                $types = $provider[$flow]['status'] ? array_intersect($types, $provider[$flow]['types']) : [];
            }
            $allowed[$flow] = array_values($types);
        }

        return $allowed;
    }

    /**
     * A fare already saved on the vehicle for a type that has since been switched off: it is kept
     * as it is (not bookable, not editable), so sending it back unchanged is not an error.
     */
    public static function isLockedFare(?Vehicle $vehicle, string $flow, string $type): bool
    {
        $row = $vehicle?->priceRow($flow, $type);

        return $row && $row->status && (float) $row->price > 0;
    }

    /**
     * Business rules a field rule can't express: a flow that is on must offer a priced type, a type
     * the admin or the provider switched off can't be priced, and so on.
     *
     * @param Store|null $store    the vehicle's provider; null limits by the platform settings only
     * @param Vehicle|null $vehicle on update, so fares saved before a type was switched off may stay
     */
    public static function validate(Validator $validator, Request $request, ?Store $store = null, ?Vehicle $vehicle = null): void
    {
        $pricing = self::fromRequest($request, $store, $vehicle);
        $allowed = self::allowedTypes($store);
        $vehicle?->loadMissing('prices');
        $byFlow = [];
        foreach ($pricing['rows'] as $row) {
            $field = $pricing['legacy'] ? self::legacyField($row['trip_type']) : "prices.{$row['driven_by']}.{$row['trip_type']}.price";
            $isAllowed = in_array($row['trip_type'], $allowed[$row['driven_by']] ?? [], true);
            if ($row['status'] && ! $isAllowed) {
                $saved = $vehicle?->priceRow($row['driven_by'], $row['trip_type']);
                $unchanged = self::isLockedFare($vehicle, $row['driven_by'], $row['trip_type'])
                    && abs((float) $saved->price - $row['price']) < 0.0001;
                if (! $unchanged) {
                    $validator->errors()->add($field, translate('messages.:type is not offered for :flow trips by the admin or provider settings', [
                        'type' => RentalTripTypes::label($row['trip_type']),
                        'flow' => RentalTripTypes::flowLabel($row['driven_by']),
                    ]));
                }

                continue;
            }
            if ($row['status'] && $row['price'] <= 0) {
                $validator->errors()->add($field, translate('messages.Enter a price for every trip type you turn on'));
            }
            if ($row['status'] && $row['price'] > 0) {
                $byFlow[$row['driven_by']][$row['trip_type']] = $row['price'];
            }
        }

        if ($pricing['legacy']) {
            if (empty($byFlow[RentalTripTypes::DRIVER])) {
                $validator->errors()->add('trip_hourly', translate('messages.Turn on at least one trip type with a price'));
            }
        } else {
            foreach ($pricing['flows'] as $flow => $on) {
                if ($on && ! in_array($flow, $pricing['kept_flows'], true) && empty($byFlow[$flow])) {
                    $validator->errors()->add("{$flow}_driven_status", translate('messages.Turn on at least one trip type with a price for each rental option you offer'));
                }
            }
            if (! array_filter($pricing['flows'])) {
                $validator->errors()->add('driver_driven_status', translate('messages.Turn on at least one rental option'));
            }
        }

        $charges = $pricing['charges'] ?? [];
        if (($charges['security_deposit_status'] ?? 0) && ($charges['security_deposit'] ?? 0) <= 0) {
            $validator->errors()->add('security_deposit', translate('messages.Enter the security deposit amount'));
        }
        if ($charges['extra_time_charge_status'] ?? 0) {
            foreach ($pricing['flows'] as $flow => $on) {
                if ($on && ! in_array($flow, $pricing['kept_flows'], true) && ($charges["{$flow}_extra_time_charge"] ?? 0) <= 0) {
                    $validator->errors()->add("{$flow}_extra_time_charge", translate('messages.Enter the extra time charge for each rental option you offer'));
                }
            }
        }

        foreach ($pricing['discounts'] as $flow => [$type, $value]) {
            if ($value <= 0) {
                continue;
            }
            $field = $pricing['legacy'] ? 'discount_price' : "{$flow}_discount";
            if ($type === 'percent' && $value >= 100) {
                $validator->errors()->add($field, translate('messages.A percentage discount must be less than the full price'));
            }
            // A kept flow's fares are the saved ones (locked fares never reach $byFlow).
            // Fares by trip type, so the message can name the one the discount was compared with.
            $prices = in_array($flow, $pricing['kept_flows'] ?? [], true)
                ? array_filter(array_combine(RentalTripTypes::typesFor($flow), array_map(
                    fn ($type) => self::isLockedFare($vehicle, $flow, $type) ? (float) $vehicle->priceRow($flow, $type)->price : 0,
                    RentalTripTypes::typesFor($flow)
                )))
                : ($byFlow[$flow] ?? []);
            if ($type === 'amount' && $value > min($prices ?: [0])) {
                $validator->errors()->add($field, self::discountAboveFareMessage($prices));
            }
        }
    }

    /** "… the lowest fare: Round way at $10.00/mi" -- which fare a fixed discount was compared with (QA VEN-R19). */
    private static function discountAboveFareMessage(array $prices): string
    {
        if ($prices === []) {
            return translate('messages.Discount cannot exceed price');
        }

        $lowestType = array_search(min($prices), $prices, true);
        $fare = \App\CentralLogics\Helpers::format_currency(min($prices))
            .(in_array($lowestType, RentalTripTypes::DISTANCE_TYPES, true) ? '/'.app(\App\Services\System\DistanceService::class)->unitLabel() : '');

        return translate('messages.A fixed discount cannot be more than the lowest fare: :type at :fare', [
            'type' => ucfirst(RentalTripTypes::label((string) $lowestType)),
            'fare' => $fare,
        ]);
    }

    /** The business-rule errors on their own, for controllers that validate inline. */
    public static function errors(Request $request, ?Store $store = null, ?Vehicle $vehicle = null): ?\Illuminate\Support\MessageBag
    {
        $validator = validator([], []);
        $validator->passes();
        self::validate($validator, $request, $store, $vehicle);

        return $validator->errors()->isNotEmpty() ? $validator->errors() : null;
    }

    /**
     * Bulk-sheet columns, one per flow × type ("DriverMonthlyPrice", "SelfHourlyPrice", …) with a
     * price of 0 meaning off. A sheet in the pre-split format (TripHourly / HourlyPrice …) is read
     * as the legacy shape, so old exports still import.
     */
    public const SHEET_PRICE_COLUMNS = [
        'driver' => ['hourly' => 'DriverHourlyPrice', 'day_wise' => 'DriverDayWisePrice', 'monthly' => 'DriverMonthlyPrice', 'one_way' => 'DriverOneWayPrice', 'round_way' => 'DriverRoundWayPrice'],
        'self' => ['hourly' => 'SelfHourlyPrice', 'day_wise' => 'SelfDayWisePrice', 'monthly' => 'SelfMonthlyPrice'],
    ];

    /** Sheet column → form field for the other charges; a sheet without them leaves them as they were. */
    public const SHEET_CHARGE_COLUMNS = [
        'CustomerBearsFuelCost' => 'customer_bears_fuel_cost',
        'CustomerBearsTollCost' => 'customer_bears_toll_cost',
        'SecurityDepositStatus' => 'security_deposit_status',
        'SecurityDeposit' => 'security_deposit',
        'ExtraTimeChargeStatus' => 'extra_time_charge_status',
        'ExtraTimeChargeUnit' => 'extra_time_charge_unit',
        'DriverExtraTimeCharge' => 'driver_extra_time_charge',
        'SelfExtraTimeCharge' => 'self_extra_time_charge',
    ];

    public static function fromSheetRow(array $row): array
    {
        if (! array_key_exists('DriverDrivenStatus', $row)) {
            return self::fromLegacy(new Request([
                'trip_hourly' => $row['TripHourly'] ?? 0, 'hourly_price' => $row['HourlyPrice'] ?? 0,
                'trip_day_wise' => $row['TripDayWise'] ?? 0, 'day_wise_price' => $row['DayWisePrice'] ?? 0,
                'trip_distance' => $row['TripDistance'] ?? 0, 'distance_price' => $row['DistancePrice'] ?? 0,
                'discount_type' => $row['DiscountType'] ?? null, 'discount_price' => $row['DiscountPrice'] ?? 0,
                'bag_capacity' => $row['BagCapacity'] ?? null,
            ]));
        }

        $prices = [];
        foreach (self::SHEET_PRICE_COLUMNS as $flow => $columns) {
            foreach ($columns as $type => $column) {
                $price = (float) ($row[$column] ?? 0);
                $prices[$flow][$type] = ['price' => $price, 'status' => $price > 0];
            }
        }

        return self::fromRequest(new Request([
            'driver_driven_status' => $row['DriverDrivenStatus'] ?? 1,
            'self_driven_status' => $row['SelfDrivenStatus'] ?? 0,
            'prices' => $prices,
            'driver_discount_type' => $row['DriverDiscountType'] ?? 'percent',
            'driver_discount' => $row['DriverDiscount'] ?? 0,
            'self_discount_type' => $row['SelfDiscountType'] ?? 'percent',
            'self_discount' => $row['SelfDiscount'] ?? 0,
            'round_way_stay_charge' => $row['RoundWayStayCharge'] ?? 0,
            'bag_capacity' => $row['BagCapacity'] ?? null,
        ] + self::sheetCharges($row)));
    }

    private static function sheetCharges(array $row): array
    {
        $charges = [];
        foreach (self::SHEET_CHARGE_COLUMNS as $column => $field) {
            if (array_key_exists($column, $row) && $row[$column] !== '' && $row[$column] !== null) {
                $charges[$field] = $row[$column];
            }
        }

        return $charges;
    }

    /** The same columns for an export, read from a vehicle with `prices` loaded. */
    public static function sheetColumns(\Modules\Rental\Entities\Vehicle $vehicle): array
    {
        $columns = [
            'DriverDrivenStatus' => (int) $vehicle->driver_driven_status,
            'SelfDrivenStatus' => (int) $vehicle->self_driven_status,
        ];
        foreach (self::SHEET_PRICE_COLUMNS as $flow => $types) {
            foreach ($types as $type => $column) {
                $columns[$column] = $vehicle->priceFor($flow, $type);
            }
        }

        return $columns + [
            'DriverDiscountType' => $vehicle->driver_discount_type,
            'DriverDiscount' => (float) $vehicle->driver_discount,
            'SelfDiscountType' => $vehicle->self_discount_type,
            'SelfDiscount' => (float) $vehicle->self_discount,
            'RoundWayStayCharge' => (float) $vehicle->round_way_stay_charge,
            'BagCapacity' => $vehicle->bag_capacity,
        ] + array_map(fn ($field) => is_numeric($vehicle->{$field}) ? (float) $vehicle->{$field} : $vehicle->{$field}, self::SHEET_CHARGE_COLUMNS);
    }

    private static function fromLegacy(Request $request): array
    {
        $rows = [];
        foreach ([
            RentalTripTypes::HOURLY => ['trip_hourly', 'hourly_price'],
            RentalTripTypes::DAY_WISE => ['trip_day_wise', 'day_wise_price'],
            RentalTripTypes::ONE_WAY => ['trip_distance', 'distance_price'],
        ] as $type => [$flag, $price]) {
            $rows[] = [
                'driven_by' => RentalTripTypes::DRIVER,
                'trip_type' => $type,
                'price' => max(0.0, (float) $request->input($price, 0)),
                'status' => (int) $request->boolean($flag),
            ];
        }

        return [
            // Flow switches are left as they are: an old app has none to send.
            'flows' => [],
            'rows' => $rows,
            'discounts' => [RentalTripTypes::DRIVER => [self::discountType($request->input('discount_type')), (float) $request->input('discount_price', 0)]],
            'round_way_stay_charge' => null,
            'bag_capacity' => $request->filled('bag_capacity') ? (int) $request->input('bag_capacity') : null,
            'charges' => [],
            'legacy' => true,
            'kept_flows' => [],
        ];
    }

    private static function pricesArray(Request $request): array
    {
        $prices = $request->input('prices', []);
        if (is_string($prices)) {
            $prices = json_decode($prices, true);
        }

        return is_array($prices) ? $prices : [];
    }

    private static function discountType(mixed $type): string
    {
        return in_array($type, ['percent', 'amount'], true) ? $type : 'percent';
    }

    private static function legacyField(string $type): string
    {
        return match ($type) {
            RentalTripTypes::HOURLY => 'hourly_price',
            RentalTripTypes::DAY_WISE => 'day_wise_price',
            default => 'distance_price',
        };
    }
}
