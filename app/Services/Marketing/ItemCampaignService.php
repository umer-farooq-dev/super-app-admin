<?php

namespace App\Services\Marketing;

use App\CentralLogics\Helpers;
use App\Models\Allergy;
use App\Models\GenericName;
use App\Models\Nutrition;
use App\Models\Store;
use App\Models\Translation;
use App\Rules\ImageFile;
use App\Traits\System\PrioritySettingsTrait;
use App\Models\ItemCampaign;
use App\Scopes\StoreScope;
use App\Services\BaseService;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Traits\Customer\PersonalizationTrait;
use App\Services\System\BusinessSettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\TaxModule\Entities\SystemTaxSetup;
use Modules\TaxModule\Entities\Taxable;

class ItemCampaignService extends BaseService
{
    use PersonalizationTrait, PrioritySettingsTrait;
    private const DEFAULT_SORT = 1;
    private const LIST_COLUMNS = [
        'item_campaigns.id', 'item_campaigns.title', 'item_campaigns.description', 'item_campaigns.slug',
        'item_campaigns.image', 'item_campaigns.price', 'item_campaigns.discount', 'item_campaigns.discount_type',
        'item_campaigns.stock', 'item_campaigns.veg',
        'item_campaigns.maximum_cart_quantity', 'item_campaigns.category_id', 'item_campaigns.category_ids',
        'item_campaigns.unit_id', 'item_campaigns.module_id',
        'item_campaigns.store_id', 'item_campaigns.start_date', 'item_campaigns.end_date',
        'item_campaigns.start_time', 'item_campaigns.end_time',
        'item_campaigns.variations', 'item_campaigns.food_variations', 'item_campaigns.choice_options',
    ];
    public function getByIdsWithStorage(array $ids): mixed
    {
        return $this->byIdsQuery($ids, ['storage'], withoutTranslate: true)->get()->keyBy('id');
    }
    public function findActiveDetail(mixed $identifier): mixed
    {
        return ItemCampaign::active()
            ->when(config('module.current_module_data'), function ($query) {
                $query->module(config('module.current_module_data')['id']);
            })
            ->when(is_numeric($identifier), fn ($query) => $query->where('id', $identifier))
            ->when(! is_numeric($identifier), fn ($query) => $query->where('slug', $identifier))
            ->first();
    }
    public function getList(
        array $filters = [],
        array $with = [],
        array $withCount = [],
        bool $withTrashed = false,
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->buildQuery($filters)
            ->with($this->relations() + $with)
            ->withCount($withCount)
            ->paginate($this->pageSize($paginate), self::LIST_COLUMNS, 'page', $this->pageNumber($paginate));
    }
    /**
     * One store's own item campaigns, for the vendor panel. The customer-facing getList() above
     * is shaped for the storefront (its own relation set and column list), so it does not fit.
     */
    public function getVendorList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return ItemCampaign::withStorage()
            ->where('store_id', $filters['store_id'] ?? null)
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** Title search for the panel's ajax item table. */
    public function getVendorSearchList(array $filters = [], int $limit = 50): mixed
    {
        $terms = explode(' ', (string) ($filters['search'] ?? ''));

        return ItemCampaign::where('store_id', $filters['store_id'] ?? null)
            ->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere('title', 'like', "%{$term}%");
                }
            })
            ->limit($limit)
            ->get();
    }

    public function findActiveWithModule(mixed $id): ?ItemCampaign
    {
        return $this->find($id, ['module'], true);
    }
    public function getByIdsWithModule(array $ids, bool $activeOnly = false): array
    {
        return $this->byIdsQuery($ids, ['module'], $activeOnly)
            ->get()
            ->keyBy('id')
            ->all();
    }
    /**
     * One campaign with `StoreScope` lifted.
     *
     * **Not** `find()`, which leaves the scope on: an admin rebuilding a cart line reaches a
     * campaign of whatever store the order belongs to, not the one the session is pinned to.
     */
    public function findAnyStore(mixed $id): ?ItemCampaign
    {
        return ItemCampaign::withoutGlobalScope(StoreScope::class)->find($id);
    }

    public function find(mixed $id, array $relations = [], bool $active = false): ?ItemCampaign
    {
        return ItemCampaign::with($relations)
            ->when($active, fn ($query) => $query->active())
            ->find($id);
    }
    public function getRunningForStores(array $storeIds, array $columns): mixed
    {
        return ItemCampaign::whereIn('store_id', $storeIds)->active()->running()->get($columns);
    }
    private function byIdsQuery(array $ids, array $relations = [], bool $activeOnly = false, bool $withoutTranslate = false): mixed
    {
        return ItemCampaign::when($withoutTranslate, fn ($query) => $query->withoutGlobalScope('translate'))
            ->with($relations)
            ->when($activeOnly, fn ($query) => $query->active())
            ->whereIn('id', $ids);
    }
    private function buildQuery(array $filters): Builder
    {
        $zoneIds = $filters['zone_ids'] ?? [];
        $moduleId = $filters['module_id'] ?? null;

        $query = ItemCampaign::translateOnly(['title', 'description'])
            ->active()
            ->whereHas('module.zones', fn ($q) => $q->whereIn('zones.id', $zoneIds))
            ->whereHas('store', function ($q) use ($zoneIds, $moduleId) {
                $q->active()
                    ->when($moduleId, function ($q) use ($moduleId) {
                        $q->where('module_id', $moduleId)
                            ->whereHas('zone.modules', fn ($z) => $z->where('modules.id', $moduleId));
                    })
                    ->whereIn('zone_id', $zoneIds);
            })
            ->running();

        return $this->applySort($query, $filters);
    }
    private function applySort(Builder $query, array $filters): Builder
    {
        if ((app(BusinessSettingService::class)->value('item_campaign_default_status') ?? self::DEFAULT_SORT) == self::DEFAULT_SORT) {
            return $this->applyCampaignPersonalization($query, $filters['customer_id'] ?? null)->latest();
        }

        return match ($this->findPrioritySetting(name: 'item_campaign_sort_by_general', type: 'general')) {
            'order_count' => $query->withCount([
                'orderdetails' => fn ($q) => $q->whereHas(
                    'order',
                    fn ($o) => $o->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled'])
                ),
            ])->orderByDesc('orderdetails_count'),
            'a_to_z' => $query->orderBy('title'),
            'z_to_a' => $query->orderByDesc('title'),
            'end_first' => $query->orderBy('end_date'),
            'latest_created' => $query->latest(),
            default => $query,
        };
    }
    private function relations(): array
    {
        return [
            'storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS),
            'unit' => fn ($query) => $query->translateOnly(['unit'])->select('id', 'unit'),
            'module' => fn ($query) => $query->withoutGlobalScope('translate')->select('id', 'module_type'),
            'store' => fn ($query) => $query->translateOnly(['name'])
                ->select('id', 'name', 'slug', 'logo', 'module_id', 'zone_id', 'delivery_time', 'free_delivery', 'schedule_order')
                ->with([
                    'storage' => fn ($q) => $q->select(STORAGE_RELATION_COLUMNS),
                    'storeConfig' => fn ($q) => $q->select('store_id', 'verified_seller', 'halal_tag_status'),
                    'discount' => fn ($q) => $q->validate(),
                ]),
        ];
    }

    // ================================================================= the admin panel
    //
    // Everything below belongs to `Admin\CampaignController` (doc section 71), kept apart from the
    // storefront methods above (§15 D15): these filter by the selected module rather than by zone,
    // and they write.
    //
    // `adminCreate()` and `adminUpdate()` were a 278-line and a 271-line controller method whose
    // middles were the same code. The shared middle is `adminBuildPayload()`; what genuinely
    // differs is listed on each method.

    /**
     * The admin list of discounted items.
     *
     * **Not** `getList()`: that one is zone- and personalisation-aware for the storefront.
     */
    public function adminList(array $key, mixed $moduleId, mixed $storeId)
    {
        return $this->adminQuery($key, $moduleId)
            ->with(['store:id,name', 'category:id,name'])
            ->when($storeId && is_numeric($storeId), fn ($q) => $q->where('store_id', $storeId))
            ->latest()->paginate(config('default_pagination'));
    }

    public function adminExportRows(array $key, mixed $moduleId)
    {
        return ItemCampaign::with(['unit', 'store'])->where('module_id', $moduleId)
            ->when(isset($key), function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('title', 'like', "%{$value}%");
                    }
                });
            })
            ->latest()->get();
    }

    /**
     * `isset($key)` is always true -- see the note on the same wrapper in `CampaignService`.
     */
    private function adminQuery(array $key, mixed $moduleId)
    {
        return ItemCampaign::withStorage()->where('module_id', $moduleId)
            ->when(isset($key), function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('title', 'like', "%{$value}%");
                    }
                });
            });
    }

    /**
     * The store the item list was filtered to, whose name the heading prints. Plain lookup, no
     * relations -- only `name` is read.
     */
    public function adminFilterStore(mixed $storeId): ?Store
    {
        return Store::where('id', $storeId)->first() ?? null;
    }

    public function adminFindForEdit(mixed $id): ItemCampaign
    {
        return ItemCampaign::withoutGlobalScope('translate')->with(['translations', 'category', 'store'])->findOrFail($id);
    }

    public function adminFindForView(mixed $id): ItemCampaign
    {
        return ItemCampaign::withStorage()
            ->with(['store.storage', 'store.zone', 'module.storage', 'category.parent', 'nutritions', 'allergies', 'generic', 'unit'])
            ->findOrFail($id);
    }

    public function adminOrders(ItemCampaign $campaign)
    {
        return $campaign->orderdetails()
            ->with(['order.customer', 'order.store.storage'])
            ->paginate(config('default_pagination'));
    }

    /**
     * The tax rows already attached, for the edit form's pre-selection.
     */
    public function adminTaxIds(ItemCampaign $campaign): array
    {
        return $campaign->taxVats()->pluck('tax_id')->toArray();
    }

    public function adminSetStatus(mixed $id, mixed $status): void
    {
        $campaign = ItemCampaign::findOrFail($id);
        $campaign->status = $status;
        $campaign->save();
    }

    public function adminDelete(ItemCampaign $campaign): void
    {
        Helpers::check_and_delete('campaign/', $campaign->image);

        $campaign->translations()->delete();
        $campaign?->taxVats()->delete();
        $campaign?->carts()?->delete();
        $campaign->delete();
    }

    /**
     * Create a discounted item.
     *
     * Only `adminCreate` has `unique` on the title, requires an image, and requires the store and
     * the schedule -- an update cannot move the item to another store or clear its dates.
     */
    public function adminCreate(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|max:191|unique:item_campaigns',
            'image' => ImageFile::rules('required'),
            'category_id' => 'required',
            'price' => 'required|numeric|between:0.01,999999999999.99',
            'store_id' => 'required',
            'start_time' => 'required',
            'end_time' => 'required',
            'start_date' => 'required',
            'veg' => 'required',
            'description' => 'max:1000',
            'title.0' => 'required',
            'description.0' => 'required',
        ], [
            'category_id.required' => translate('Select category'),
            'title.0.required' => translate('Default title is required'),
            'description.0.required' => translate('Default description is required'),
        ]);

        if ($validator->fails()) {
            return ['errors' => Helpers::error_processor($validator)];
        }

        if ($refusal = $this->adminDiscountRefusal($request, $validator)) {
            return $refusal;
        }

        $campaign = new ItemCampaign;

        $payload = $this->adminBuildPayload($request, $validator, $campaign);
        if (isset($payload['errors'])) {
            return $payload;
        }

        $campaign->admin_id = auth('admin')->id();
        $campaign->title = $request->title[array_search('default', $request->lang)];
        $campaign->description = $request->description[array_search('default', $request->lang)];
        $campaign->image = Helpers::upload('campaign/', 'png', $request->file('image'));
        $this->fillAdminColumns($campaign, $request, $payload);
        $campaign->store_id = $request->store_id;
        $campaign->module_id = Config::get('module.current_module_id');
        $campaign->save();

        $this->syncAdminRelations($campaign, $payload);
        $this->syncAdminTaxes($campaign, $request, replace: false);

        Translation::insert($this->adminTranslationRows($request, $campaign));

        return [];
    }

    /**
     * Change a discounted item.
     *
     * Only `adminUpdate` back-fills the slug, replaces the tax rows instead of adding to them, and
     * leaves store / module / admin_id alone. The image is replaced only when one was posted.
     */
    public function adminUpdate(ItemCampaign $campaign, Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|array',
            'category_id' => 'required',
            'price' => 'required|numeric|between:0.01,999999999999.99',
            'veg' => 'required',
            'description.*' => 'max:1000',
            'title.0' => 'required',
            'description.0' => 'required',
        ], [
            'title.0.required' => translate('Default title is required'),
            'description.0.required' => translate('Default description is required'),
        ]);

        if ($validator->fails()) {
            return ['errors' => Helpers::error_processor($validator)];
        }

        if ($refusal = $this->adminDiscountRefusal($request, $validator)) {
            return $refusal;
        }

        $payload = $this->adminBuildPayload($request, $validator, $campaign);
        if (isset($payload['errors'])) {
            return $payload;
        }

        // A row saved before slugs existed gets one now, built from the title it had at that
        // moment plus its id. An existing slug is never recomputed, so a renamed campaign keeps
        // the URL it was shared with.
        $slug = Str::slug($request->title[array_search('default', $request->lang)]);
        $campaign->slug = $campaign->slug ? $campaign->slug : "{$slug}{$campaign->id}";
        $campaign->title = $request->title[array_search('default', $request->lang)];
        $campaign->description = $request->description[array_search('default', $request->lang)];
        $campaign->image = $request->has('image') ? Helpers::update('campaign/', $campaign->image, 'png', $request->file('image')) : $campaign->image;
        $this->fillAdminColumns($campaign, $request, $payload);
        $campaign->save();

        $this->syncAdminRelations($campaign, $payload);
        $this->syncAdminTaxes($campaign, $request, replace: true);

        $this->adminUpsertTranslations($request, $campaign);

        return [];
    }

    /**
     * The discount must leave something to pay.
     *
     * Kept exactly as it was, including the double check: the message is added to a validator that
     * has already passed, so `$validator->fails()` is then true and both halves of
     * `$request['price'] <= $dis || $validator->fails()` say the same thing.
     */
    private function adminDiscountRefusal(Request $request, $validator): ?array
    {
        $dis = $request['discount_type'] == 'percent'
            ? ($request['price'] / 100) * $request['discount']
            : $request['discount'];

        if ($request['price'] <= $dis) {
            $validator->getMessageBag()->add('discount', translate('messages.Discount can not be more than the selling price'));
        }

        if ($request['price'] <= $dis || $validator->fails()) {
            return ['errors' => Helpers::error_processor($validator)];
        }

        return null;
    }

    /**
     * Everything the two write paths built identically: the free-text lookups that get created on
     * the fly, the category path, the attribute choices and their variation matrix, and the food
     * variations.
     *
     * Returns `['errors' => ...]` the moment one of the variation guards refuses, which is what the
     * controller used to do with a bare `return` from the middle of the method.
     *
     * The `$campaign` is passed because `category_ids`, `category_id` and `choice_options` were
     * assigned onto it as they were computed, before the rest of the columns.
     */
    private function adminBuildPayload(Request $request, $validator, ItemCampaign $campaign): array
    {
        $nutrition_ids = [];
        if ($request->nutritions != null) {
            foreach ($request->nutritions as $value) {
                $nutrition = Nutrition::firstOrNew(['nutrition' => $value]);
                $nutrition->save();
                $nutrition_ids[] = $nutrition->id;
            }
        }

        $allergy_ids = [];
        if ($request->allergies != null) {
            foreach ($request->allergies as $value) {
                $allergy = Allergy::firstOrNew(['allergy' => $value]);
                $allergy->save();
                $allergy_ids[] = $allergy->id;
            }
        }

        $generic_ids = [];
        if ($request->generic_name != null) {
            $generic_name = GenericName::firstOrNew(['generic_name' => $request->generic_name]);
            $generic_name->save();
            $generic_ids[] = $generic_name->id;
        }

        // The category path as positions 1..3; `category_id` itself is the sub-category when there
        // is one, which is what the storefront filters on.
        $category = [];
        foreach ([
            [$request->category_id, 1],
            [$request->sub_category_id, 2],
            [$request->sub_sub_category_id, 3],
        ] as [$id, $position]) {
            if ($id != null) {
                $category[] = ['id' => $id, 'position' => $position];
            }
        }

        $campaign->category_ids = json_encode($category);
        $campaign->category_id = $request->sub_category_id ? $request->sub_category_id : $request->category_id;

        $choice_options = [];
        if ($request->has('choice')) {
            foreach ($request->choice_no as $key => $no) {
                $str = 'choice_options_'.$no;
                if ($request[$str][0] == null) {
                    $validator->getMessageBag()->add('name', translate('messages.Attribute choice option value can not be null'));

                    return ['errors' => Helpers::error_processor($validator)];
                }
                $item['name'] = 'choice_'.$no;
                $item['title'] = $request->choice[$key];
                $item['options'] = explode(',', implode('|', preg_replace('/\s+/', ' ', $request[$str])));
                $choice_options[] = $item;
            }
        }
        $campaign->choice_options = json_encode($choice_options);

        // One variation row per combination of the chosen options, each with its own posted price
        // and stock. The field names are the combination with dots turned into underscores.
        $options = [];
        if ($request->has('choice_no')) {
            foreach ($request->choice_no as $no) {
                $options[] = explode(',', implode('|', $request['choice_options_'.$no]));
            }
        }

        $variations = [];
        $combinations = Helpers::combinations($options);
        if (count($combinations[0]) > 0) {
            foreach ($combinations as $combination) {
                $str = '';
                foreach ($combination as $k => $item) {
                    if ($k > 0) {
                        $str .= '-'.str_replace(' ', '', $item);
                    } else {
                        $str .= str_replace(' ', '', $item);
                    }
                }
                $variations[] = [
                    'type' => $str,
                    'price' => abs($request['price_'.str_replace('.', '_', $str)]),
                    'stock' => abs($request['stock_'.str_replace('.', '_', $str)]),
                ];
            }
        }

        $food_variations = [];
        if (isset($request->options)) {
            foreach (array_values($request->options) as $option) {
                $temp_variation['name'] = $option['name'];
                $temp_variation['type'] = $option['type'];
                $temp_variation['min'] = $option['min'] ?? 0;
                $temp_variation['max'] = $option['max'] ?? 0;
                $temp_variation['required'] = $option['required'] ?? 'off';

                if ($option['min'] > 0 && $option['min'] > $option['max']) {
                    $validator->getMessageBag()->add('name', translate('messages.Minimum value can not be greater then maximum value'));

                    return ['errors' => Helpers::error_processor($validator)];
                }
                if (! isset($option['values'])) {
                    $validator->getMessageBag()->add('name', translate('messages.Please add options for').$option['name']);

                    return ['errors' => Helpers::error_processor($validator)];
                }
                if ($option['max'] > count($option['values'])) {
                    $validator->getMessageBag()->add('name', translate('messages.Please add more options or change the max value for').$option['name']);

                    return ['errors' => Helpers::error_processor($validator)];
                }

                $temp_value = [];
                foreach (array_values($option['values']) as $value) {
                    // `$temp_option` is deliberately not reset: a value that posts no label keeps
                    // the previous one's. That is what it did and the form always sends a label.
                    if (isset($value['label'])) {
                        $temp_option['label'] = $value['label'];
                    }
                    $temp_option['optionPrice'] = $value['optionPrice'];
                    $temp_value[] = $temp_option;
                }
                $temp_variation['values'] = $temp_value;
                $food_variations[] = $temp_variation;
            }
        }

        return [
            'nutrition_ids' => $nutrition_ids,
            'allergy_ids' => $allergy_ids,
            'generic_ids' => $generic_ids,
            'variations' => $variations,
            'food_variations' => $food_variations,
        ];
    }

    /**
     * The columns both write paths set the same way.
     *
     * `discount` is assigned through a ternary whose two arms are identical -- untouched.
     */
    private function fillAdminColumns(ItemCampaign $campaign, Request $request, array $payload): void
    {
        $campaign->variations = json_encode($payload['variations']);
        $campaign->food_variations = json_encode($payload['food_variations']);
        $campaign->start_date = $request->start_date;
        $campaign->end_date = $request->end_date;
        $campaign->start_time = $request->start_time;
        $campaign->end_time = $request->end_time;
        $campaign->price = $request->price;
        $campaign->discount = $request->discount_type == 'amount' ? $request->discount : $request->discount;
        $campaign->discount_type = $request->discount_type;
        $campaign->attributes = $request->has('attribute_id') ? json_encode($request->attribute_id) : json_encode([]);
        $campaign->add_ons = $request->has('addon_ids') ? json_encode($request->addon_ids) : json_encode([]);
        $campaign->veg = $request->veg;
        $campaign->unit_id = $request->unit;
        $campaign->maximum_cart_quantity = $request->maximum_cart_quantity;
        $campaign->stock = $request->current_stock;
    }

    /**
     * The pivots, after the row is saved.
     *
     * Generic names are pharmacy-only; the other two apply everywhere.
     */
    private function syncAdminRelations(ItemCampaign $campaign, array $payload): void
    {
        $campaign->nutritions()->sync($payload['nutrition_ids']);
        $campaign->allergies()->sync($payload['allergy_ids']);

        if ($campaign->module->module_type == 'pharmacy') {
            $campaign->generic()->sync($payload['generic_ids']);
        }
    }

    /**
     * Per-product tax rows, and only when the active tax setup is the product-wise one.
     *
     * `$replace` is the one difference between the two write paths: an update clears the existing
     * rows first, a create has none to clear.
     */
    private function syncAdminTaxes(ItemCampaign $campaign, Request $request, bool $replace): void
    {
        if (! addon_published_status('TaxModule')) {
            return;
        }

        $setup = SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();

        if ($setup?->tax_type != 'product_wise') {
            return;
        }

        if ($replace) {
            $campaign->taxVats()->delete();
        }

        foreach ($request['tax_ids'] ?? [] as $tax_id) {
            Taxable::create([
                'taxable_type' => ItemCampaign::class,
                'taxable_id' => $campaign->id,
                'system_tax_setup_id' => $setup->id,
                'tax_id' => $tax_id,
            ]);
        }
    }

    /**
     * See the same pair in `CampaignService`: the app's own locale always gets a row, other
     * locales only when they posted something, and `default` never does.
     */
    private function adminTranslationRows(Request $request, ItemCampaign $campaign): array
    {
        $data = [];

        foreach ($this->adminTranslationPairs($request, $campaign) as [$key, $field, $value]) {
            $data[] = [
                'translationable_type' => 'App\Models\ItemCampaign',
                'translationable_id' => $campaign->id,
                'locale' => $key,
                'key' => $field,
                'value' => $value,
            ];
        }

        return $data;
    }

    private function adminUpsertTranslations(Request $request, ItemCampaign $campaign): void
    {
        foreach ($this->adminTranslationPairs($request, $campaign) as [$key, $field, $value]) {
            Translation::updateOrInsert([
                'translationable_type' => 'App\Models\ItemCampaign',
                'translationable_id' => $campaign->id,
                'locale' => $key,
                'key' => $field,
            ], ['value' => $value]);
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    private function adminTranslationPairs(Request $request, ItemCampaign $campaign): array
    {
        $pairs = [];
        $default_lang = str_replace('_', '-', app()->getLocale());

        foreach ($request->lang as $index => $key) {
            if ($default_lang == $key && ! ($request->title[$index])) {
                if ($key != 'default') {
                    $pairs[] = [$key, 'title', $campaign->title];
                }
            } elseif ($request->title[$index] && $key != 'default') {
                $pairs[] = [$key, 'title', $request->title[$index]];
            }

            if ($default_lang == $key && ! ($request->description[$index])) {
                if (isset($campaign->description) && $key != 'default') {
                    $pairs[] = [$key, 'description', $campaign->description];
                }
            } elseif ($request->description[$index] && $key != 'default') {
                $pairs[] = [$key, 'description', $request->description[$index]];
            }
        }

        return $pairs;
    }

    /** One campaign or null. */
    public function findCampaign($request)
    {
        return ItemCampaign::find($request->id);
    }
}
