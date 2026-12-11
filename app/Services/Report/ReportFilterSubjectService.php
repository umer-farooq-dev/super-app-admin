<?php

namespace App\Services\Report;

use App\Models\Category;
use App\Models\DeliveryMan;
use App\Models\Module;
use App\Models\Store;
use App\Models\User;
use App\Models\Zone;
use App\Services\BaseService;

/**
 * The rows an admin report screen loads for the ids it was filtered by.
 *
 * Every report and its export resolved these by hand -- `is_numeric($id) ? X::findOrFail($id) :
 * null` -- **78 times** across this one controller. A filter left on "all" is not numeric, which
 * is what the guard is for; a numeric id that does not exist is still a 404, as it was.
 *
 * The rental module has its own copy of this (`Modules\Rental\Services\Report`) because its
 * subjects differ: a rental "provider" is a Store but its category is a VehicleCategory, and it
 * resolves a module id the core reports never need. The two are deliberately not merged -- a
 * shared one would take the union of both modules' subjects and give each screen methods that
 * mean nothing to it.
 */
class ReportFilterSubjectService extends BaseService
{
    public function zone(mixed $zoneId): ?Zone
    {
        return is_numeric($zoneId) ? Zone::findOrFail($zoneId) : null;
    }

    public function store(mixed $storeId): ?Store
    {
        return is_numeric($storeId) ? Store::findOrFail($storeId) : null;
    }

    public function customer(mixed $customerId): ?User
    {
        return is_numeric($customerId) ? User::findOrFail($customerId) : null;
    }

    public function category(mixed $categoryId): ?Category
    {
        return is_numeric($categoryId) ? Category::findOrFail($categoryId) : null;
    }

    public function deliveryMan(mixed $deliveryManId): ?DeliveryMan
    {
        return is_numeric($deliveryManId) ? DeliveryMan::findOrFail($deliveryManId) : null;
    }

    /**
     * The ids of every parcel module. All three parcel reports and their exports pin their rows to
     * this list, so a parcel screen never counts an order from a food or grocery module.
     */
    public function parcelModuleIds(): array
    {
        return Module::where('module_type', 'parcel')->pluck('id')->all();
    }

    /** A module_id filter naming something other than a parcel module is dropped, not applied. */
    public function parcelModuleId(array $parcelModuleIds, mixed $moduleId): mixed
    {
        return ($moduleId && ! in_array((int) $moduleId, $parcelModuleIds, true)) ? null : $moduleId;
    }
}
