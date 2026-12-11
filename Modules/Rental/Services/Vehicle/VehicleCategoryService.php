<?php

namespace Modules\Rental\Services\Vehicle;

use App\Services\BaseService;
use App\Traits\Customer\PersonalizationTrait;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Rental\Entities\VehicleCategory;
use Modules\Rental\Traits\VehicleTaxonomyTrait;

class VehicleCategoryService extends BaseService
{
    use VehicleTaxonomyTrait, PersonalizationTrait;

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $query = VehicleCategory::query();

        if ($filters['user_id'] ?? null) {
            $query = $this->applyCategoryPersonalization($query, $filters['user_id']);
        }

        return $this->taxonomyList($query, $filters, $paginate);
    }

    /**
     * The select2 picker on the vehicle forms: `{id, text}` per match, translated names, no
     * pagination and no status filter -- inactive categories are offered, as they were.
     *
     * The words are **AND**-ed (every word must appear), unlike the list screen above, which ORs
     * them. Kept as written.
     *
     * The original also carried `->when(isset($request->module_id), fn => where('module_id', …))`,
     * and `vehicle_categories` **has no `module_id` column**, so any request with that parameter
     * was a 500 -- the filter could never have worked (defect D-47, fixed by dropping it; the table
     * is rental-only, so there is nothing to scope).
     */
    public function adminPickerOptions(mixed $search): mixed
    {
        $words = explode(' ', (string) $search);

        return VehicleCategory::translateOnly('name')
            ->select('id', 'name')
            ->when($search, function ($query) use ($words) {
                foreach ($words as $word) {
                    $query->where('name', 'like', "%{$word}%");
                }
            })
            ->get()
            ->map(fn ($category) => ['id' => $category->id, 'text' => $category->name]);
    }

    protected function taxonomyEntity(): string
    {
        return VehicleCategory::class;
    }

    protected function taxonomyImageDir(): string
    {
        return 'category/';
    }

    public function getActiveNames(): mixed
    {
        return VehicleCategory::ofStatus(1)->pluck('name', 'id');
    }

}
