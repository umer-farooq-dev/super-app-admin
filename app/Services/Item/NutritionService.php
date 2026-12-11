<?php

namespace App\Services\Item;

use App\Models\Nutrition;
use App\Services\BaseService;
use App\Traits\Item\ResolvesNamedIdsTrait;
use Illuminate\Pagination\LengthAwarePaginator;

class NutritionService extends BaseService
{
    use ResolvesNamedIdsTrait;

    protected function namedIdModel(): string
    {
        return Nutrition::class;
    }

    protected function namedIdColumn(): string
    {
        return 'nutrition';
    }

    public function getByIds(array $ids, array $columns = ['*']): mixed
    {
        return Nutrition::whereIn('id', $ids)->get($columns);
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return Nutrition::when($filters['search'] ?? null, fn ($query, $search) => $query->where('nutrition', 'like', "%{$search}%"))
            ->select(['id', 'nutrition'])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The ids for these nutritions, creating any that do not exist yet.
     *
     * The item create and update screens both did this inline, identically: `firstOrNew` on the
     * nutrition text, save, collect the id (doc section 111). A single value is accepted as well as
     * a list, because the nutrition field is a one-off on some forms.
     *
     * @return list<int>
     */
    public function idsForValues(mixed $values): array
    {
        $ids = [];

        foreach ((array) $values as $value) {
            $row = Nutrition::firstOrNew(['nutrition' => $value]);
            $row->save();
            $ids[] = $row->id;
        }

        return $ids;
    }
}
