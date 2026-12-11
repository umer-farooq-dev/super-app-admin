<?php

namespace Modules\Rental\Services\Provider;

use App\CentralLogics\Helpers;
use App\Models\AccountTransaction;
use App\Models\Store;
use App\Models\Zone;
use App\Services\BaseService;
use Illuminate\Http\Request;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\Vehicle;

/**
 * Queries and writes behind the admin provider screens, lifted out of
 * `Web/Admin/ProviderController` unchanged (doc section 83).
 */
class ProviderPanelService extends BaseService
{
    /** The trip counts per status for one provider's details tab. */
    public function tripStatusCounts(mixed $storeId): mixed
    {
        return Trips::statusCounts(Trips::where('provider_id', $storeId));
    }

    /** Cash the provider's owner has collected, for the transactions tab. */
    public function cashCollectedQuery(mixed $vendorId): mixed
    {
        return AccountTransaction::where('from_type', 'store')
            ->where('type', 'collected')
            ->where('from_id', $vendorId);
    }

    /** The zone named in a filter, or null when the filter is 'all'. */
    public function zoneFromFilter(mixed $zoneId): ?Zone
    {
        return is_numeric($zoneId) ? Zone::findOrFail($zoneId) : null;
    }

    /** The provider's pickup zones, as id => name for printing. */
    public function pickupZoneNames(Store $store): mixed
    {
        return Zone::whereIn('id', Helpers::decodeJsonToArray($store->pickup_zone_id))->pluck('name', 'id');
    }

    /** A provider with a trip still running cannot be removed. */
    public function hasLiveTrips(mixed $storeId): bool
    {
        return Trips::where('provider_id', $storeId)
            ->whereIn('trip_status', ['pending', 'confirmed', 'ongoing'])
            ->exists();
    }

    /** The provider's vehicles go with it; its trips and money do not. */
    public function deleteVehicles(mixed $storeId): void
    {
        Vehicle::where('provider_id', $storeId)->delete();
    }

    /** The provider's name and address in every locale the form posted. */
    public function syncPanelTranslations(Request $request, Store $store): void
    {
        foreach (['name' => 'name', 'address' => 'address'] as $key => $field) {
            Helpers::add_or_update_translations(
                request: $request,
                key_data: $key,
                name_field: $field,
                model_name: 'Store',
                data_id: $store->id,
                data_value: $store->{$field}
            );
        }
    }
}
