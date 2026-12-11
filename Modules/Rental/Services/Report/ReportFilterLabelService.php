<?php

namespace Modules\Rental\Services\Report;

use App\CentralLogics\Helpers;
use App\Services\BaseService;

/**
 * The names a report prints for the ids it was filtered by.
 *
 * Every rental report screen and its export built the same `is_numeric($id) ? name($id) : null`
 * pairs by hand -- thirteen copies across six report/export pairs (doc section 84). A filter left
 * on "all" is not numeric, which is what the guard is for.
 */
class ReportFilterLabelService extends BaseService
{
    public function zone(mixed $zoneId): ?string
    {
        return is_numeric($zoneId) ? Helpers::get_zones_name($zoneId) : null;
    }

    public function provider(mixed $providerId): ?string
    {
        return is_numeric($providerId) ? Helpers::get_stores_name($providerId) : null;
    }

    public function customer(mixed $customerId): ?string
    {
        return is_numeric($customerId) ? Helpers::get_customer_name($customerId) : null;
    }

    public function category(mixed $categoryId): ?string
    {
        return is_numeric($categoryId) ? Helpers::get_category_name($categoryId) : null;
    }

    /** The module filter is the only one tested for truthiness rather than being numeric. */
    public function module(mixed $moduleId): ?string
    {
        return $moduleId ? Helpers::get_module_name($moduleId) : null;
    }
}
