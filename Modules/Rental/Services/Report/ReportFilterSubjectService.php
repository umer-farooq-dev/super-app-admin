<?php

namespace Modules\Rental\Services\Report;

use App\Models\Module;
use App\Models\Store;
use App\Models\User;
use App\Models\Zone;
use App\Services\BaseService;
use Modules\Rental\Entities\VehicleCategory;

/**
 * The rows a rental report screen loads for the ids it was filtered by.
 *
 * Every report and its export resolved these by hand — `is_numeric($id) ? X::findOrFail($id) :
 * null`, twenty-four times across thirteen methods (doc section 90). A filter left on "all" is not
 * numeric, which is what the guard is for; a numeric id that does not exist is still a 404, as it
 * was.
 *
 * Distinct from `ReportFilterLabelService`, which answers with the *name* for an export's header
 * line and never loads the row.
 */
class ReportFilterSubjectService extends BaseService
{
    public function zone(mixed $zoneId): ?Zone
    {
        return is_numeric($zoneId) ? Zone::findOrFail($zoneId) : null;
    }

    public function provider(mixed $providerId): ?Store
    {
        return is_numeric($providerId) ? Store::findOrFail($providerId) : null;
    }

    public function customer(mixed $customerId): ?User
    {
        return is_numeric($customerId) ? User::findOrFail($customerId) : null;
    }

    public function vehicleCategory(mixed $categoryId): ?VehicleCategory
    {
        return is_numeric($categoryId) ? VehicleCategory::findOrFail($categoryId) : null;
    }

    /** The rental module's own id, which the provider trip report pins its figures to. */
    public function rentalModuleId(): mixed
    {
        return Module::where('module_type', 'rental')->first()->id;
    }

    /** The ids of every provider in a zone, as a subquery for `whereIn`. */
    public function providerIdsInZone(mixed $zoneId): mixed
    {
        return Store::withoutGlobalScopes()->where('zone_id', $zoneId)->select('id');
    }
}
