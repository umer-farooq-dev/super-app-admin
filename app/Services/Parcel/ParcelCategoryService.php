<?php

namespace App\Services\Parcel;

use App\Models\ParcelCategory;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\Translation;

class ParcelCategoryService extends BaseService
{
    public function getList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return ParcelCategory::translateOnly(['name', 'description'])
            ->with(['storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS)])
            ->when($filters['module_id'] ?? null, fn ($query, $moduleId) => $query->module($moduleId))
            ->active()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * Which locales each category actually has a translated name in, keyed by category id.
     *
     * Mirrors `StoreCategoryService::getTranslatedLocales()`. Kept as a query-builder call on
     * `translations` rather than an Eloquent one because only the locale column is wanted and the
     * `Translation` model's own scopes are irrelevant here.
     *
     * @param  int[]  $categoryIds
     * @return array<int,string[]>
     */
    public function getTranslatedLocales(array $categoryIds): array
    {
        if (empty($categoryIds)) {
            return [];
        }

        return DB::table('translations')
            ->where('translationable_type', ParcelCategory::class)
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

    public function find(mixed $id): mixed
    {
        return ParcelCategory::find($id);
    }

    /** Parcel categories filtered by module, status and search, with order counts, paginated. */
    public function listForPage($module_id, $status, $search, $request, $categoryWiseTax)
    {
        return ParcelCategory::withCount('orders')
        ->when($module_id, function($query)use($module_id){
            $query->Module($module_id);
        })
        ->when($status != 'all', function($query)use($status){
            $query->where('status', $status == 'active' ? 1 : 0);
        })
        ->when($search, function($query)use($search){
            $query->where(function($query)use($search){
                foreach(explode(' ', $search) as $key){
                    $query->orWhere('name', 'like', '%'.$key.'%');
                }
            });
        })
        ->withStorage()
        ->with($categoryWiseTax ? ['module', 'taxVats.tax'] : ['module'])
        ->orderBy('name')->paginate(config('default_pagination'))->withQueryString();
    }

    /** Writes the prepared translation rows. */
    public function insertTranslations($data)
    {
        return Translation::insert($data);
    }

    /** One category with storage and translations, or a 404. */
    public function findWithTranslationsOrFail($id)
    {
        return ParcelCategory::withoutGlobalScope('translate')->withStorage()->with('translations')->findOrFail($id);
    }

    /** One category, or a 404. */
    public function findOrFailById($id)
    {
        return ParcelCategory::findOrFail($id);
    }

    /** Saves one translated field of a category. */
    public function saveTranslation($categoryId, $locale, $field, $value)
    {
        return Translation::updateOrInsert(
                        [
                            'translationable_type' => 'App\Models\ParcelCategory',
                            'translationable_id' => $categoryId,
                            'locale' => $locale,
                            'key' => $field
                        ],
                        ['value' => $value]
                    );
    }
}
