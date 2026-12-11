<?php

namespace Modules\Rental\Services\Promotion;

use App\CentralLogics\Helpers;
use App\Models\Coupon;
use App\Models\Store;
use App\Models\Translation;
use App\Models\Zone;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * The rental coupon screens, admin and provider (doc section 84).
 *
 * The two surfaces are **not** the same feature behind one guard, and nothing is shared between
 * the `admin*` and `provider*` halves below beyond the search clause:
 *
 *  - an admin coupon belongs to the module (`created_by = admin`, `module_id = current module`)
 *    and may be zone-wide, store-wide, first-order or pro-customer; a provider coupon belongs to
 *    one store (`created_by = vendor`, `store_id`) and is only a flat discount or free delivery;
 *  - the admin half writes its title translations through `Helpers::add_or_update_translations()`,
 *    the provider half writes `translations` rows itself, with its own rule for what a blank
 *    translation of the current locale means;
 *  - the admin half refuses to re-activate an expired coupon, the provider half does not;
 *  - the provider half scopes **every** read and write to the selected store, so a coupon id from
 *    the URL cannot reach an admin coupon or another store's (404, not 403).
 *
 * Kept apart deliberately (rule D15). Where that means two methods doing nearly the same thing,
 * the duplication is the point: a change to one surface must not silently reach the other.
 */
class CouponService
{
    // ================================================================= the admin panel

    /** Everything `rental::admin.coupon.list` prints. */
    public function adminScreen(Request $request): array
    {
        return [
            'coupons' => $this->adminQuery($request)->paginate(config('default_pagination')),
            'language' => getWebConfig('language'),
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
            'zones' => Zone::where('status', 1)->get(['id', 'name']),
            // The customer picker is a select2: only the ones already chosen are hydrated.
            'users' => Helpers::customers_by_ids(array_merge((array) old('customer_ids', []), [$request['customer']])),
            'selected_stores' => Store::whereIn('id', array_filter((array) old('store_ids', []), 'is_numeric'))->get(['id', 'name']),
        ];
    }

    /** Everything `rental::admin.coupon.edit` prints. The coupon is **not** store-scoped here. */
    public function adminEditScreen(Coupon $coupon): array
    {
        $coupon->load('translations');

        return [
            'coupon' => $coupon,
            'language' => getWebConfig('language') ?? [],
            'defaultLang' => str_replace('_', '-', app()->getLocale()),
            'zones' => Zone::where('status', 1)->get(['id', 'name']),
            'users' => Helpers::customers_by_ids(json_decode($coupon->customer_id)),
        ];
    }

    /** The sheet's rows -- a Collection, which `CouponExport` sizes its style range from. */
    public function adminExportRows(Request $request): Collection
    {
        return $this->adminQuery($request)->get();
    }

    private function adminQuery(Request $request)
    {
        return Coupon::with('module')
            ->where('created_by', 'admin')
            ->where('module_id', Config::get('module.current_module_id'))
            ->when($request['search'], fn ($query) => $this->applySearch($query, $request['search']))
            ->latest();
    }

    /**
     * The rules.
     *
     * `title.0` was declared **twice**, and the later bare `required` replaced the earlier
     * `required|max:191`, so no length limit applied at all. `coupons.title` is `varchar(191)` and
     * the connection runs with `strict => false`, so a longer title was silently truncated on the
     * way in (defect D-42). The duplicate is gone and the declared limit applies.
     *
     * @return array{0: array, 1: array}
     */
    public function adminRules(int|string|null $id = null): array
    {
        return [[
            'code' => 'required|max:100|unique:coupons,code'.($id ? ','.$id : ''),
            'title.0' => 'required|max:191',
            'coupon_type' => 'required|in:zone_wise,store_wise,first_order,pro_customer,default',
            'zone_ids' => 'required_if:coupon_type,zone_wise',
            'store_ids' => 'required_if:coupon_type,store_wise',
            // A value that is not a provider (the form's own "Select provider" text once got through) is refused.
            'store_ids.*' => 'exclude_unless:coupon_type,store_wise|exists:stores,id',
        ] + $this->valueRules($id === null), [
            'title.0.required' => translate('Default title is required'),
            'title.0.max' => translate('Title must not be greater than 191 characters'),
            'zone_ids.required_if' => translate('Zone is required when coupon type is zone wise'),
            'store_ids.required_if' => translate('Provider is required when coupon type is provider wise'),
            'store_ids.*.exists' => translate('Provider is required when coupon type is provider wise'),
        ]];
    }

    private function valueRules(bool $creating): array
    {
        return [
            'start_date' => $creating ? 'required|date|after_or_equal:today' : 'required|date',
            'expire_date' => 'required|date|after_or_equal:start_date',
            'limit' => 'nullable|integer|min:1|max:100',
            'discount_type' => 'nullable|in:amount,percent',
            'discount' => 'required|numeric|min:0|max:'.(request('discount_type') === 'percent' ? 100 : 999999999999.99),
            'min_purchase' => 'nullable|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:0',
        ];
    }

    /**
     * Save an admin coupon and its title translations in one transaction.
     *
     * Passing no coupon creates one. `data` carries the zone or store ids for the two scoped
     * types and `""` for the rest; a store-wide coupon also keeps its **first** store in
     * `store_id`, which is what the storefront reads.
     */
    public function adminSave(Request $request, ?Coupon $coupon = null): Coupon
    {
        return DB::transaction(function () use ($request, $coupon) {
            $coupon = $this->adminFill($request, $coupon ?? new Coupon());

            Helpers::add_or_update_translations(
                request: $request,
                key_data: 'title',
                name_field: 'title',
                model_name: 'Coupon',
                data_id: $coupon->id,
                data_value: $coupon->title
            );

            return $coupon;
        });
    }

    private function adminFill(Request $request, Coupon $coupon): Coupon
    {
        $data = '';
        if ($request->coupon_type == 'zone_wise') {
            $data = $request->zone_ids;
        } elseif ($request->coupon_type == 'store_wise') {
            $data = $request->store_ids;
        }

        $coupon->title = $request->title[$this->defaultIndex($request)];
        $coupon->code = $request->code;
        $coupon->limit = $request->coupon_type == 'first_order' ? 1 : $request->limit;
        $coupon->coupon_type = $request->coupon_type;
        $coupon->start_date = $request->start_date;
        $coupon->expire_date = $request->expire_date;
        $coupon->min_purchase = $request?->min_purchase ?? 0;
        $coupon->max_discount = $request?->max_discount ?? 0;
        $coupon->discount = $request->discount ?? 0;
        $coupon->discount_type = $request->discount_type ?? '';
        $coupon->status = 1;
        $coupon->created_by = 'admin';
        $coupon->data = json_encode($data);
        $coupon->customer_id = json_encode($request->customer_ids ?? ['all']);
        $coupon->module_id = Config::get('module.current_module_id');
        $coupon->store_id = is_array($data) && $request->coupon_type == 'store_wise' ? $data[0] : null;
        $coupon->save();

        return $coupon;
    }

    /**
     * Flip an admin coupon's switch, refusing to turn an expired one back on -- a coupon past its
     * expiry date would be active and still rejected at checkout.
     *
     * @return bool false when the refusal applied and nothing changed
     */
    public function adminToggleStatus(Coupon $coupon): bool
    {
        if (! $coupon->status && Carbon::parse($coupon->expire_date)->startOfDay() < Carbon::today()) {
            return false;
        }

        $coupon->update(['status' => ! $coupon->status]);

        return true;
    }

    public function adminDelete(Coupon $coupon): void
    {
        $coupon?->translations()?->delete();
        $coupon?->delete();
    }

    // ================================================================= the provider panel
    //
    // Everything below reads the selected store from `Helpers::get_store_id()` itself, so a caller
    // cannot leave the scoping out.

    /** `rental::provider.coupon.list` prints the paginator and nothing else. */
    public function providerList(Request $request): LengthAwarePaginator
    {
        return $this->providerQuery($request)->paginate(config('default_pagination'));
    }

    /**
     * The sheet's rows.
     *
     * `module` is eager-loaded here and not on the list because the sheet prints the module name
     * and the screen does not. Without it the export was a 500 for every provider with at least
     * one coupon -- lazy loading is off, so reading the relation in the blade threw (doc section
     * 84, defect D-36). An empty result never reached the row loop, which is why the screen's
     * own "no coupons yet" state looked fine.
     */
    public function providerExportRows(Request $request): Collection
    {
        return $this->providerQuery($request)->with('module')->get();
    }

    /**
     * NOT `adminQuery()`: no `module` eager load -- the provider list and sheet never print it --
     * and the scope is the store rather than the module.
     */
    private function providerQuery(Request $request)
    {
        return Coupon::where('created_by', 'vendor')
            ->where('store_id', Helpers::get_store_id())
            ->when($request['search'], fn ($query) => $this->applySearch($query, $request['search']))
            ->latest();
    }

    /** The coupon behind the edit form, with the untranslated title and one row per locale. */
    public function providerFindForEdit(mixed $id): Coupon
    {
        return Coupon::withoutGlobalScope('translate')->with('translations')
            ->where(['id' => $id])
            ->where('created_by', 'vendor')
            ->where('store_id', Helpers::get_store_id())
            ->firstOrFail();
    }

    /**
     * Refuse a coupon this store did not create.
     *
     * For the routes that arrive by route binding, which knows nothing about stores. 404 rather
     * than 403, so a probe cannot tell a foreign coupon from a missing one.
     */
    public function providerAuthorize(Coupon $coupon): void
    {
        abort_unless($coupon->created_by === 'vendor'
            && (string) $coupon->store_id === (string) Helpers::get_store_id(), 404);
    }

    /**
     * The rules.
     *
     * `max:191` sits on `title`, which the form posts as an array -- so that rule limits the
     * **count** of locales, not the length of any title. It is left where it is, and the length
     * limit the screen meant to declare is now on `title.0`, which is the value that goes into
     * `coupons.title` (`varchar(191)`, silently truncated before -- defect D-42).
     *
     * A provider may only offer a flat discount or free delivery; the zone- and store-wide types
     * are the admin's.
     *
     * @return array{0: array, 1: array}
     */
    public function providerRules(mixed $id = null): array
    {
        return [[
            'code' => $id ? 'required|max:100|unique:coupons,code,'.$id : 'required|unique:coupons|max:100',
            'title' => 'required|max:191',
            'coupon_type' => 'required|in:free_delivery,default',
            'title.0' => 'required|max:191',
        ] + $this->valueRules($id === null), [
            'title.0.required' => translate('Default title is required'),
            'title.0.max' => translate('Title must not be greater than 191 characters'),
        ]];
    }

    /**
     * Create a coupon for the selected store.
     *
     * `created_by`, `store_id` and `module_id` come from the session, never from the form, so a
     * posted `store_id` is ignored.
     */
    public function providerCreate(Request $request): Coupon
    {
        $coupon = $this->providerFill($request, new Coupon());
        $coupon->status = 1;
        $coupon->created_by = 'vendor';
        $coupon->data = json_encode('');
        $coupon->store_id = Helpers::get_store_id();
        $coupon->module_id = Helpers::get_store_data()->module_id;
        $coupon->save();

        $rows = [];
        foreach ($this->providerTranslationValues($request, $coupon) as $locale => $value) {
            $rows[] = [
                'translationable_type' => 'App\Models\Coupon',
                'translationable_id' => $coupon->id,
                'locale' => $locale,
                'key' => 'title',
                'value' => $value,
            ];
        }
        Translation::insert($rows);

        return $coupon;
    }

    public function providerUpdate(Request $request, mixed $id): Coupon
    {
        $coupon = Coupon::where(['id' => $id, 'created_by' => 'vendor', 'store_id' => Helpers::get_store_id()])->firstOrFail();
        $this->providerFill($request, $coupon)->save();

        foreach ($this->providerTranslationValues($request, $coupon) as $locale => $value) {
            Translation::updateOrInsert([
                'translationable_type' => 'App\Models\Coupon',
                'translationable_id' => $coupon->id,
                'locale' => $locale,
                'key' => 'title',
            ], ['value' => $value]);
        }

        return $coupon;
    }

    /**
     * The columns both provider write paths set. `status`, `created_by`, `data`, `store_id` and
     * `module_id` are the creator's business only -- an update leaves all five alone.
     */
    private function providerFill(Request $request, Coupon $coupon): Coupon
    {
        $coupon->title = $request->title[$this->defaultIndex($request)];
        $coupon->code = $request->code;
        $coupon->limit = $request->coupon_type == 'first_order' ? 1 : $request->limit;
        $coupon->coupon_type = $request->coupon_type;
        $coupon->start_date = $request->start_date;
        $coupon->expire_date = $request->expire_date;
        $coupon->min_purchase = $request->min_purchase != null ? $request->min_purchase : 0;
        $coupon->max_discount = $request->max_discount != null ? $request->max_discount : 0;
        $coupon->discount = $request->discount_type == 'amount' ? $request->discount : $request['discount'];
        $coupon->discount_type = $request->discount_type ?? '';
        $coupon->customer_id = json_encode($request->customer_ids ?? ['all']);

        return $coupon;
    }

    /**
     * Which locales get a title row, and what goes in it.
     *
     * `default` never gets one -- it is the `coupons.title` column. For the rest, a filled input is
     * stored as posted; a **blank** input is stored as `$coupon->title`, but only for the locale the
     * panel is currently in, so that locale always has a value. A blank input for any other locale
     * is skipped.
     *
     * NOT the admin half's `Helpers::add_or_update_translations()`, which has no such rule.
     *
     * @return array<string, string> locale => title
     */
    private function providerTranslationValues(Request $request, Coupon $coupon): array
    {
        $currentLocale = str_replace('_', '-', app()->getLocale());
        $titles = $request->title;
        $values = [];

        foreach ($this->postedLocales($request) as $index => $locale) {
            if ($locale === 'default') {
                continue;
            }

            if ($currentLocale == $locale && ! ($titles[$index] ?? null)) {
                // `$coupon->title` and not the posted default title, because `getTitleAttribute()`
                // returns the **translated** value: on a create there is nothing to translate and
                // this is the title just posted, while on an update of a coupon that already has a
                // row for this locale it is that row's old text -- so blanking the input there
                // keeps what was there instead of falling back. Both are current behaviour.
                $values[$locale] = $coupon->title;
            } elseif ($titles[$index] ?? null) {
                $values[$locale] = $titles[$index];
            }
        }

        return $values;
    }

    public function providerToggleStatus(Coupon $coupon): void
    {
        $coupon->update(['status' => ! $coupon->status]);
    }

    public function providerDelete(Coupon $coupon): void
    {
        $coupon?->translations()?->delete();
        $coupon?->delete();
    }

    // ================================================================= shared

    /**
     * The locales the form posted, and where `default` sits among them.
     *
     * The form always posts `lang[]` with `default` first. A request without it used to reach
     * `array_search('default', null)` and was a 500 on all four write routes (defect D-38); it now
     * reads the first title, which is what a `lang[]` carrying no `default` already did --
     * `array_search()` returned false and `$titles[false]` is `$titles[0]`. Nothing changes for a
     * request the form sent.
     */
    private function postedLocales(Request $request): array
    {
        return is_array($request->lang) ? $request->lang : ['default'];
    }

    private function defaultIndex(Request $request): int
    {
        $index = array_search('default', $this->postedLocales($request));

        return $index === false ? 0 : (int) $index;
    }

    /**
     * The search box, on both surfaces: every whitespace-separated word matched against the title
     * and the code, any one of them hitting being enough.
     */
    private function applySearch($query, mixed $search)
    {
        $key = explode(' ', (string) $search);

        return $query->where(function ($q) use ($key) {
            foreach ($key as $value) {
                $q->orWhere('title', 'like', "%{$value}%")
                    ->orWhere('code', 'like', "%{$value}%");
            }
        });
    }
}
