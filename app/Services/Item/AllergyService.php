<?php

namespace App\Services\Item;

use App\Models\Allergy;
use App\Services\BaseService;
use App\Traits\Item\ResolvesNamedIdsTrait;
use Illuminate\Pagination\LengthAwarePaginator;

class AllergyService extends BaseService
{
    use ResolvesNamedIdsTrait;

    protected function namedIdModel(): string
    {
        return Allergy::class;
    }

    protected function namedIdColumn(): string
    {
        return 'allergy';
    }

    public function getByIds(array $ids, array $columns = ['*']): mixed
    {
        return Allergy::whereIn('id', $ids)->get($columns);
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return Allergy::when($filters['search'] ?? null, fn ($query, $search) => $query->where('allergy', 'like', "%{$search}%"))
            ->select(['id', 'allergy'])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The ids for these allergys, creating any that do not exist yet.
     *
     * The item create and update screens both did this inline, identically: `firstOrNew` on the
     * allergy text, save, collect the id (doc section 111). A single value is accepted as well as
     * a list, because the allergy field is a one-off on some forms.
     *
     * @return list<int>
     */
    public function idsForValues(mixed $values): array
    {
        $ids = [];

        foreach ((array) $values as $value) {
            $row = Allergy::firstOrNew(['allergy' => $value]);
            $row->save();
            $ids[] = $row->id;
        }

        return $ids;
    }
}
