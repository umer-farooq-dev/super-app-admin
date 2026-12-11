<?php

namespace Modules\Rental\Services\Promotion;

use App\CentralLogics\Helpers;
use App\Models\Banner;
use App\Models\Store;
use App\Rules\ImageFile;
use App\Support\Storage\FileStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * The rental banner screens, admin and provider (doc section 86).
 *
 * Another pair sharing eight method names and little else, like the coupon pair in §84:
 *
 *  - an admin banner belongs to the module and carries a **type** the form picks (`default`,
 *    `store_wise`, `item_wise`), which decides what goes in `data`; a provider banner is always
 *    `store_wise` on its own store, and the provider form has no type at all;
 *  - the admin screen's search is an **OR** over the words, the provider's an **AND** -- the
 *    provider must match every word typed, the admin any one of them;
 *  - the admin list eager-loads the banner's image and its store's, the provider list neither;
 *  - deleting an admin banner goes through `Helpers::check_and_delete()`, a provider's through
 *    `FileStorage::delete()`;
 *  - the admin create and update each run in a transaction, the provider create does and its
 *    update does not;
 *  - every provider path is store-scoped through `providerAuthorize()`; the admin paths are not
 *    scoped at all, so an admin may open a provider's banner.
 *
 * `App\Services\Marketing\BannerService` was weighed for the provider half and **not** used: its
 * `create()`/`update()` are almost exactly these, but they write translations through
 * `syncTranslations()` while these screens use `Helpers::add_or_update_translations()`, and they
 * re-read the row through a fixed column list. Converging the two is a behaviour decision, not a
 * refactor -- recorded in §14 as a candidate.
 */
class BannerService
{
    private const IMAGE_DIR = 'banner/';

    // ================================================================= the admin panel

    /** Everything `rental::admin.banner.list` prints. */
    public function adminScreen(Request $request): array
    {
        return [
            'banners' => $this->adminQuery($request)->paginate(config('default_pagination')),
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ];
    }

    /** Everything `rental::admin.banner.edit` prints. The banner is **not** scoped. */
    public function adminEditScreen(Banner $banner): array
    {
        $banner->load(['translations', 'storage']);

        return [
            'banner' => $banner,
            'language' => getWebConfig('language') ?? [],
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ];
    }

    public function adminExportRows(Request $request): Collection
    {
        return $this->adminQuery($request)->get();
    }

    /**
     * The admin list query.
     *
     * The search clause is **grouped**, which it was not: the loop called `orWhere` straight on
     * the outer query, so with more than one word the SQL read
     * `title LIKE a OR (title LIKE b AND module_id = … AND created_by = 'admin')` -- AND binds
     * tighter -- and the module and creator scopes stopped applying to the first word, putting
     * other modules' banners on the rental screen (defect D-40, fixed). One word was already
     * safe, because the first condition is rendered without its `or`.
     *
     * The guard stays `has('search')`, so `?search=` with nothing in it still enters the clause
     * and becomes `LIKE '%%'` -- harmless now that it is scoped, and the same rows as before.
     */
    private function adminQuery(Request $request)
    {
        return Banner::withStorage()
            ->with(['store.storage'])
            ->when($request->has('search'), function ($query) use ($request) {
                $keys = explode(' ', $request['search'] ?? '');
                $query->where(function ($group) use ($keys) {
                    foreach ($keys as $key) {
                        $group->orWhere('title', 'LIKE', '%'.$key.'%');
                    }
                });
            })
            ->where('module_id', Config::get('module.current_module_id'))
            ->where('created_by', 'admin')
            ->latest();
    }

    /**
     * The rules.
     *
     * `max:191` sits on `title`, which the form posts as an **array**, so that rule limits the
     * number of locales rather than any title's length -- the same oddity as the coupon screens.
     * It stays, and the length limit the screen meant to declare is now on `title.0`: without it
     * a longer title was silently truncated into `banners.title` (defect D-42, the connection runs
     * with `strict => false`).
     *
     * @return array{0: array, 1: array}
     */
    public function adminRules(bool $creating): array
    {
        return [[
            'title' => 'required|max:191',
            'image' => ImageFile::rules($creating ? 'required' : 'nullable'),
            'banner_type' => 'required',
            'store_id' => 'required_if:banner_type,store_wise',
            'default_link' => 'nullable|url|max:2048',
            'title.0' => 'required|max:191',
        ], [
            'store_id.required_if' => translate('Provider is required when banner type is provider wise'),
            'title.0.required' => translate('Default data is required'),
        ]];
    }

    /** Save an admin banner and its title translations in one transaction. */
    public function adminSave(Request $request, ?Banner $banner = null): Banner
    {
        return DB::transaction(function () use ($request, $banner) {
            $saved = $banner === null
                ? $this->adminCreate($request)
                : $this->adminUpdate($request, $banner);

            Helpers::add_or_update_translations(
                request: $request,
                key_data: 'title',
                name_field: 'title',
                model_name: 'Banner',
                data_id: $saved->id,
                data_value: $saved->title
            );

            return $saved;
        });
    }

    private function adminCreate(Request $request): Banner
    {
        $banner = new Banner();
        $banner->image = FileStorage::upload(self::IMAGE_DIR, $request->file('image'));
        $banner->created_by = 'admin';

        return $this->adminFill($request, $banner);
    }

    private function adminUpdate(Request $request, Banner $banner): Banner
    {
        if ($request->hasFile('image')) {
            $banner->image = FileStorage::update(self::IMAGE_DIR, $banner->image, $request->file('image'));
        }

        return $this->adminFill($request, $banner);
    }

    /**
     * The columns both admin write paths set. `status` and `featured` are not among them -- those
     * are the two toggles' business -- and `created_by` is set once, on create.
     *
     * The zone expression was written as
     *
     *     $request->zone_id ?? $request->banner_type == 'store_wise' ? <store's zone> : 0
     *
     * and `??` binds tighter than `?:`, so what it tested was `($request->zone_id ?? ($type ==
     * 'store_wise'))`: a posted `zone_id` was never used, it only forced the store lookup, and
     * with no `store_id` beside it that lookup produced a null zone and the insert failed
     * ("Failed to add banner"). Parenthesised (defect D-41, fixed) it means what it reads like --
     * the posted zone, else the store's zone for a store-wide banner, else none. The form does not
     * post `zone_id` on this screen, so every request it sends behaves exactly as before.
     */
    private function adminFill(Request $request, Banner $banner): Banner
    {
        $banner->title = $request->title[$this->defaultIndex($request)];
        $banner->type = $request->banner_type;
        $banner->zone_id = $request->zone_id ?? ($request->banner_type == 'store_wise'
            ? Store::whereKey($request->store_id)->first(['zone_id'])->zone_id
            : 0);
        $banner->data = ($request->banner_type == 'store_wise')
            ? $request->store_id
            : (($request->banner_type == 'item_wise') ? $request->item_id : '');
        $banner->module_id = Config::get('module.current_module_id');
        $banner->default_link = $request->default_link;
        $banner->save();

        return $banner;
    }

    public function adminToggleStatus(Banner $banner): void
    {
        $banner->update(['status' => ! $banner->status]);
    }

    public function adminToggleFeatured(Banner $banner): void
    {
        $banner->update(['featured' => ! $banner->featured]);
    }

    /** NOT `providerDelete()`: the file goes through the helper here, the storage layer there. */
    public function adminDelete(Banner $banner): void
    {
        if ($banner->image) {
            Helpers::check_and_delete(self::IMAGE_DIR, $banner->image);
        }

        $banner->translations()->delete();
        $banner->delete();
    }

    // ================================================================= the provider panel
    //
    // The store is read here, from the panel's session, so a caller cannot leave the scoping out.

    /** `rental::provider.banner.list` prints the paginator, the languages and the locale. */
    public function providerScreen(Request $request): array
    {
        return [
            'banners' => $this->providerQuery($request)->paginate(config('default_pagination')),
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ];
    }

    public function providerEditScreen(Banner $banner): array
    {
        $banner->load(['translations', 'storage']);

        return [
            'banner' => $banner,
            'language' => getWebConfig('language') ?? [],
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
        ];
    }

    public function providerExportRows(Request $request): Collection
    {
        return $this->providerQuery($request)->get();
    }

    /**
     * NOT `adminQuery()`. Three differences, all deliberate: the scope is the store rather than
     * the module, the search is grouped and **AND**-ed so every word must match, and nothing is
     * eager-loaded -- the provider list prints no image through the storage relation.
     */
    private function providerQuery(Request $request)
    {
        return Banner::query()
            ->when($request->filled('search'), function ($query) use ($request) {
                $keys = explode(' ', $request->input('search'));
                $query->where(function ($subQuery) use ($keys) {
                    foreach ($keys as $key) {
                        $subQuery->where('title', 'LIKE', '%'.$key.'%');
                    }
                });
            })
            ->where('data', Helpers::get_store_id())
            ->where('created_by', 'store')
            ->latest();
    }

    /**
     * Refuse a banner this store did not create. 404 rather than 403, so a probe cannot tell a
     * foreign banner from a missing one.
     */
    public function providerAuthorize(Banner $banner): void
    {
        abort_unless($banner->created_by === 'store'
            && (string) $banner->data === (string) Helpers::get_store_id(), 404);
    }

    /**
     * The rules: the title and the image, and nothing else.
     *
     * NOT `adminRules()` -- there is no type to validate and no store to pick, because both come
     * from the session.
     *
     * @return array{0: array, 1: array}
     */
    public function providerRules(bool $creating): array
    {
        return [[
            'title' => 'required|max:191',
            'title.0' => 'required|max:191',
            'default_link' => 'nullable|url|max:2048',
            'image' => ImageFile::rules($creating ? 'required' : 'nullable'),
        ], []];
    }

    /**
     * Create a banner for the selected store, in a transaction with its translations.
     *
     * `type`, `data`, `zone_id`, `module_id` and `created_by` all come from the store, never from
     * the form, so a posted type or store id is ignored.
     */
    public function providerCreate(Request $request): Banner
    {
        return DB::transaction(function () use ($request) {
            $store = Helpers::get_store_data();

            $banner = new Banner();
            $banner->title = $request->title[$this->defaultIndex($request)];
            $banner->zone_id = $store->zone_id ?? 0;
            $banner->data = $store->id;
            $banner->image = FileStorage::upload(self::IMAGE_DIR, $request->file('image'));
            $banner->module_id = $store->module_id ?? null;
            $banner->type = 'store_wise';
            $banner->default_link = $request->default_link;
            $banner->created_by = 'store';
            $banner->save();

            Helpers::add_or_update_translations(
                request: $request,
                key_data: 'title',
                name_field: 'title',
                model_name: 'Banner',
                data_id: $banner->id,
                data_value: $banner->title
            );

            return $banner;
        });
    }

    /**
     * Change a provider banner: its title, its artwork and its link.
     *
     * **No transaction**, unlike the create and unlike the admin half -- the row and its
     * translations are written separately, as they were. Nothing else is touched: a provider
     * cannot move its banner to another store or change its type.
     */
    public function providerUpdate(Request $request, Banner $banner): Banner
    {
        if ($request->hasFile('image')) {
            $banner->image = FileStorage::update(self::IMAGE_DIR, $banner->image, $request->file('image'));
        }

        $banner->title = $request->title[$this->defaultIndex($request)];
        $banner->default_link = $request->default_link;
        $banner->save();

        Helpers::add_or_update_translations(
            request: $request,
            key_data: 'title',
            name_field: 'title',
            model_name: 'Banner',
            data_id: $banner->id,
            data_value: $banner->title
        );

        return $banner;
    }

    public function providerToggleStatus(Banner $banner): void
    {
        $banner->update(['status' => ! $banner->status]);
    }

    public function providerToggleFeatured(Banner $banner): void
    {
        $banner->update(['featured' => ! $banner->featured]);
    }

    // ================================================================= shared

    /**
     * Where `default` sits in the posted `lang[]`.
     *
     * A request without `lang[]` used to reach `array_search('default', null)` and was a 500 on
     * all four write routes (defect D-38, fixed); it now reads the first title, which is what a
     * `lang[]` carrying no `default` already did -- `array_search()` returned false and
     * `$titles[false]` is `$titles[0]`. Nothing changes for a request the form sent.
     */
    private function defaultIndex(Request $request): int
    {
        $locales = is_array($request->lang) ? $request->lang : ['default'];
        $index = array_search('default', $locales);

        return $index === false ? 0 : (int) $index;
    }

    public function providerDelete(Banner $banner): void
    {
        if ($banner->image) {
            FileStorage::delete(self::IMAGE_DIR, $banner->image);
        }

        $banner->translations()->delete();
        $banner->delete();
    }
}
