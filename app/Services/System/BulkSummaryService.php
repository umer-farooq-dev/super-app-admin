<?php

namespace App\Services\System;

use App\Services\BaseService;

/**
 * One aggregate row describing a query, for the bulk-import and bulk-export screens.
 *
 * The body is `Helpers::bulkDataSummary()` moved here verbatim (doc section 118), which now
 * delegates to it. Six of its twelve remaining callers are themselves services --
 * `ItemBulkService`, `PharmacyItemService`, `PharmacyStoreItemService`, `StoreBulkImportService`,
 * Rental's `VehicleService` and `ProviderBulkService` -- so a service was reaching into
 * `CentralLogics` for this. Moving the body turns that around for all of them at once.
 *
 * It takes a query rather than rows on purpose: the screens that show it are counting tables with
 * hundreds of thousands of rows, and the four aggregates come back in one round trip.
 */
class BulkSummaryService extends BaseService
{
    /**
     * `$query` is untyped, as the helper's parameter was: callers pass an Eloquent builder, a query
     * builder and a relation, and narrowing it would turn one of those into a TypeError.
     *
     * @return array{total: int, min_id: mixed, max_id: mixed, first_created_at: mixed, last_created_at: mixed}
     */
    public function forQuery($query): array
    {
        $summary = $query
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('MIN(id) as min_id, MAX(id) as max_id')
            ->selectRaw('MIN(created_at) as first_created_at, MAX(created_at) as last_created_at')
            ->first();

        return [
            'total' => (int) ($summary?->total ?? 0),
            'min_id' => $summary?->min_id,
            'max_id' => $summary?->max_id,
            'first_created_at' => $summary?->first_created_at,
            'last_created_at' => $summary?->last_created_at,
        ];
    }
}
