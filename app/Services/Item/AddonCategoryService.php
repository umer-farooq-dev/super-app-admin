<?php

namespace App\Services\Item;

use App\Models\AddonCategory;
use App\Services\BaseService;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;

class AddonCategoryService extends BaseService
{
    private const STATUS_ACTIVE = 1;

    public function find(mixed $id, array $with = []): ?AddonCategory
    {
        return AddonCategory::with($with)->find($id);
    }

    public function getList(
        array $filters = [],
        array $with = [],
        array $withCount = [],
        bool $withTrashed = false,
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->buildQuery($filters, $with, $withCount)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * Active categories for one module's add-on picker — the whole set, unpaginated.
     *
     * Deliberately not getList(): that one paginates (which would truncate a `<select>`), orders
     * by `latest()` and applies `translateOnly`. This screen's picker has always rendered every
     * row in natural key order with the untranslated name, so a faithful port keeps that.
     */
    public function getActiveForModule(mixed $moduleId): Collection
    {
        return AddonCategory::where(function ($query) use ($moduleId) {
            $query->where('module_id', $moduleId)->orWhereNull('module_id');
        })
            ->where('status', self::STATUS_ACTIVE)
            ->get(['id', 'name']);
    }

    public function getTranslatedLocales(array $categoryIds): array
    {
        if (empty($categoryIds)) {
            return [];
        }

        return DB::table('translations')
            ->where('translationable_type', AddonCategory::class)
            ->whereIn('translationable_id', $categoryIds)
            ->where('key', 'name')
            ->whereNotNull('value')
            ->where('value', '<>', '')
            ->orderBy('locale')
            ->get(['translationable_id', 'locale'])
            ->groupBy('translationable_id')
            ->map(fn ($rows) => $rows->pluck('locale')->unique()->values()->all())
            ->all();
    }

    private function buildQuery(array $filters = [], array $with = [], array $withCount = []): Builder
    {
        return AddonCategory::translateOnly(['name'])
            ->with($with)
            ->withCount($withCount)
            ->select('id', 'name')
            ->where(function ($query) use ($filters) {
                $query->where('module_id', $filters['module_id'] ?? null)->orWhereNull('module_id');
            })
            ->where('status', self::STATUS_ACTIVE)
            ->latest();
    }

    /** Active add-on categories of the module being worked in, or shared, as id/name. */
    public function activeForCurrentModule()
    {
        return AddonCategory::where(function ($query) {
            $query->where('module_id', Config::get('module.current_module_id'))->orWhereNull('module_id');
        })->where('status', 1)->select('id', 'name')->get();
    }

    /** Add-on categories of the module being worked in, searched, paginated, with their add-on counts. */
    public function listForPage($request, $key, $categoryWiseTax)
    {
        return AddonCategory::where('module_id', Config::get('module.current_module_id'))
            ->when($request['search'], function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            })
            ->when($categoryWiseTax, fn ($query) => $query->with('taxVats.tax'))
            ->withCount('Addons')
            ->latest('id')
            ->paginate(config('default_pagination'))
            ->withQueryString();
    }

    /** The same categories for the export: not paginated, no counts. */
    public function listForExport($request, $key, $categoryWiseTax)
    {
        return AddonCategory::where('module_id', Config::get('module.current_module_id'))
                ->when($request['search'], function ($q) use ($key) {
                    $q->where(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('name', 'like', "%{$value}%");
                        }
                    });
                })
                ->when($categoryWiseTax, fn ($query) => $query->with('taxVats.tax'))
                ->latest('id')
                ->get();
    }

    /** One category with its translations, or a 404. */
    public function findWithTranslationsOrFail($id)
    {
        return AddonCategory::withoutGlobalScope('translate')->with('translations')->findOrfail($id);
    }

    /** One category, or a 404. */
    public function findOrFailById($id)
    {
        return AddonCategory::findOrfail($id);
    }
}
