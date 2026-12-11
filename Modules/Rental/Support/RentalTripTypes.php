<?php

namespace Modules\Rental\Support;

use App\Models\Store;
use App\Services\System\BusinessSettingService;
use Illuminate\Validation\Rule;
use Modules\Rental\Entities\Vehicle;

/**
 * Which rental flows and trip types exist, and which may be booked.
 *
 * A type is bookable only when it is on at all three levels — the platform (admin Rental Booking
 * Setup), the provider (store_configs) and the vehicle (its flow switch plus an enabled, priced
 * `vehicle_prices` row). Every request rule, search filter and form reads this class, so the levels
 * cannot drift apart.
 *
 * Static with a per-request memo of the platform settings, like NotificationConfig; `forget()` is
 * the escape hatch for tests that change the settings mid-run.
 */
class RentalTripTypes
{
    public const DRIVER = 'driver';

    public const SELF = 'self';

    public const FLOWS = [self::DRIVER, self::SELF];

    public const HOURLY = 'hourly';

    public const DAY_WISE = 'day_wise';

    public const MONTHLY = 'monthly';

    public const ONE_WAY = 'one_way';

    public const ROUND_WAY = 'round_way';

    /** Trips booked before the flow split keep it; nothing new is ever written with it. */
    public const LEGACY_DISTANCE_WISE = 'distance_wise';

    public const DRIVER_TYPES = [self::HOURLY, self::DAY_WISE, self::MONTHLY, self::ONE_WAY, self::ROUND_WAY];

    /** One-way and round-way are never self-driven: the customer has to bring the vehicle back. */
    public const SELF_TYPES = [self::HOURLY, self::DAY_WISE, self::MONTHLY];

    public const TIME_TYPES = [self::HOURLY, self::DAY_WISE, self::MONTHLY];

    public const DISTANCE_TYPES = [self::ONE_WAY, self::ROUND_WAY];

    /** Every value the trip tables may hold. */
    public const STORED_TYPES = [self::HOURLY, self::LEGACY_DISTANCE_WISE, self::DAY_WISE, self::MONTHLY, self::ONE_WAY, self::ROUND_WAY];

    private const SETTING_KEYS = [self::DRIVER => 'rental_driver_driven', self::SELF => 'rental_self_driven'];

    private static ?array $platform = null;

    private static ?bool $digitalPayment = null;

    public static function typesFor(string $drivenBy): array
    {
        return $drivenBy === self::SELF ? self::SELF_TYPES : self::DRIVER_TYPES;
    }

    public static function settingKey(string $drivenBy): string
    {
        return self::SETTING_KEYS[$drivenBy];
    }

    /**
     * The platform switches, as {driver: {status, types}, self: {status, types}}. A missing or
     * malformed setting falls back to the pre-split behaviour: driver-driven on with every type,
     * self-driven off.
     */
    public static function platform(): array
    {
        if (self::$platform !== null) {
            return self::$platform;
        }

        $settings = app(BusinessSettingService::class);
        $resolved = [];
        foreach (self::FLOWS as $flow) {
            $value = $settings->value(self::SETTING_KEYS[$flow]);
            $resolved[$flow] = [
                'status' => is_array($value) ? (int) ($value['status'] ?? 0) : (int) ($flow === self::DRIVER),
                'types' => is_array($value) && is_array($value['types'] ?? null)
                    ? array_values(array_intersect(self::typesFor($flow), $value['types']))
                    : self::typesFor($flow),
            ];
        }

        return self::$platform = $resolved;
    }

    public static function forget(): void
    {
        self::$platform = null;
        self::$digitalPayment = null;
        BusinessSettingService::forgetCache();
    }

    public static function platformAllows(string $drivenBy, string $type): bool
    {
        $flow = self::platform()[$drivenBy] ?? null;

        return $flow && $flow['status'] && in_array($type, $flow['types'], true);
    }

    /** What a store offers, before any vehicle is considered. Needs `storeConfig` loaded. */
    public static function providerSettings(?Store $store): array
    {
        if ($store && ! $store->relationLoaded('storeConfig')) {
            // Loaded explicitly rather than lazily: preventLazyLoading throws outside production.
            $store->load('storeConfig');
        }
        $config = $store?->storeConfig;
        $resolved = [];
        foreach (self::FLOWS as $flow) {
            $status = $config?->{"rental_{$flow}_driven_status"};
            $types = $config?->{"rental_{$flow}_driven_types"};
            if (is_string($types)) {
                $types = json_decode($types, true);
            }
            $resolved[$flow] = [
                'status' => $status === null ? (int) ($flow === self::DRIVER) : (int) $status,
                // Null means "every type of that flow" — a store that never opened its settings.
                'types' => is_array($types) ? array_values(array_intersect(self::typesFor($flow), $types)) : self::typesFor($flow),
            ];
        }

        return $resolved;
    }

    public static function providerAllows(?Store $store, string $drivenBy, string $type): bool
    {
        $flow = self::providerSettings($store)[$drivenBy];

        return $flow['status'] && in_array($type, $flow['types'], true);
    }

    /** Needs `prices` loaded, or it queries once per vehicle. */
    public static function vehicleAllows(Vehicle $vehicle, string $drivenBy, string $type): bool
    {
        if (! in_array($type, self::typesFor($drivenBy), true) || ! $vehicle->{"{$drivenBy}_driven_status"}) {
            return false;
        }

        $row = $vehicle->priceRow($drivenBy, $type);

        return $row && $row->status && (float) $row->price > 0;
    }

    /** On at all three levels. The vehicle's `provider.storeConfig` and `prices` should be loaded. */
    public static function offered(Vehicle $vehicle, string $drivenBy, string $type): bool
    {
        return self::platformAllows($drivenBy, $type)
            && self::providerAllows($vehicle->provider, $drivenBy, $type)
            && self::vehicleAllows($vehicle, $drivenBy, $type);
    }

    /**
     * Offered at all three levels. Self-driven opens with the admin's Self-driven switch on Rental
     * Booking Setup (C-D24); the deposit and documents rules then apply to it.
     */
    public static function bookable(Vehicle $vehicle, string $drivenBy, string $type): bool
    {
        return self::offered($vehicle, $drivenBy, $type);
    }

    /**
     * What the apps need to draw the flow switch and trip-type picker: each flow's status and
     * types, plus whether it can be booked: a flow is bookable when the admin has it switched on.
     */
    public static function forConfig(): array
    {
        $config = [];
        foreach (self::platform() as $flow => $settings) {
            $config["{$flow}_driven"] = [
                'status' => (int) $settings['status'],
                'types' => $settings['types'],
                'bookable' => $flow === self::SELF ? self::selfDrivenBookable() : (bool) $settings['status'],
            ];
        }
        // How long the admin takes to process a deposit claim, for the customer's "may take up to" text.
        $deposits = app(\Modules\Rental\Services\Trip\TripDepositService::class);
        $time = $deposits->processingTime();
        $config['self_driven']['deposit_processing_days'] = $deposits->processingDays();
        // As entered, for an app that wants to show "5 hours" itself.
        $config['self_driven']['deposit_processing_time'] = $time['value'] ?? null;
        $config['self_driven']['deposit_processing_unit'] = $time['unit'] ?? null;
        // What a customer must upload to book self-driven, so the app can show this before login
        // (RentalCustomerDocumentService re-checks it per-user, against the same settings, at booking time).
        $config['self_driven']['documents'] = RentalCustomerDocuments::settings();

        return $config;
    }

    /**
     * Self-driven can be booked when the admin has it switched on (C-D24) and digital payment is on:
     * its security deposit is paid online (Figma 14 Oct, "Enable Digital Payment to activate
     * Self-Driven rentals").
     */
    public static function selfDrivenBookable(): bool
    {
        return (bool) self::platform()[self::SELF]['status'] && self::digitalPaymentEnabled();
    }

    /**
     * The self-driven deposit can be paid online: the digital payment switch (Business Settings →
     * Payment) is on AND at least one payment gateway is active. One query per request.
     */
    public static function digitalPaymentEnabled(): bool
    {
        return self::$digitalPayment ??= app(\App\Services\System\BusinessSettingService::class)->digitalPaymentEnabled()
            && self::hasActiveGateway();
    }

    /** At least one active payment gateway (the same rows Helpers::getActivePaymentGateways() lists). */
    private static function hasActiveGateway(): bool
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('addon_settings')) {
            return false;
        }

        $published = (int) data_get(config('get_payment_publish_status'), '0.is_published', 0) === 1;

        return \Illuminate\Support\Facades\DB::table('addon_settings')
            ->where('settings_type', 'payment_config')
            ->where('is_active', 1)
            ->when(! $published, fn ($query) => $query->whereIn('key_name', [
                'ssl_commerz', 'paypal', 'stripe', 'razor_pay', 'senang_pay', 'paytabs', 'paystack',
                'paymob_accept', 'paytm', 'flutterwave', 'liqpay', 'bkash', 'mercadopago',
            ]))
            ->exists();
    }

    /**
     * Requests from app builds released before the flow split carry no `driven_by` and may send
     * `distance_wise`. They are driver-driven, and `distance_wise` is read as one-way — the type
     * every legacy distance price was carried into.
     */
    public static function normalize(?string $drivenBy, ?string $type): array
    {
        $legacyClient = $drivenBy === null || $drivenBy === '';
        $drivenBy = $legacyClient ? self::DRIVER : $drivenBy;

        if ($type === self::LEGACY_DISTANCE_WISE) {
            $type = self::ONE_WAY;
        }

        return [$drivenBy, $type, $legacyClient];
    }

    /** Validation for a booking-side `trip_type` / `rental_type` field: new types plus the legacy alias. */
    public static function requestTypeRule(): array
    {
        return [Rule::in(array_merge(self::DRIVER_TYPES, [self::LEGACY_DISTANCE_WISE]))];
    }

    public static function drivenByRule(): array
    {
        return ['nullable', Rule::in(self::FLOWS)];
    }

    /** Labels for panels, exports and invoices, legacy included. */
    public static function label(?string $type): string
    {
        return match ($type) {
            self::HOURLY => translate('messages.hourly'),
            self::DAY_WISE => translate('messages.day_wise'),
            self::MONTHLY => translate('messages.monthly'),
            self::ONE_WAY => translate('messages.one_way'),
            self::ROUND_WAY => translate('messages.round_way'),
            self::LEGACY_DISTANCE_WISE => translate('messages.distance_wise'),
            default => (string) $type,
        };
    }

    public static function flowLabel(?string $drivenBy): string
    {
        return $drivenBy === self::SELF ? translate('messages.self_driven') : translate('messages.driver_driven');
    }
}
