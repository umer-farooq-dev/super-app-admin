<?php

namespace App\Services\Item;

use App\Models\CommonCondition;
use App\Models\Item;
use App\Services\BaseService;
use App\Traits\System\DropdownDataTrait;
use App\Traits\System\PrioritySettingsTrait;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\System\BusinessSettingService;

class CommonConditionService extends BaseService
{
    use DropdownDataTrait;
    use PrioritySettingsTrait;

    public function findById(mixed $id)
    {
        return CommonCondition::where('id', $id)->first();
    }

    /** Items of a condition, as id/name/price/image for its details drawer. */
    public function itemsOf($condition)
    {
        return Item::withStorage()->wherehas('pharmacy_item_details', function ($query) use ($condition) {
            $query->where('common_condition_id', $condition->id);
        })->select(['id','name','price','image'])
        ->get();
    }

    /** Every condition as id + name — the pharmacy picker on the item forms. */
    public function getIdNameList(): mixed
    {
        return CommonCondition::get(['id', 'name']);
    }

    public function getAddData(array $input): array
    {
        return [
            'name' => ($input['name'] ?? null)[array_search('default', ($input['lang'] ?? null))],
        ];
    }

    public function getUpdateData(array $input, object $condition): array
    {
        $slug = Str::slug(($input['name'] ?? null)[array_search('default', ($input['lang'] ?? null))]);

        return [
            'slug' => $condition->slug ? $condition->slug : "{$slug}{$condition->id}",
            'name' => ($input['name'] ?? null)[array_search('default', ($input['lang'] ?? null))],
        ];
    }

    public function getList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->buildConditionQuery($filters)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getActiveList(
        array $paginate = []
    ): LengthAwarePaginator {
        return CommonCondition::translateOnly(['name'])
            ->active()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    private function buildConditionQuery(array $filters): Builder
    {
        $sortBy = $this->findPrioritySetting(name: 'common_condition_sort_by_general', type: 'general');
        $customSort = (app(BusinessSettingService::class)->value('common_condition_default_status') ?? 1) != 1;

        $query = CommonCondition::translateOnly(['name'])
            ->active()
            ->whereHas('items', fn ($q) => $q->whereHas('item', fn ($item) => config('module.current_module_data.module_type') === 'pharmacy' && ($filters['module_id'] ?? null)
                ? $item->sellableMedicine($filters['zone_ids'] ?? [], (int) $filters['module_id'])
                : $item->servableIn($filters['zone_ids'] ?? [], $filters['module_id'] ?? null)
                    ->active()
                    ->type($filters['type'] ?? 'all')));

        if ($customSort && $sortBy === 'order_count') {
            $query = $this->orderByItemOrderCount($query, $filters);
        } else {
            $query = match ($customSort ? $sortBy : null) {
                'latest' => $query->latest(),
                'oldest' => $query->oldest(),
                'a_to_z' => $query->orderBy('name'),
                'z_to_a' => $query->orderBy('name', 'desc'),
                default => $query,
            };
        }

        return $query->orderBy('common_conditions.id');
    }

    private function orderByItemOrderCount(Builder $query, array $filters): Builder
    {
        $orderCounts = app(ItemService::class)->getCommonConditionOrderCountQuery($filters);

        return $query
            ->leftJoinSub($orderCounts, 'condition_order_counts', 'condition_order_counts.common_condition_id', '=', 'common_conditions.id')
            ->orderByDesc(DB::raw('COALESCE(condition_order_counts.order_count, 0)'));
    }

    /** One condition, or a 404. */
    public function findOrFailById($id)
    {
        return CommonCondition::findOrFail($id);
    }
}
