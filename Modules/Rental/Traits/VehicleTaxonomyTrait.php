<?php

namespace Modules\Rental\Traits;

use App\CentralLogics\Helpers;
use App\Rules\ImageFile;
use App\Support\Storage\FileStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

trait VehicleTaxonomyTrait
{
    protected const TAXONOMY_COLUMNS = ['id', 'name', 'image', 'status', 'created_at'];

    protected function taxonomyList(Builder $query, array $filters, array $paginate): LengthAwarePaginator
    {
        return $query->withStorage()
            ->when($filters['active'] ?? false, fn ($builder) => $builder->where('status', 1))
            ->when($filters['search'] ?? null, fn ($builder, $search) => $builder->where(
                fn ($group) => $this->matchTaxonomyName($group, $search)
            ))
            ->select(self::TAXONOMY_COLUMNS)
            // Vendor app: how many of this store's vehicles use each one, and optionally only those used.
            ->when($filters['vendor_provider_id'] ?? null, function ($builder, $providerId) use ($filters) {
                $builder->selectSub($this->providerVehiclesQuery($builder, $providerId)->selectRaw('COUNT(*)'), 'vehicle_count')
                    ->when($filters['with_vehicles'] ?? false, fn ($used) => $used->whereExists($this->providerVehiclesQuery($builder, $providerId)));
            })
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** This store's vehicles in the category / brand of the outer row. */
    private function providerVehiclesQuery(Builder $builder, mixed $providerId): \Illuminate\Database\Query\Builder
    {
        $table = $builder->getModel()->getTable();
        $column = $builder->getModel() instanceof \Modules\Rental\Entities\VehicleBrand ? 'brand_id' : 'category_id';

        return DB::table('vehicles')->whereColumn("vehicles.{$column}", "{$table}.id")->where('vehicles.provider_id', $providerId);
    }

    private function matchTaxonomyName(mixed $group, string $search): void
    {
        foreach (array_filter(explode(' ', $search), fn ($token) => $token !== '') as $token) {
            $group->orWhere('name', 'like', "%{$token}%");
        }
    }

    // ================================================================= the admin panel
    //
    // The two admin taxonomy screens, `Web/Admin/CategoryController` and
    // `Web/Admin/BrandController` (doc section 89). They were the same file with `category` and
    // `brand` swapped, so the shared half lives here, in the trait both services already use, and
    // each service supplies only its entity and its image directory. What stays in the controllers
    // is their own view names, export classes and toast wording -- the three places they really do
    // differ.

    /** The entity this service's taxonomy is. */
    abstract protected function taxonomyEntity(): string;

    /** Where its images go. */
    abstract protected function taxonomyImageDir(): string;

    /** Everything the list screen prints. */
    public function adminScreen(Request $request): array
    {
        return [
            'rows' => $this->adminQuery($request)->paginate(config('default_pagination')),
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ];
    }

    /** Everything the edit screen prints: the untranslated row, with one input per locale. */
    public function adminFindForEdit(mixed $id): array
    {
        $entity = $this->taxonomyEntity();

        return [
            'row' => $entity::withoutGlobalScope('translate')->with(['translations', 'storage'])->findOrFail($id),
            'language' => getWebConfig('language') ?? [],
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ];
    }

    public function adminExportRows(Request $request): Collection
    {
        return $this->adminQuery($request)->get();
    }

    /** One row, or null -- the three routes that answer a toast rather than a 404. */
    public function adminFind(mixed $id)
    {
        $entity = $this->taxonomyEntity();

        return $entity::find($id);
    }

    /**
     * The list and the sheet share this query.
     *
     * The search loop is **not** `matchTaxonomyName()` above: that one drops empty tokens, and this
     * one keeps them, so `?search=a  b` (two spaces) yields a `LIKE '%%'` here and matches
     * everything. Same rows for everything the screen sends; preserved as written rather than
     * quietly tightened.
     */
    private function adminQuery(Request $request)
    {
        $entity = $this->taxonomyEntity();

        return $entity::query()
            ->withCount('vehicles')
            ->when($request->has('search'), function ($query) use ($request) {
                foreach (explode(' ', $request['search'] ?? '') as $token) {
                    $query->orWhere('name', 'LIKE', '%'.$token.'%');
                }
            })
            ->latest();
    }

    /**
     * The rules.
     *
     * Three things were wrong with the pair these replace, and all three are fixed here (doc
     * section 89):
     *
     *  - uniqueness was checked against **`categories`**, the core item-category table, so neither
     *    screen enforced its own names and both refused a name that happened to match a core
     *    category (defect D-45). It is now each screen's own table;
     *  - the rule sat on `name`, which the form posts as an **array**, so the comparison never
     *    matched a row at all and duplicates were simply accepted;
     *  - the default name had no length limit while both columns are `varchar(191)` on a
     *    non-strict connection, so a longer name was silently truncated (the D-42 family).
     *
     * @return array{0: array, 1: array}
     */
    public function adminRules(int|string|null $id = null): array
    {
        $table = (new ($this->taxonomyEntity()))->getTable();

        return [[
            'name' => 'required',
            'name.0' => 'required|max:191|unique:'.$table.',name'.($id !== null ? ','.$id : ''),
            'image' => ImageFile::rules('nullable'),
        ], [
            'name.0.required' => translate('Default name is required'),
        ]];
    }

    /**
     * Write the row and its name translations in one transaction. Passing no row creates one.
     *
     * The image is only replaced when one was posted, so saving the name keeps the artwork.
     */
    public function adminSave(Request $request, mixed $row = null)
    {
        return DB::transaction(function () use ($request, $row) {
            $entity = $this->taxonomyEntity();
            $creating = $row === null;
            $row ??= new $entity();

            $row->name = $request->name[$this->adminDefaultIndex($request)];

            if ($creating) {
                $row->image = FileStorage::upload($this->taxonomyImageDir(), $request->file('image'));
            } elseif ($request->hasFile('image')) {
                $row->image = FileStorage::update($this->taxonomyImageDir(), $row->image, $request->file('image'));
            }

            $row->save();

            Helpers::add_or_update_translations(
                request: $request,
                key_data: 'name',
                name_field: 'name',
                model_name: $entity,
                data_id: $row->id,
                data_value: $row->name,
                model_class: true
            );

            return $row;
        });
    }

    /**
     * Where `default` sits in the posted `lang[]`.
     *
     * A post with no `lang[]` reached `array_search('default', null)` and was a 500 on all four
     * write routes (the D-38 family); it now reads the first name, which is what a `lang[]`
     * carrying no `default` already did.
     */
    private function adminDefaultIndex(Request $request): int
    {
        $index = array_search('default', is_array($request->lang) ? $request->lang : ['default']);

        return $index === false ? 0 : (int) $index;
    }

    public function adminToggleStatus(mixed $row): void
    {
        $row->update(['status' => ! $row->status]);
    }

    /**
     * Delete a row, its translations and its image.
     *
     * The image went through `FileStorage::upload()` here, which means `delete()` -- with a stored
     * filename where it wanted an uploaded file. It threw "Invalid file upload." before reaching
     * the delete, so **nothing was ever deleted** on either screen for a row that had an image,
     * which is every row in this database (defect D-46).
     */
    public function adminDelete(mixed $row): void
    {
        if ($row->image) {
            FileStorage::delete($this->taxonomyImageDir(), $row->image);
        }

        $row->translations()->delete();
        $row->delete();
    }
}
