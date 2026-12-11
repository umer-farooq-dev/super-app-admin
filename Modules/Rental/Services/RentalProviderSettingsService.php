<?php

namespace Modules\Rental\Services;

use App\Models\Store;
use App\Models\StoreConfig;
use App\Services\BaseService;
use Modules\Rental\Support\RentalTripTypes;

/**
 * A provider's own switches for the two rental flows: the middle of the three levels a trip type
 * has to be on at. Read and written here for the admin provider settings, the vendor provider
 * setup and the vendor app alike.
 *
 * A provider can only narrow what the platform allows. Unlike the platform, a provider may switch
 * both flows off: it is then simply not bookable, like a temporarily closed store.
 */
class RentalProviderSettingsService extends BaseService
{
    /**
     * @return array{driver: array{status: int, types: list<string>, platform_status: int, platform_types: list<string>}, self: array{...}}
     */
    public function forStore(Store $store): array
    {
        $store->loadMissing('storeConfig');
        $own = RentalTripTypes::providerSettings($store);
        $platform = RentalTripTypes::platform();

        $settings = [];
        foreach (RentalTripTypes::FLOWS as $flow) {
            $settings[$flow] = [
                'status' => $own[$flow]['status'],
                'types' => $own[$flow]['types'],
                'all_types' => RentalTripTypes::typesFor($flow),
                'platform_status' => $platform[$flow]['status'],
                'platform_types' => $platform[$flow]['types'],
                'bookable' => $flow === RentalTripTypes::SELF ? RentalTripTypes::selfDrivenBookable() : true,
            ];
        }

        return $settings;
    }

    /**
     * What the platform has switched off can't be edited on the form (its inputs are disabled and
     * never posted), so those parts keep the store's own earlier choice instead of being read as
     * "off" — otherwise the store would stay off after the admin switched them back on.
     *
     * @param array{driver?: array{status?: mixed, types?: array}, self?: array{status?: mixed, types?: array}} $input
     */
    public function save(Store $store, array $input): void
    {
        $store->loadMissing('storeConfig');
        $current = RentalTripTypes::providerSettings($store);
        $platform = RentalTripTypes::platform();
        $config = StoreConfig::firstOrNew(['store_id' => $store->id]);

        foreach (RentalTripTypes::FLOWS as $flow) {
            if (! $platform[$flow]['status']) {
                $status = $current[$flow]['status'];
                $types = $current[$flow]['types'];
            } else {
                $submitted = array_intersect($platform[$flow]['types'], (array) ($input[$flow]['types'] ?? []));
                $locked = array_diff($current[$flow]['types'], $platform[$flow]['types']);
                $types = array_values(array_intersect(RentalTripTypes::typesFor($flow), array_merge($submitted, $locked)));
                $status = (int) filter_var($input[$flow]['status'] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
            $config->{"rental_{$flow}_driven_status"} = $status;
            $config->{"rental_{$flow}_driven_types"} = json_encode($types);
        }

        $config->save();
        $store->unsetRelation('storeConfig');
    }

    /**
     * The provider's central duration & distance limits, checked by the cart and the booking
     * (RentalTripLimits).
     *
     * @return array{status: int, min_duration: ?float, max_duration: ?float, min_distance: ?float, max_distance: ?float}
     */
    public function tripLimits(Store $store): array
    {
        return $this->tripLimitsFor($store->id);
    }

    /**
     * Read straight from store_configs: carts and bookings load the provider's config with a few
     * columns only, and reading a column that wasn't selected would come back empty.
     */
    public function tripLimitsFor(mixed $storeId): array
    {
        return self::limitsFromConfig(StoreConfig::query()
            ->where('store_id', $storeId)
            ->first(['rental_trip_limits_status', 'rental_min_duration_hours', 'rental_max_duration_hours', 'rental_min_distance', 'rental_max_distance']));
    }

    /**
     * The limits from a store_configs row already in hand (loaded with those columns), so the
     * customer API can show them without another query.
     *
     * @return array{status: int, min_duration: ?float, max_duration: ?float, min_distance: ?float, max_distance: ?float}
     */
    public static function limitsFromConfig(?StoreConfig $config): array
    {
        $number = fn ($value) => $value === null ? null : (float) $value;

        return [
            'status' => (int) ($config?->rental_trip_limits_status ?? 0),
            'min_duration' => $number($config?->rental_min_duration_hours),
            'max_duration' => $number($config?->rental_max_duration_hours),
            'min_distance' => $number($config?->rental_min_distance),
            'max_distance' => $number($config?->rental_max_distance),
        ];
    }

    /** @param array{status: mixed, min_duration?: mixed, max_duration?: mixed, min_distance?: mixed, max_distance?: mixed} $limits */
    public function saveTripLimits(Store $store, array $limits): void
    {
        $config = StoreConfig::firstOrNew(['store_id' => $store->id]);
        $number = fn ($value) => $value === null || $value === '' ? null : (float) $value;

        $config->rental_trip_limits_status = (int) filter_var($limits['status'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $config->rental_min_duration_hours = $number($limits['min_duration'] ?? null);
        $config->rental_max_duration_hours = $number($limits['max_duration'] ?? null);
        $config->rental_min_distance = $number($limits['min_distance'] ?? null);
        $config->rental_max_distance = $number($limits['max_distance'] ?? null);
        $config->save();
        $store->unsetRelation('storeConfig');
    }
}
