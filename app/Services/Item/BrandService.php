<?php

namespace App\Services\Item;

use App\Models\Brand;
use App\Services\BaseService;
use App\Traits\Item\ItemRelationsTrait;
use App\Traits\System\DropdownDataTrait;
use App\Traits\System\PrioritySettingsTrait;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\System\BusinessSettingService;
use App\Support\Storage\FileStorage;
use App\Models\EcommerceItemDetails;
use App\Models\Item;
use App\Models\TempProduct;
use Illuminate\Support\Facades\Config;

class BrandService extends BaseService
{
    use DropdownDataTrait;
    use PrioritySettingsTrait;
    use ItemRelationsTrait;

    private const DEFAULT_STATUS = 1;

    /** Active brands for this module, plus the module-agnostic ones — the form's picker. */
    public function getForItemForm(mixed $moduleId): mixed
    {
        return Brand::active()
            ->where(fn ($query) => $query->where('module_id', $moduleId)->orWhere('module_id', null))
            ->get();
    }

    /**
     * The select2 search behind the brand box: ten matches at most.
     *
     * The null/module clause is spelled the other way round from `getForItemForm()` above
     * (`whereNull` first) because that is how each screen wrote it; the two are equivalent and both
     * are kept rather than merged, so neither screen's SQL changes.
     */
    public function searchForItemForm(mixed $moduleId, ?string $term): mixed
    {
        return Brand::active()
            ->where(fn ($query) => $query->whereNull('module_id')->orWhere('module_id', $moduleId))
            ->where('name', 'like', '%'.$term.'%')
            ->limit(10)
            ->get();
    }

    public function getAddData(array $input): array
    {
        return [
            'status' => ($input['brand_status'] ?? null) ? 1 : 0,
            'name' => ($input['name'] ?? null)[array_search('default', ($input['lang'] ?? null))],
            'image' => FileStorage::upload('brand/', ($input['image'] ?? null)),
        ];
    }

    public function getUpdateData(array $input, object $brand): array
    {
        $slug = Str::slug(($input['name'] ?? null)[array_search('default', ($input['lang'] ?? null))]);

        return [
            'status' => ($input['brand_status'] ?? null) ? 1 : 0,
            'slug' => $brand->slug ? $brand->slug : "{$slug}{$brand->id}",
            'name' => ($input['name'] ?? null)[array_search('default', ($input['lang'] ?? null))],
            'image' => array_key_exists('image', $input) ? FileStorage::update('brand/', $brand->image, ($input['image'] ?? null)) : $brand->image,
        ];
    }

    public function getTranslatedLocales(array $brandIds): array
    {
        if (empty($brandIds)) {
            return [];
        }

        return DB::table('translations')
            ->where('translationable_type', Brand::class)
            ->whereIn('translationable_id', $brandIds)
            ->where('key', 'name')
            ->whereNotNull('value')
            ->where('value', '<>', '')
            ->orderBy('locale')
            ->get(['translationable_id', 'locale'])
            ->groupBy('translationable_id')
            ->map(fn ($rows) => $rows->pluck('locale')->unique()->values()->all())
            ->all();
    }

    public function getList(
        array $filters = [],
        array $with = [],
        array $withCount = [],
        bool $withTrashed = false,
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->buildBrandQuery($filters)
            ->with($with)
            ->withCount($withCount)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getBrandItems(
        array $filters = [],
        array $with = [],
        array $withCount = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return app(ItemService::class)->getBrandItemQuery($filters, $this->itemSortSpec())
            ->with($this->itemRelationSet() + $with)
            ->withCount($withCount)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    private function buildBrandQuery(array $filters): Builder
    {
        $sortBy = $this->findPrioritySetting(name: 'brand_sort_by_general', type: 'general');
        $customSort = (app(BusinessSettingService::class)->value('brand_default_status') ?? self::DEFAULT_STATUS) != self::DEFAULT_STATUS;

        $query = Brand::translateOnly(['name'])
            ->withStorage()
            ->active()
            ->where(function ($query) use ($filters) {
                $query->whereNull('module_id')->orWhere('module_id', $filters['module_id'] ?? null);
            })
            ->withCount(['items as items_count' => function ($query) use ($filters) {
                $query->select(DB::raw('count(distinct ecommerce_item_details.item_id)'))
                    ->whereHas('item', fn ($q) => $this->constrainCountedItems($q, $filters));
            }]);

        if (($customSort && $sortBy === 'order_count') || ($filters['top'] ?? null) == 1) {
            return $this->orderByItemOrderCount($query, $filters);
        }

        return match ($customSort ? $sortBy : null) {
            'latest' => $query->latest(),
            'oldest' => $query->oldest(),
            'a_to_z' => $query->orderBy('name'),
            'z_to_a' => $query->orderBy('name', 'desc'),
            default => $query,
        };
    }

    private function orderByItemOrderCount(Builder $query, array $filters): Builder
    {
        $orderCounts = app(ItemService::class)->getBrandOrderCountQuery($filters);

        return $query
            ->leftJoinSub($orderCounts, 'brand_order_counts', 'brand_order_counts.brand_id', '=', 'brands.id')
            ->orderByDesc(DB::raw('COALESCE(brand_order_counts.order_count, 0)'));
    }

    private function constrainCountedItems($query, array $filters): void
    {
        $moduleId = $filters['module_id'] ?? null;
        $itemSort = $this->itemSortSettings();

        $query->active(zone_ids: $filters['zone_ids'] ?? null, module_id: $moduleId)
            ->where('module_id', $moduleId)
            ->when($itemSort['remove_out_of_stock'], fn ($q) => $q->where('stock', '>', 0))
            ->when($itemSort['remove_temp_closed'], fn ($q) => $q->whereHas('store', fn ($q) => $q->where('active', 1)));
    }

    private function itemSortSpec(): array
    {
        $settings = $this->itemSortSettings();

        return [
            'is_default' => ! $settings['is_custom'],
            'sort_by' => $this->findPrioritySetting(name: 'brand_item_sort_by_general', type: 'general'),
            'unavailable' => $settings['unavailable'],
            'temp_closed' => $settings['temp_closed'],
        ];
    }

    private function itemSortSettings(): array
    {
        $defaultStatus = app(BusinessSettingService::class)->value('brand_item_default_status') ?? self::DEFAULT_STATUS;
        $unavailable = $this->findPrioritySetting(name: 'brand_item_sort_by_unavailable', type: 'unavailable');
        $tempClosed = $this->findPrioritySetting(name: 'brand_item_sort_by_temp_closed', type: 'temp_closed');

        return [
            'is_custom' => $defaultStatus != self::DEFAULT_STATUS,
            'unavailable' => $unavailable,
            'temp_closed' => $tempClosed,
            'remove_out_of_stock' => $defaultStatus != self::DEFAULT_STATUS
                && data_get(config('module.current_module_data'), 'module_type') !== 'food'
                && $unavailable === 'remove',
            'remove_temp_closed' => $defaultStatus != self::DEFAULT_STATUS && $tempClosed === 'remove',
        ];
    }

    /** Points one item (or its pending copy) at another brand. */
    public function reassignBrandOfItem($item, $brandId)
    {
        return EcommerceItemDetails::where(function($query) use($item){
                                $query->where('item_id',$item['id'])->orWhere('temp_product_id',$item['id']);
                            })->update(['brand_id'=> $brandId]);
    }

    /** Deletes the brand rows of the given item ids and their pending copies. */
    public function removeBrandFromItems($items)
    {
        return EcommerceItemDetails::where(function($query) use($items){
                $query->whereIn('item_id', $items)->orWhereIn('temp_product_id', $items);
            })->delete();
    }

    /** Items and pending items of the brand that belong to other modules, as id and module. */
    public function mergedItemsOfOtherModules($brandId)
    {
        return Item::whereHas('ecommerce_item_details', fn($q) => $q->where('brand_id', $brandId))
            ->where('module_id', '!=', Config::get('module.current_module_id'))
            ->get(['id', 'module_id'])
            ->merge(
                TempProduct::whereHas('ecommerce_item_details', fn($q) => $q->where('brand_id', $brandId))
                    ->where('module_id', '!=', Config::get('module.current_module_id'))
                    ->get(['id', 'module_id'])
            )->toArray();
    }

    /** Ids of the items and pending items of the brand that belong to other modules. */
    public function itemIdsOfOtherModules($brandId)
    {
        return Item::whereHas('ecommerce_item_details', fn($q) => $q->where('brand_id', $brandId))
            ->where('module_id', '!=', Config::get('module.current_module_id'))
            ->pluck('id')
            ->merge(
                TempProduct::whereHas('ecommerce_item_details', fn($q) => $q->where('brand_id', $brandId))
                    ->where('module_id', '!=', Config::get('module.current_module_id'))
                    ->pluck('id')
            );
    }

    /** One brand, or a 404. */
    public function findOrFailById($id)
    {
        return Brand::findOrFail($id);
    }
}
