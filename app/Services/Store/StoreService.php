<?php

namespace App\Services\Store;

use App\CentralLogics\Helpers;
use App\Http\Resources\Common\Store\StoreListResource;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\BaseService;
use App\Services\Item\CategoryService;
use App\Services\Item\ItemService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Marketing\AdvertisementService;
use App\Services\Order\OrderTransactionService;
use App\Services\System\DataSettingService;
use App\Traits\Customer\PersonalizationTrait;
use App\Traits\Store\StoreDataTrait;
use App\Traits\Store\StorePayloadTrait;
use App\Traits\System\PrioritySettingsTrait;
use App\Traits\System\TranslationsTrait;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Support\Cache\ApiCache;
use App\Services\System\ModuleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;
use App\Services\System\BusinessSettingService;
use App\Support\Storage\FileStorage;
use Illuminate\Http\Request;
use App\Services\Vendor\VendorSettingsService;
use Modules\Rental\Entities\TripTransaction;
use Illuminate\Support\Facades\Config;
use App\Support\Vendor\StoreContext;

class StoreService extends BaseService
{
    use StorePayloadTrait, PrioritySettingsTrait;
    use PersonalizationTrait;
    use StoreDataTrait;
    use TranslationsTrait;
    /** Seconds cachedWithoutWaiting()'s build lock outlives a crashed holder: its build's time limit. */
    private const BUILD_LOCK_TTL = 300;
    private const AI_LIMIT_SETTING = [
        'image' => 'image_upload_limit_for_ai',
        'section' => 'section_wise_ai_limit',
    ];
    private const AI_USE_COLUMN = [
        'image' => 'image_wise_ai_use_count',
        'section' => 'section_wise_ai_use_count',
    ];
    private const PROVIDER_RELATIONS = ['storage', 'storeConfig:id,store_id,verified_seller'];
    private const OFFER_ITEM_LIMIT = 5;
    private const REORDER_ITEM_LIMIT = 5;
    public function findWithSubscriptionRelations(mixed $storeId, array $relations = []): mixed
    {
        return $this->findWithRelations($storeId, $relations);
    }
    public function countActiveIn(array $storeIds, mixed $moduleId): int
    {
        return Store::active()
            ->whereIn('id', $storeIds)
            ->when($moduleId, fn ($query) => $query->where('module_id', $moduleId))
            ->count();
    }
    /**
     * The signed-in store, reloaded with its untranslated columns for the setup form.
     *
     * The form has to show what is stored rather than what the current locale translates to, hence
     * the re-read. Relations the translate scope does not affect are carried over from the instance
     * the layout already hydrated instead of being queried again.
     */
    public function findForSetupForm(mixed $authStore): Store
    {
        $authStore->loadMissing(['module.storage', 'storage', 'storeConfig']);

        $store = Store::withoutGlobalScope('translate')
            ->without('storeConfig')
            ->with('translations')
            ->findOrFail($authStore->id);

        $store->setRelation('storage', $authStore->storage);
        $store->setRelation('module', $authStore->module);
        $store->setRelation('storeConfig', $authStore->storeConfig);
        $store->setRelation('store_sub', $authStore->store_sub);
        $store->load('schedules');

        return $store;
    }

    /**
     * The store's own trading settings.
     *
     * The delivery-charge columns are only writable when the store self-delivers; otherwise the
     * admin's values stand, which is why each one reads back its current value rather than 0.
     */
    public function updateSetupSettings(Store $store, array $data): Store
    {
        if ($store->module_type == 'rental' && addon_published_status('Rental')) {
            $store->pickup_zone_id = json_encode($data['pickup_zones'] ?? []);
            $store->schedule_order = $data['schedule_order'] ?? 0;
        }

        $store->minimum_order = $data['minimum_order'] ?? 0;
        $store->gst = json_encode(['status' => $data['gst_status'] ?? null, 'code' => $data['gst'] ?? null]);

        if ($store->sub_self_delivery) {
            $store->minimum_shipping_charge = $data['minimum_delivery_charge'] ?? 0;
            $store->per_km_shipping_charge = $data['per_km_delivery_charge'] ?? 0;
            $store->maximum_shipping_charge = $data['maximum_shipping_charge'] ?? 0;
        }

        $store->order_place_to_schedule_interval = $data['order_place_to_schedule_interval'] ?? null;
        $store->delivery_time = $data['minimum_delivery_time'].'-'.$data['maximum_delivery_time'].' '.$data['delivery_time_type'];
        $store->save();

        return $store;
    }

    public function updateMetaData(Store $store, array $data): Store
    {
        if (($data['meta_image_deleted'] ?? null) == 1) {
            Helpers::check_and_delete('store/', $store->meta_image);
            $store->meta_image = null;
        }

        if (! empty($data['meta_image_file'])) {
            $store->meta_image = Helpers::update('store/', $store->meta_image, 'png', $data['meta_image_file']);
        }

        $store->meta_title = $data['meta_title'] ?? null;
        $store->meta_description = $data['meta_description'] ?? null;
        $store->meta_data = Helpers::formatMetaData($data['all'] ?? [], $store->meta_data);
        $store->save();

        return $store;
    }

    /**
     * The admin store SEO tab.
     *
     * Separate from `updateMetaData()` above, which the vendor-side setup screen uses with an
     * already-flattened data array; this one takes the request because the rental branch validates
     * against it.
     *
     * There is no format argument: `FileStorage::upload()` derives the extension from the uploaded
     * file and converts jpg/png to webp regardless of the caller, so the `$metaFormat` this screen
     * used to compute was discarded by the storage layer (defect D-91).
     */
    public function saveAdminMetaData(Store $store, Request $request): Store
    {
        if ($request->has('meta_image_deleted') && $request->meta_image_deleted == 1) {
            FileStorage::delete('store/', $store->meta_image);
            $store->meta_image = null;
        }

        $store->meta_image = $request->has('meta_image')
            ? FileStorage::update('store/', $store->meta_image, $request->file('meta_image'))
            : $store->meta_image;

        $store->meta_title = $request->meta_title;
        $store->meta_description = $request->meta_description;
        $store->meta_data = Helpers::formatMetaData($request->all(), $store->meta_data);
        $store->save();

        return $store;
    }

    /**
     * The stores the admin reel filter offers.
     *
     * Deliberately without the storage relation -- callers that render a logo add it. The filter
     * list does not, and eager-loading storage across every store was most of what made that page
     * exhaust the memory limit.
     */
    public function reelFilterOptionQuery(bool $multiModule = false): mixed
    {
        return Store::withoutGlobalScopes()
            ->where('status', 1)
            ->with(['translations' => function ($query) {
                return $query->where('locale', app()->getLocale());
            }])
            ->when($multiModule, fn ($query) => $query->where('module_id', config('module.current_module_id')))
            ->latest();
    }

    /** The single store whose logo and name the reel form previews. */
    public function reelPreviewStore(mixed $storeId): ?Store
    {
        if (! $storeId) {
            return null;
        }

        return Store::withoutGlobalScopes()->with('storage')->find($storeId, ['id', 'name', 'logo']);
    }

    /** The store a reel is being attached to, with its translations and logo. */
    public function reelResolveStore(mixed $storeId, bool $multiModule = false): ?Store
    {
        return Store::withoutGlobalScopes()
            ->with(['translations' => function ($query) {
                return $query->where('locale', app()->getLocale());
            }, 'storage'])
            ->where('id', $storeId)
            ->when($multiModule, fn ($query) => $query->where('module_id', config('module.current_module_id')))
            ->first();
    }

    /**
     * What this module calls a store: "Restaurant", "Provider" or "Store".
     *
     * Moved here from `Helpers::getStoreLabelByModuleType()`, which now delegates. The module type
     * is taken from the argument, then the request's current module, then the signed-in store.
     */
    public function labelByModuleType(?string $moduleType = null, bool $lowercase = false): string
    {
        $resolved = $moduleType
            ?? config('module.current_module_type')
            ?? Helpers::get_store_data()?->module_type
            ?? Helpers::get_store_data()?->module?->module_type;

        $label = match ($resolved) {
            'food' => translate('messages.Restaurant'),
            'rental' => translate('messages.Provider'),
            'service' => translate('messages.Provider'),
            default => translate('messages.Store'),
        };

        return $lowercase ? strtolower($label) : ucfirst($label);
    }

    /** The names a store export prints for the ids it was filtered by; null means "all". */
    public function exportFilterLabels(mixed $zoneId, mixed $moduleId): array
    {
        return [
            'zone' => is_numeric($zoneId) ? Helpers::get_zones_name($zoneId) : null,
            'module' => $moduleId ? Helpers::get_module_name($moduleId) : null,
        ];
    }

    /** One column on the store row, for the settings screen's toggles. */
    public function setFlag(Store $store, string $column, mixed $value): Store
    {
        $store[$column] = $value;
        $store->save();

        return $store;
    }

    public function findWithOpenState(mixed $storeId, mixed $longitude, mixed $latitude): mixed
    {
        return Store::withOpen($longitude ?? 0, $latitude ?? 0)->find($storeId);
    }
    /**
     * Stores offered in a picker — an employee's assignment, a report's store filter — by id, with
     * their translated names (multi-store plan). Unscoped: the caller passes the ids it may reach.
     */
    /**
     * Stores to offer in a picker, by id.
     *
     * `$approvedOnly` is for the report filters: a store the admin has not approved has never
     * traded, so listing it only offers an empty report (multi-store plan, Part 1 A4). Employee
     * assignment keeps the full list — a store can be staffed before it opens.
     */
    public function getAssignableStores(array $storeIds, bool $approvedOnly = false): EloquentCollection
    {
        return Store::withoutGlobalScopes()->with('translations')->whereIn('id', $storeIds)
            ->when($approvedOnly, fn ($query) => $query->where('approval_status', Store::APPROVAL_APPROVED))
            ->orderBy('id')->get(['id', 'name']);
    }

    public function findWithRelations(mixed $storeId, array $relations = [], bool $withoutTranslate = false): mixed
    {
        return Store::when($withoutTranslate, fn ($query) => $query->withoutGlobalScope('translate'))
            ->where('id', $storeId)
            ->with($relations)
            ->first();
    }
    public function getBannerStores(array $ids, mixed $moduleId): mixed
    {
        return Store::active()
            ->withStorage()
            ->when($moduleId, fn ($query) => $query->whereHas('zone.modules', fn ($z) => $z->where('modules.id', $moduleId)))
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
    }
    public function findModuleId(mixed $storeId): ?int
    {
        return $this->byConditions(['id' => $storeId])->value('module_id');
    }
    public function findModuleTypeOnly(mixed $storeId): mixed
    {
        return $this->findModuleType($storeId);
    }
    public function getCartStores(array $storeIds, mixed $longitude, mixed $latitude): mixed
    {
        return Store::withStorage()
            ->WithOpenWithDeliveryTime($longitude, $latitude)
            ->with('module:id,module_type')
            ->whereIn('id', $storeIds)
            ->get()
            ->keyBy('id');
    }
    public function findIdBySlug(mixed $slug): mixed
    {
        return $this->byConditions(['slug' => $slug])->value('id');
    }
    public function getCouponCandidates(array $candidateIds, array $filters = []): mixed
    {
        return Store::active()
            ->withStorage()
            ->with('storeConfig:id,store_id,verified_seller')
            ->whereIn('id', $candidateIds)
            ->when($filters['store_id'] ?? null, fn ($q, $storeId) => $q->where('id', $storeId))
            ->when(
                ($filters['module_id'] ?? null) && ! ($filters['all_zone_service'] ?? false),
                fn ($q) => $q->whereIn('zone_id', $filters['zone_ids'] ?? [])
            )
            ->select('id', 'name', 'status', 'zone_id')
            ->get()
            ->keyBy('id');
    }
    public function existsInZones(mixed $storeId, array $zoneIds): bool
    {
        return Store::whereIn('zone_id', $zoneIds)->where('id', $storeId)->exists();
    }

    /**
     * An active store the caller can actually reach, addressed by id OR slug.
     *
     * Both spellings are accepted because every customer-facing store identifier on this API is:
     * a client holding a slug from a share link must not have to resolve it to an id first. The
     * zone and module narrowing is what makes "reach" true rather than merely "exists" -- a store
     * in another zone is not found rather than forbidden, since it does not serve this customer
     * at all.
     */
    public function findActiveInZones(mixed $identifier, array $zoneIds, mixed $moduleId = null): ?Store
    {
        if ($identifier === null || $identifier === '' || empty($zoneIds)) {
            return null;
        }

        return Store::active()
            ->whereIn('zone_id', $zoneIds)
            ->when($moduleId, fn ($query) => $query->where('module_id', $moduleId))
            ->where(fn ($query) => $query->where('id', $identifier)->orWhere('slug', $identifier))
            ->first();
    }
    public function findModuleTypeBasic(mixed $storeId): mixed
    {
        return $this->findModuleType($storeId);
    }
    public function find(mixed $id): mixed
    {
        return $this->findWithRelations($id);
    }
    public function findModuleType(mixed $id): mixed
    {
        return app(ModuleService::class)->findForStore($id)?->module_type;
    }
    public function getMetricsByModule(array $moduleIds): array
    {
        return Store::query()
            ->leftJoin('vendors', 'vendors.id', '=', 'stores.vendor_id')
            ->whereIn('stores.module_id', $moduleIds)
            ->groupBy('stores.module_id')
            ->selectRaw('stores.module_id AS module_id, COUNT(*) AS store_count, '
                .'SUM(CASE WHEN stores.status = 1 THEN 1 ELSE 0 END) AS active_store_count, '
                .'COUNT(DISTINCT CASE WHEN vendors.status = 1 THEN vendors.id END) AS vendor_count')
            ->toBase()->get()
            ->mapWithKeys(fn ($row) => [$row->module_id => [
                'stores' => (int) $row->store_count,
                'active_stores' => (int) $row->active_store_count,
                'vendors' => (int) $row->vendor_count,
            ]])->all();
    }
    public function updateProfile(Store $store, array $data): Store
    {
        return DB::transaction(function () use ($store, $data) {
            $store->name = $data['name'];
            $store->address = $data['address'];
            $store->phone = $data['phone'];
            $store->meta_title = $data['meta_title'];
            $store->meta_description = $data['meta_description'];
            $store->meta_data = $data['meta_data'];
            $this->applyStoreMedia($store, $data);
            $store->save();

            $this->syncStoreTranslations($store, $data['translations'] ?? []);
            $this->syncVendorUserInfo($store);

            return $store;
        });
    }
    public function updateBusinessSetup(Store $store, array $data): Store
    {
        return DB::transaction(function () use ($store, $data) {
            foreach ($data['store'] as $column => $value) {
                $store->{$column} = $value;
            }
            $this->applyStoreMedia($store, $data);
            $store->save();

            app(StoreConfigService::class)->ensureForStore($store->id);
            $this->syncStoreTranslations($store, $data['translations'] ?? [], false);

            return $store;
        });
    }
    public function updateOperationSetup(Store $store, array $data): Store
    {
        return DB::transaction(function () use ($store, $data) {
            foreach ($data['store'] as $column => $value) {
                $store->{$column} = $value;
            }
            $store->save();

            $config = app(StoreConfigService::class)->findOrNewForStore($store->id);
            foreach ($data['config'] as $column => $value) {
                $config->{$column} = $value;
            }
            $config->minimum_stock_for_warning = $data['config']['minimum_stock_for_warning']
                ?? ($config->minimum_stock_for_warning ?? 0);
            $config->show_low_stock_count = $data['config']['show_low_stock_count']
                ?? ($config->show_low_stock_count ?? 1);
            $config->save();

            return $store;
        });
    }
    public function getVisitAgainList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $query = Store::withOpen($filters['longitude'] ?? 0, $filters['latitude'] ?? 0)
            ->whereHas('orders', fn ($order) => $order->where('user_id', $filters['user_id'] ?? null)->where('is_guest', 0))
            ->where('module_id', $filters['module_id'] ?? null)
            ->whereIn('zone_id', json_decode((string) ($filters['zone_id'] ?? ''), true) ?: [])
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1), 'reviews as approved_reviews_count' => fn ($review) => $review->where('reviews.status', 1)])
            ->with([
                'storage',
                'storeConfig',
                'discount',
                'module:id,module_type',
                'itemsForReorder' => fn ($item) => $item->with(['unit', 'storage', 'storeCategory.storage']),
            ])
            ->Active();

        $paginator = $this->applyStorePersonalization($query, $filters['user_id'] ?? null)
            ->orderBy('open', 'desc')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        foreach ($paginator->getCollection() as $store) {
            $store->setRelation('reorder_items', $store->itemsForReorder->take(self::REORDER_ITEM_LIMIT)->values());
            $store->unsetRelation('itemsForReorder');
        }

        return $paginator;
    }
    public function buildVisitAgainRows(mixed $stores, mixed $zoneId = null): array
    {
        $stores = collect($stores)->values();

        if ($stores->isEmpty()) {
            return [];
        }

        $storeIds = $stores->pluck('id')->map(fn ($id) => (int) $id)->filter()->all();
        $offers = $this->offersByStore($storeIds);
        $categories = $this->topCategories($storeIds, 5);
        $advertised = $this->advertisedStoreIds($zoneId, $storeIds);
        $this->loadListRelations($stores);

        return $stores->map(function ($store) use ($advertised, $offers, $categories) {
            $rating = $this->calculateRating($store->rating ?: [0, 0, 0, 0, 0]);

            return array_merge(
                (new StoreListResource($store))->withOptions([
                    'advertised_store_ids' => $advertised,
                    'offers' => $offers[(int) $store->id] ?? [],
                    'category_data' => $categories[(int) $store->id] ?? [],
                ])->render(),
                [
                    'avg_rating' => (float) $rating['rating'],
                    'rating_count' => $store->module?->module_type === 'service'
                        ? (int) $rating['total']
                        : (int) ($store->approved_reviews_count ?? 0),
                    'positive_rating' => $rating['positive_rating'],
                    'items' => $this->reorderItemRows($store),
                ]
            );
        })->all();
    }
    public function getOfferList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $moduleId = $filters['module_id'] ?? null;
        $zones = $filters['zone_ids'] ?? [];
        $longitude = (float) ($filters['longitude'] ?? 0);
        $latitude = (float) ($filters['latitude'] ?? 0);
        $filter = $filters['filter'] ?? [];

        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';
        if ($search !== '' && empty($filter['search'])) {
            $filter['search'] = $search;
        }

        $query = Store::withStorage()->WithOpenWithDeliveryTime($longitude, $latitude)
            ->Active()
            ->withCount('reviews')
            ->withRatingAvg('avg_r')
            ->when(is_numeric($moduleId), fn ($qq) => $qq->where('module_id', $moduleId))
            ->when(! empty($zones), fn ($qq) => $qq->whereIn('zone_id', $zones))
            ->where(fn ($qq) => $qq->whereHas('items', fn ($items) => $items->active())->orWhereHas('pharmacyStoreItems', fn ($listing) => $listing->where('status', 1)))
            ->with(['items' => function ($qq) {
                $qq->active()->withStorage()
                    ->orderByDesc('discount')->orderByDesc('id');
            }])
            ->whereHas('discount', function ($q) {
                $q->validate();
            });

        if ($filter) {
            $query = $query->applyStoreFilter($filter);
        }

        $paginator = $query->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        // StoreListResource reads schedules, storeConfig, discount and the happy-hour window per
        // row; without this the page lazy loads them one store at a time.
        $stores = collect($this->loadListRelations($paginator->items()));

        // Through renderList(), not a resource per store: the offers, top categories, BOGO,
        // bundles and coupons are all `store_id IN (...)` lookups meant for the whole page, and
        // building the cards one at a time ran every one of them per store. Only `top_items`
        // genuinely differs per card, so that goes in `per_store`.
        $perStore = $stores->mapWithKeys(fn ($store) => [
            (int) $store->id => $this->topItemOptions($store),
        ])->all();

        return $paginator->setCollection(
            collect(StoreListResource::renderList($stores, ['per_store' => $perStore]))->values()
        );
    }
    public function searchSuggestList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $zones = json_decode((string) ($filters['zone_id'] ?? ''), true) ?: [];
        $module = $filters['module'] ?? null;
        $priceInput = $filters['price'] ?? [];
        $hasPrice = ($priceInput['min_price'] ?? null) || ($priceInput['max_price'] ?? null) || ($priceInput['price'] ?? null);
        $scopeInput = new Fluent($filters['scope_input'] ?? []);

        $paginator = Store::withOpen((float) ($filters['longitude'] ?? 0), (float) ($filters['latitude'] ?? 0))
            ->withStorage()->with(['module.storage'])->weekday()
            ->search(keywords: $filters['name'] ?? '', relations: [
                'translations' => 'value',
                'items.nutritions' => 'nutrition',
                'items.allergies' => 'allergy',
                'items.generic' => 'generic_name',
                'items.ecommerce_item_details.brand' => 'name',
                'items.pharmacy_item_details.common_condition' => 'name',
                'pharmacyStoreItems.item' => 'name',
                'pharmacyStoreItems.item.generic' => 'generic_name',
                'pharmacyStoreItems.item.pharmacy_item_details.common_condition' => 'name',
            ])
            ->when($module, function ($query) use ($zones, $module) {
                $query->whereHas('zone.modules', fn ($q) => $q->where('modules.id', $module['id']))->module($module['id']);
                if (! $module['all_zone_service']) {
                    $query->whereIn('zone_id', $zones);
                }
            })
            ->when(! $module, fn ($query) => $query->whereIn('zone_id', $zones))
            ->active()
            ->when($hasPrice, function ($query) use ($scopeInput, $priceInput) {
                $query->where(function ($q) use ($scopeInput, $priceInput) {
                    $q->whereHas('items', fn ($i) => $i->applyPriceRange($scopeInput));
                    if (addon_published_status('Service')) {
                        $q->orWhereHas('services', fn ($s) => $s->applyPriceRange(
                            $priceInput['min_price'] ?? null,
                            $priceInput['max_price'] ?? null,
                            $priceInput['price'] ?? null
                        ));
                    }
                });
            })
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        return $paginator->setCollection(
            $paginator->getCollection()->map(fn ($store) => [
                'id' => $store->id,
                'name' => $store->name,
                'logo' => $store->logo,
                'logo_full_url' => $store->logo_full_url,
                'module_id' => $store->module_id,
                'open' => (int) ($store->open ?? 0),
                'distance' => isset($store->distance) ? (float) $store->distance : null,
                'distance_km' => isset($store->distance) ? round(((float) $store->distance) / 1000, 2) : null,
                'module' => $store->module ? [
                    'id' => $store->module->id,
                    'name' => $store->module->module_name,
                    'image' => $store->module->icon_full_url,
                    'type' => $store->module->module_type,
                ] : null,
            ])
        );
    }
    public function advertisedIdsFor(mixed $stores, mixed $zoneId = null): array
    {
        $ids = collect($stores)
            ->filter(fn ($store) => $store instanceof Store)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $this->advertisedStoreIds($zoneId, $ids);
    }

    public function loadListRelations(mixed $stores): mixed
    {
        $collection = collect($stores)->filter(fn ($store) => $store instanceof Store);

        if ($collection->isNotEmpty()) {
            (new EloquentCollection($collection->all()))
                // happyHourEnrollments.happyHour so StoreListResource can report the window
                // without asking per row -- that would be one query per store on every listing
                // in the app. Batched here it is one more query for the whole page.
                ->loadMissing(['storage', 'schedules', 'storeConfig', 'discount', 'module.storage',
                    'happyHourEnrollments.happyHour.dates']);
        }

        return $stores;
    }
    public function buildRowsWithTopItems(mixed $stores, mixed $zoneId = null): array
    {
        $stores = collect($stores)->values();

        if ($stores->isEmpty()) {
            return [];
        }

        $storeIds = $stores->pluck('id')->map(fn ($id) => (int) $id)->filter()->all();
        $topItems = $this->topItemRows($storeIds, 5);
        $offers = $this->offersByStore($storeIds);
        $categories = $this->topCategories($storeIds, 5);
        $advertised = $this->advertisedStoreIds($zoneId, $storeIds);
        $this->loadListRelations($stores);

        return $stores->map(fn ($store) => (new StoreListResource($store))->withOptions([
            'advertised_store_ids' => $advertised,
            'with_items' => true,
            'top_items' => $topItems[(int) $store->id] ?? [],
            'offers' => $offers[(int) $store->id] ?? [],
            'category_data' => $categories[(int) $store->id] ?? [],
        ])->render())->all();
    }
    public function loadDetailRelations(mixed $store): mixed
    {
        if ($store instanceof Store) {
            $store->loadMissing(['storage', 'schedules', 'storeConfig', 'discount', 'module.storage', 'store_sub', 'activeCoupons']);
        }

        return $store;
    }
    public function getList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->buildAllStoresQuery(
            $filters['zone_id'] ?? null, $filters['filter_data'] ?? 'all', $filters['type'] ?? 'all',
            $filters['store_type'] ?? 'all', $this->pageSize($paginate), $this->pageNumber($paginate),
            $filters['featured'] ?? null, $filters['longitude'] ?? null, $filters['latitude'] ?? null,
            $filters['filter'] ?? '', $filters['rating_count'] ?? null, $filters['store_filter'] ?? [],
            $filters['user_id'] ?? null, $filters['module_id'] ?? null
        ), $paginate);
    }
    public function getLatestList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->withMainCategories(
            $this->buildLatestQuery(...$this->commonListArgs($filters, $paginate, [$filters['user_id'] ?? null]))
        ), $paginate);
    }
    public function getDistanceWiseList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->storeListPayload($filters, $paginate, [
            'with_count' => ['items', 'campaigns', 'reviews'],
            'scope' => fn ($query) => $query->when($filters['name'] ?? null, function ($q) use ($filters) {
                $keywords = explode(' ', $filters['name']);
                $q->where(function ($q) use ($keywords) {
                    foreach ($keywords as $keyword) {
                        $q->orWhere('name', 'like', "%{$keyword}%");
                    }

                    return $q->applyRelationShipSearch(relationships: ['translations' => 'value'], searchParameter: $keywords);
                });
            }),
            'order' => fn ($query) => $query->orderBy('distance'),
        ]), $paginate);
    }
    public function getPopularList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator(
            $this->buildPopularQuery(...$this->commonListArgs($filters, $paginate, [$filters['user_id'] ?? null])),
            $paginate
        );
    }
    public function getDiscountedList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->buildDiscountedQuery(...$this->commonListArgs($filters, $paginate, [
            $filters['filter'] ?? '', $filters['rating_count'] ?? null, $filters['store_filter'] ?? [],
            $filters['user_id'] ?? null,
        ])), $paginate);
    }
    public function getTopRatedList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->storeListPayload($filters, $paginate, [
            'with_count' => ['items', 'campaigns'],
            'scope' => fn ($query) => $query->whereNotNull('rating')->whereRaw('LENGTH(rating) > 0'),
            'personalise' => true,
        ]), $paginate);
    }
    public function getRecommendedList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->withMainCategories(
            $this->buildRecommendedQuery(...$this->commonListArgs($filters, $paginate, [$filters['user_id'] ?? null]))
        ), $paginate);
    }
    public function searchList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->buildSearchQuery(
            $filters['name'] ?? null, $filters['zone_id'] ?? null, $filters['category_id'] ?? null,
            $this->pageSize($paginate), $this->pageNumber($paginate), $filters['type'] ?? 'all',
            $filters['longitude'] ?? null, $filters['latitude'] ?? null, $filters['filter'] ?? '',
            $filters['rating_count'] ?? null, $filters['category_ids'] ?? null, $filters['store_filter'] ?? [],
            $filters['user_id'] ?? null, new Fluent($filters['scope_input'] ?? []),
            ['sort_by' => $filters['sort_by'] ?? 'default', 'filter_by' => $filters['filter_by'] ?? []]
        ), $paginate);
    }
    public function findDetail(mixed $identifier, mixed $longitude = null, mixed $latitude = null): mixed
    {
        return $this->fetchStoreDetail($identifier, $longitude, $latitude);
    }
    public function getVerifiedList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->storeListPayload($filters, $paginate, [
            'with_count' => ['items', 'campaigns', 'reviews'],
            'scope' => fn ($query) => $query->whereHas('storeConfig', fn ($q) => $q->where('verified_seller', 1))->where('active', 1),
            'order' => fn ($query) => $query->orderBy('name'),
            'attach_categories' => true,
        ]), $paginate);
    }
    /**
     * The other stores one vendor runs, for the storefront's "More from same Vendor" panel.
     *
     * Scoped exactly like any other customer listing -- the module in play, the zones the
     * customer can be served from, open/closed and distance -- with two additions: the vendor,
     * and `approved()`. Approval matters here and nowhere else in this file because every other
     * listing reaches stores through a zone and a module, and a store waiting on the admin has
     * never been attached to either; this one reaches them through their OWNER, which is a door
     * a pending store can walk through.
     *
     * The store the customer is already looking at is left in. It is one of the vendor's stores
     * and the panel marks it as the current one; filtering it out would make the count on the
     * heading disagree with the list under it.
     */
    public function getVendorStoreList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->storeListPayload($filters, $paginate, [
            'with_count' => ['items', 'campaigns', 'reviews'],
            'scope' => fn ($query) => $query
                ->where('vendor_id', $filters['vendor_id'] ?? 0)
                ->approved(),
            'order' => fn ($query) => $query->orderByDesc('open')->orderBy('distance'),
            'attach_categories' => true,
        ]), $paginate);
    }
    public function getTopOfferNearMeList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->buildTopOfferQuery(
            zone_id: $filters['zone_id'] ?? null, limit: $this->pageSize($paginate),
            offset: $this->pageNumber($paginate), type: $filters['type'] ?? 'all',
            longitude: $filters['longitude'] ?? null, latitude: $filters['latitude'] ?? null,
            name: $filters['name'] ?? null, sort: $filters['sort_by'] ?? null,
            halal: $filters['halal'] ?? null, user_id: $filters['user_id'] ?? null
        ), $paginate);
    }
    public function getQuickDeliveryList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->buildQuickDeliveryQuery(...$this->commonListArgs($filters, $paginate, [
            $filters['is_ad'] ?? null, $filters['store_filter'] ?? [], $filters['with_items'] ?? null,
            $filters['user_id'] ?? null,
        ])), $paginate);
    }
    public function getExclusiveDealsList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->buildExclusiveDealsQuery(
            $filters['zone_id'] ?? null, $filters['module_id'] ?? null,
            $filters['longitude'] ?? null, $filters['latitude'] ?? null,
            $this->pageSize($paginate), $this->pageNumber($paginate),
            $filters['store_filter'] ?? [], $filters['user_id'] ?? null
        ), $paginate);
    }
    public function findUnscopedWithModule(mixed $storeId): mixed
    {
        return $this->unscopedQuery()->with('module:id,module_type')->find($storeId);
    }
    public function isServiceModuleStore(mixed $identifier): mixed
    {
        $store = $this->unscopedQuery()
            ->with('module:id,module_type')
            ->where(fn ($q) => is_numeric($identifier) ? $q->where('id', $identifier) : $q->where('slug', $identifier))
            ->first();

        return $store && $store->module?->module_type === 'service' ? $store->module : null;
    }
    public function recordVisit(mixed $storeId, mixed $userId): void
    {
        if (! $userId) {
            return;
        }

        Helpers::visitor_log(model: 'store', user_id: $userId, visitor_log_id: $storeId, order_count: false);
        $this->recordStoreAction($userId, $storeId, 'store_view');
    }
    public function getDetailExtras(Store $store): array
    {
        $storeId = $store->id;

        if ($store->module_type === 'pharmacy') {
            $pharmacyStoreItemService = app(PharmacyStoreItemService::class);
            $categoryIds = $pharmacyStoreItemService->storeMainCategoryIds($storeId);

            return [
                'category_ids' => $categoryIds,
                'category_details' => app(CategoryService::class)->getByIdsWithStorage($categoryIds),
                'price_range' => $pharmacyStoreItemService->storePriceRange($storeId),
                'store_categories' => Helpers::storeCategoryStatus()
                    ? app(StoreCategoryService::class)->getActiveForStore($storeId)
                    : [],
            ];
        }

        $categoryIds = array_map('intval', DB::table('items')
            ->join('categories', 'items.category_id', '=', 'categories.id')
            ->selectRaw('categories.position as positions, IF((categories.position = "0"), categories.id, categories.parent_id) as categories')
            ->where('items.store_id', $storeId)
            ->where('categories.status', 1)
            ->groupBy('categories', 'positions')
            ->get()
            ->pluck('categories')
            ->toArray());

        return [
            'category_ids' => $categoryIds,
            'category_details' => app(CategoryService::class)->getByIdsWithStorage($categoryIds),
            'price_range' => app(ItemService::class)->getPriceRangeForStore($storeId),
            'store_categories' => Helpers::storeCategoryStatus()
                ? app(StoreCategoryService::class)->getActiveForStore($storeId)
                : [],
        ];
    }
    public function earningSummary($vendorId): array
    {
        return app(OrderTransactionService::class)->earningSummaryForVendor($vendorId);
    }
    /**
     * One row per store — a vendor can own several now (multi-store plan). With $moduleId only
     * that module's stores are written. Email is the owner's (bulk import matches owners on it);
     * Phone is the store's own, which is unique per store.
     */
    public function getExportData($vendors, ?int $moduleId = null): array
    {
        $rows = [];

        foreach ($vendors as $vendor) {
            foreach ($vendor->stores as $store) {
                if ($moduleId !== null && (int) $store->module_id !== $moduleId) {
                    continue;
                }

                // Column for column what `VendorController::bulk_import_data()` reads, spelling
                // and case included, so an exported sheet can be edited and imported back. It
                // used to answer 21 columns of its own naming -- ProviderName for storeName,
                // ZoneId for zone_id, PickupTime for DeliveryTime -- and left out the four
                // charge fields the import requires (Part 1 D5).
                $rows[] = [
                    'id' => $store->id,
                    'ownerId' => $vendor->id,
                    'ownerFirstName' => $vendor->f_name,
                    'ownerLastName' => $vendor->l_name,
                    'storeName' => $store->name,
                    'phone' => $store->phone,
                    'email' => $vendor->email,
                    'logo' => $store->logo,
                    'CoverPhoto' => $store->cover_photo,
                    'latitude' => $store->latitude,
                    'longitude' => $store->longitude,
                    'Address' => $store->address ?? null,
                    'zone_id' => $store->zone_id,
                    'module_id' => $store->module_id,
                    'Comission' => $store->comission ?? 0,
                    'DeliveryTime' => $store->delivery_time ?? '20-30',
                    'MinimumOrderAmount' => $store->minimum_order ?? 0,
                    'MinimumDeliveryFee' => $store->minimum_shipping_charge ?? 0,
                    'MaximumDeliveryFee' => $store->maximum_shipping_charge ?? 0,
                    'PerKmDeliveryFee' => $store->per_km_shipping_charge ?? 0,
                    'ScheduleOrder' => $store->schedule_order == 1 ? 'yes' : 'no',
                    'Status' => $store->status == 1 ? 'active' : 'inactive',
                    'SelfDeliverySystem' => $store->self_delivery_system == 1 ? 'active' : 'inactive',
                    'Veg' => $store->veg == 1 ? 'yes' : 'no',
                    'NonVeg' => $store->non_veg == 1 ? 'yes' : 'no',
                    'FreeDelivery' => $store->free_delivery == 1 ? 'yes' : 'no',
                    'TakeAway' => $store->take_away == 1 ? 'yes' : 'no',
                    'Delivery' => $store->delivery == 1 ? 'yes' : 'no',
                    'ReviewsSection' => $store->reviews_section == 1 ? 'active' : 'inactive',
                    'PosSystem' => $store->pos_system == 1 ? 'active' : 'inactive',
                    'storeOpen' => $store->active == 1 ? 'yes' : 'no',
                    'FeaturedStore' => $store->featured == 1 ? 'yes' : 'no',
                ];
            }
        }

        return $rows;
    }
    public function createFromVendorRegistration(Vendor $vendor, array $data, array $translations): Store
    {
        $store = new Store;
        $store->name = $translations[0]['value'];
        $store->phone = $data['phone'];
        $store->email = $data['email'];
        $store->logo = FileStorage::upload('store/', $data['logo']);
        $store->cover_photo = FileStorage::upload('store/cover/', $data['cover_photo'] ?? null);
        $store->address = $translations[1]['value'] ?? null;
        $store->latitude = $data['latitude'];
        $store->longitude = $data['longitude'];
        $store->vendor_id = $vendor->id;
        $store->zone_id = $data['zone_id'];
        $store->tin = $data['tin'] ?? null;
        $store->tin_expire_date = ($data['tin_expire_date'] ?? null) == 'null' ? null : ($data['tin_expire_date'] ?? null);
        $store->tin_certificate_image = FileStorage::upload('store/', $data['tin_certificate_image'] ?? null);
        $store->delivery_time = $data['minimum_delivery_time'].'-'.$data['maximum_delivery_time'].' '.$data['delivery_time_type'];
        $store->module_id = $data['module_id'];
        $store->status = 0;
        $store->approval_status = Store::APPROVAL_PENDING;
        $store->store_business_model = 'none';
        $store->pickup_zone_id = $data['pickup_zone_id'] ?? json_encode([]);
        $store->save();

        if (config('module.'.$store->module->module_type)['always_open']) {
            $this->createSchedule($store->id);
        }

        $this->insertTranslations($store, $translations);
        app(VendorSettingsService::class)->applyToStore($store);

        return $store;
    }
    /**
     * A store the admin creates for an existing vendor — from Store Management (the panel's
     * current module) or from the vendor's page (a chosen module). It needs no review
     * (decision #7). Its email and phone are the store's own; the vendor's sign-in is untouched.
     * Translations are read off the request, as the shared translation helper expects.
     */
    public function createByAdmin(Vendor $vendor, int $moduleId, Request $request): Store
    {
        $default = array_search('default', $request->lang ?? ['default']);

        $store = new Store;
        $store->name = $request->name[$default];
        $store->phone = $request->phone;
        $store->email = $request->email;
        $store->logo = Helpers::upload('store/', 'png', $request->file('logo'));
        $store->cover_photo = Helpers::upload('store/cover/', 'png', $request->file('cover_photo'));
        $store->address = $request->address[$default];
        $store->latitude = $request->latitude;
        $store->longitude = $request->longitude;
        $store->vendor_id = $vendor->id;
        $store->zone_id = $request->zone_id;
        $store->tin = $request->tin;
        $store->tin_expire_date = $request->tin_expire_date;
        $extension = $request->has('tin_certificate_image') ? $request->file('tin_certificate_image')->getClientOriginalExtension() : 'png';
        $store->tin_certificate_image = Helpers::upload('store/', $extension, $request->file('tin_certificate_image'));
        $store->delivery_time = $request->minimum_delivery_time.'-'.$request->maximum_delivery_time.' '.$request->delivery_time_type;
        $store->module_id = $moduleId;
        $this->fillPickupZones($store, $request);
        app(StoreApprovalService::class)->markCreatedByAdmin($store);
        // Add Store does not pass through `approve`, so the same rule applies here.
        $store->setRelation('vendor', $vendor);
        app(StoreApprovalService::class)->holdIfVendorOff($store);
        $store->save();

        if (config('module.'.$store->module->module_type.'.always_open', false)) {
            $this->createSchedule($store->id);
        }

        Helpers::add_or_update_translations(request: $request, key_data: 'name', name_field: 'name', model_name: 'Store', data_id: $store->id, data_value: $store->name);
        Helpers::add_or_update_translations(request: $request, key_data: 'address', name_field: 'address', model_name: 'Store', data_id: $store->id, data_value: $store->address);

        // The vendor's switches, common hours and notification choices (Phase 3).
        app(VendorSettingsService::class)->applyToStore($store);

        return $store;
    }
    /**
     * A store the vendor adds from the Business level: it waits for the admin's approval
     * (multi-store plan, decision #3) and takes the vendor's settings and hours like any other.
     * Its plan is chosen in the next step.
     */
    /**
     * The store the vendor filled in, created at the moment they commit to a business model.
     *
     * $uploaded carries files already on disk, stored when the form was submitted and held with
     * the rest of the draft until the plan step. Passing them skips the upload here: the files
     * cannot be carried through a session, so they go to disk a step early and only their names
     * travel (multi-store plan, decision #12).
     */
    public function createByVendor(Vendor $vendor, Request $request, array $uploaded = []): Store
    {
        $default = array_search('default', $request->lang ?? ['default']);

        $store = new Store;
        $store->vendor_id = $vendor->id;
        $store->module_id = $request->module_id;
        $store->store_business_model = 'none';
        $this->fillFromVendorForm($store, $request, $default);
        $this->fillPickupZones($store, $request);

        foreach (['logo', 'cover_photo', 'tin_certificate_image'] as $field) {
            if (! empty($uploaded[$field])) {
                $store->{$field} = $uploaded[$field];
            }
        }

        app(StoreApprovalService::class)->markCreatedByVendor($store);
        $store->save();

        if (config('module.'.$store->module->module_type.'.always_open', false)) {
            $this->createSchedule($store->id);
        }

        Helpers::add_or_update_translations(request: $request, key_data: 'name', name_field: 'name', model_name: 'Store', data_id: $store->id, data_value: $store->name);
        Helpers::add_or_update_translations(request: $request, key_data: 'address', name_field: 'address', model_name: 'Store', data_id: $store->id, data_value: $store->address);
        app(VendorSettingsService::class)->applyToStore($store);

        return $store;
    }

    /**
     * The vendor deleting one of their stores. Refused (message returned) while it has running
     * orders; unused plan time goes back to the wallet first (decision #16).
     */
    public function deleteByVendor(Store $store): ?string
    {
        if (\App\Models\Order::withoutGlobalScopes()->withoutRepeatContainer()->where('store_id', $store->id)
            ->whereIn('order_status', ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'])->exists()) {
            return translate('messages.You can not delete this store Please complete the ongoing and accepted orders');
        }

        app(\App\Services\Payment\StoreSubscriptionService::class)->refundOnRemoval($store);

        Helpers::check_and_delete('store/', $store->logo);
        Helpers::check_and_delete('store/cover/', $store->cover_photo);
        $store->discount()?->delete();
        $store->schedules()?->delete();
        $store->storeConfig()?->delete();
        $store->translations()?->delete();
        $store->delete();

        return null;
    }

    /** The vendor's edit of their store. A denied store goes back for review (decision #5). */
    public function updateByVendor(Store $store, Request $request): Store
    {
        $default = array_search('default', $request->lang ?? ['default']);

        $this->fillFromVendorForm($store, $request, $default);
        $this->fillPickupZones($store, $request);
        $store->save();

        Helpers::add_or_update_translations(request: $request, key_data: 'name', name_field: 'name', model_name: 'Store', data_id: $store->id, data_value: $store->name);
        Helpers::add_or_update_translations(request: $request, key_data: 'address', name_field: 'address', model_name: 'Store', data_id: $store->id, data_value: $store->address);

        if ($store->isDenied()) {
            app(StoreApprovalService::class)->resubmit($store);
        }

        return $store;
    }

    /**
     * The form's three images, put on disk before the store exists.
     *
     * $previous is an earlier draft's files: the vendor who goes back and submits the form again
     * replaces them, and the old ones are dropped here rather than left behind.
     *
     * @return array{logo?: string, cover_photo?: string, tin_certificate_image?: string}
     */
    public function uploadVendorFormFiles(Request $request, array $previous = []): array
    {
        $files = [];

        if ($request->hasFile('logo')) {
            $files['logo'] = Helpers::update('store/', $previous['logo'] ?? null, 'png', $request->file('logo'));
        }
        if ($request->hasFile('cover_photo')) {
            $files['cover_photo'] = Helpers::update('store/cover/', $previous['cover_photo'] ?? null, 'png', $request->file('cover_photo'));
        }
        if ($request->hasFile('tin_certificate_image')) {
            $files['tin_certificate_image'] = Helpers::update('store/', $previous['tin_certificate_image'] ?? null,
                $request->file('tin_certificate_image')->getClientOriginalExtension(), $request->file('tin_certificate_image'));
        }

        return $files + array_filter($previous);
    }

    /** Drops a draft's images when the vendor abandons or replaces it. */
    public function discardVendorFormFiles(array $files): void
    {
        Helpers::check_and_delete('store/', $files['logo'] ?? null);
        Helpers::check_and_delete('store/cover/', $files['cover_photo'] ?? null);
        Helpers::check_and_delete('store/', $files['tin_certificate_image'] ?? null);
    }

    /**
     * Rental only: where a customer may pick the vehicle up, in the shape the admin's Add provider
     * and the provider's own settings write (a JSON list of zone ids). BusinessStoreRequest makes
     * a rental store send at least one.
     */
    private function fillPickupZones(Store $store, Request $request): void
    {
        if ($store->module?->module_type === 'rental') {
            $store->pickup_zone_id = json_encode(array_map('intval', (array) $request->input('pickup_zones', [])));
        }
    }

    private function fillFromVendorForm(Store $store, Request $request, int|string|false $default): void
    {
        $store->name = $request->name[$default] ?? $request->name[0];
        $store->address = $request->address[$default] ?? $request->address[0];
        $store->phone = $request->phone;
        $store->email = $request->email;
        $store->latitude = $request->latitude;
        $store->longitude = $request->longitude;
        $store->zone_id = $request->zone_id;
        $store->delivery_time = $request->minimum_delivery_time.'-'.$request->maximum_delivery_time.' '.$request->delivery_time_type;
        $store->tin = $request->tin;
        $store->tin_expire_date = $request->tin_expire_date;

        if ($request->hasFile('logo')) {
            $store->logo = Helpers::update('store/', $store->logo, 'png', $request->file('logo'));
        }
        if ($request->hasFile('cover_photo')) {
            $store->cover_photo = Helpers::update('store/cover/', $store->cover_photo, 'png', $request->file('cover_photo'));
        }
        if ($request->hasFile('tin_certificate_image')) {
            $store->tin_certificate_image = Helpers::update('store/', $store->tin_certificate_image,
                $request->file('tin_certificate_image')->getClientOriginalExtension(), $request->file('tin_certificate_image'));
        }
    }

    public function setBusinessModel(Store $store, mixed $plan, mixed $packageId): string
    {
        if (! Helpers::subscription_check()) {
            $store->store_business_model = 'commission';
            $store->save();

            return 'commission';
        }

        if ($plan == 'subscription' && $packageId != null) {
            $store->package_id = $packageId;
            $store->save();

            return 'subscription';
        }

        if ($plan == 'commission') {
            $store->store_business_model = 'commission';
            $store->save();

            return 'commission';
        }

        return 'business_model_fail';
    }
    public function createSchedule(int $storeId, array $days = [0, 1, 2, 3, 4, 5, 6], string $openingTime = '00:00:00', string $closingTime = '23:59:59')
    {
        $rows = array_map(fn ($day) => [
            'store_id' => $storeId,
            'day' => $day,
            'opening_time' => $openingTime,
            'closing_time' => $closingTime,
        ], $days);

        try {
            app(StoreScheduleService::class)->upsertMany($rows);

            return true;
        } catch (\Exception $exception) {
            return $exception;
        }
    }
    public function findForVendorProfile(mixed $storeId): ?Store
    {
        return $this->findWithRelations(
            $storeId,
            ['translations', 'store_sub_update_application.package', 'module', 'storeConfig'],
            true
        );
    }
    public function toggleActive(mixed $store): bool
    {
        $store->active = $store->active ? 0 : 1;
        $store->save();

        return (bool) $store->active;
    }
    public function updateAnnouncement(mixed $store, array $data): void
    {
        $store->announcement = $data['announcement_status'];
        $store->announcement_message = $data['announcement_message'];
        $store->save();
    }
    public function providerEarningSummary(mixed $store): array
    {
        // Same rule as the vendor app's earning-statistics and the panel dashboard: what the
        // provider keeps after commission, without tax; Monday weeks clamped to the month.
        $totals = app(\Modules\Rental\Services\Report\ProviderEarningStatisticsService::class)->totals($store->id);

        return [
            'todays_earning' => $totals['today'],
            'this_week_earning' => $totals['this_week'],
            'this_month_earning' => $totals['this_month'],
        ];
    }
    public function findByIdOrSlug(mixed $identifier): ?Store
    {
        return $this->applyIdOrSlug(Store::query(), $identifier)->first();
    }
    public function findProviderDetail(mixed $identifier): ?Store
    {
        return Store::where(fn ($query) => $query->where('id', $identifier)->orWhere('slug', $identifier))
            // Customer-facing: a provider admin turned off is not served on direct links either.
            ->where('status', 1)
            ->when(config('module.current_module_data'), fn ($query) => $query->module(config('module.current_module_data')['id']))
            ->withCount([
                // Units of active vehicles only, as the provider cards count active vehicles.
                'vehicle_identity as total_vehicle_count' => fn ($query) => $query->where('vehicles.status', 1),
                'vehicles as brand_count' => fn ($query) => $query->select(DB::raw('COUNT(DISTINCT(brand_id))')),
            ])
            ->with(['discount' => fn ($query) => $query->validate()])
            ->first()
            ?->loadMissing(['storage', 'module.storage', 'schedules', 'store_sub', 'storeConfig']);
    }
    /** Rental provider cards: `vehicles_count` counts active vehicles only. */
    private function providerCounts(): array
    {
        return ['vehicles' => fn ($query) => $query->where('status', 1), 'campaigns'];
    }
    public function getProviderLatestList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->storeListPayload($filters, $paginate, [
            'with_count' => $this->providerCounts(),
            'with' => self::PROVIDER_RELATIONS,
            'order' => fn ($query) => $query->latest(),
            'personalise' => true,
        ]), $paginate);
    }
    public function getProviderPopularList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->storeListPayload($filters, $paginate, [
            'with_count' => array_merge($this->providerCounts(), ['reviews', 'trips']),
            'with' => self::PROVIDER_RELATIONS,
            'order' => fn ($query) => $query
                ->orderBy('trips_count', 'desc')
                ->orderBy('open', 'desc')
                ->orderBy('distance'),
            'personalise' => true,
            'verified_seller' => true,
        ]), $paginate);
    }
    public function getProviderVerifiedList(array $filters = [], array $paginate = []): array
    {
        return $this->withPaginator($this->storeListPayload($filters, $paginate, [
            'with_count' => array_merge($this->providerCounts(), ['reviews', 'trips']),
            'with' => self::PROVIDER_RELATIONS,
            'scope' => fn ($query) => $query->whereHas('storeConfig', fn ($q) => $q->where('verified_seller', 1))->where('active', 1),
            'order' => fn ($query) => $query->orderBy('open', 'desc')->orderBy('distance'),
            'personalise' => true,
            'verified_seller' => true,
        ]), $paginate);
    }
    public function aiUsageAllowance(mixed $storeId, string $kind): array
    {
        if (! $storeId) {
            return ['allowed' => true, 'config' => null];
        }

        $config = app(StoreConfigService::class)->findOrNewForStore($storeId);
        $limit = app(BusinessSettingService::class)->value(self::AI_LIMIT_SETTING[$kind]);
        $used = (int) ($config->{self::AI_USE_COLUMN[$kind]} ?? 0);

        if (! $limit || $limit <= $used) {
            return ['allowed' => false, 'config' => null];
        }

        return ['allowed' => true, 'config' => $config];
    }
    public function recordAiUsage(mixed $config, string $kind, int $by): void
    {
        if (! $config) {
            return;
        }

        $column = self::AI_USE_COLUMN[$kind];

        if ($config->exists) {
            $config->increment($column, $by);

            return;
        }

        $config->{$column} = $by;
        $config->save();
    }
    public function getStoresForCategories($categoryIds, $zoneId, int $limit,int $offset, $type,$longitude=0,$latitude=0,$filter=null,$ratingCount=null, ?array $storeFilter = null, $userId = null)
    {
        $categoryIds = isset($categoryIds)?(is_array($categoryIds)?$categoryIds:json_decode($categoryIds)):[];
        $paginator = Store::
        WithOpenWithDeliveryTime($longitude??0,$latitude??0)
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns'])
            ->with(['items' => fn ($query) => $query->select('id', 'store_id', 'discount')])
            ->when(isset($categoryIds) && (count($categoryIds)>0), function($query)use($categoryIds){
                $category = fn ($q) => $q->whereIn('id', $categoryIds)->orWhereIn('parent_id', $categoryIds);

                return $query->where(fn ($stores) => $stores->whereHas('items.category', $category)->orWhereHas('pharmacyStoreItems.item.category', $category));
            })
            ->when(config('module.current_module_data'), function($query)use($zoneId){
                // The zone filter used to sit after an early return and never ran, so the list
                // surfaced stores from zones that cannot serve the customer.
                return  $query->whereHas('zone.modules', function($query){
                    return $query->where('modules.id', config('module.current_module_data')['id']);
                })->module(config('module.current_module_data')['id'])
                    ->when(!config('module.current_module_data')['all_zone_service'], function($query)use($zoneId){
                        return $query->whereIn('zone_id', (array) json_decode((string) $zoneId, true));
                    });
            })
            ->active()->type($type)
            ->when($filter && in_array('free_delivery',$filter),function ($qurey){
                return $qurey->where('free_delivery',1);
            })
            ->when($filter && in_array('coupon',$filter),function ($qurey){
                return $qurey->has('activeCoupons');
            })
            ->when($ratingCount, function($query) use ($ratingCount){
                return $query->withRatingAvg('avg_r')->whereRatingAvg('>=', (float) $ratingCount);
            })
            ->when($filter && in_array('top_rated',$filter),function ($qurey){
                return $qurey->whereNotNull('rating')->whereRaw("LENGTH(rating) > 0");
            })
            ->when($filter && in_array('discounted',$filter),function ($qurey){
                return  $qurey->where(function ($query) {
                    return  $query->whereHas('items', function ($q) {
                        return $q->Discounted();
                    })->orWhereHas('pharmacyStoreItems', fn ($listing) => $listing->where('status', 1)->where('discount', '>', 0));
                });
            })
            ->when($filter && in_array('currently_open',$filter),function ($qurey){
                return $qurey->openNow();
            })
            ->orderBy('open', 'desc')
            ->when($filter && in_array('popular',$filter),function ($qurey){
                // stores.total_order (maintained in PlaceNewOrderTrait) rather than
                // withCount('orders'), which counted the orders table per candidate store
                // before the limit could apply.
                return $qurey->orderBy('total_order', 'desc');
            })
            ->when(($filter && in_array('nearby',$filter)) ,function ($qurey){
                return $qurey->orderBy('distance');
            })
            ->when($filter && in_array('fast_delivery',$filter),function ($qurey){
                return $qurey->orderBy('min_delivery_time');
            })
            ->when($storeFilter, fn ($q) => $q->applyStoreFilter($storeFilter));

            $paginator = $this->applyStorePersonalization($paginator, $userId, $filter);
            $paginator = $paginator->latest()->paginate($limit, ['*'], 'page', $offset);

        $this->attachStoreCategoryIds($paginator);

        return [
            'paginator' => $paginator,
            'total_size' => $paginator->total(),
            'limit' => $limit,
            'offset' => $offset,
            'stores' => $paginator->items()
        ];
    }
    public function getCategoryStores($categoryId, $zoneId, int $limit,int $offset, $type,$longitude=0,$latitude=0)
    {
        $paginator = Store::
        withOpen($longitude??0,$latitude??0)
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns'])
            ->with(['items' => fn ($query) => $query->select('id', 'store_id', 'discount')])
            ->whereHas('items.category',function($q)use($categoryId){
                return $q->when(is_numeric($categoryId),function ($qurey) use($categoryId){
                    return $qurey->whereId($categoryId)->orWhere('parent_id', $categoryId);
                })
                    ->when(!is_numeric($categoryId),function ($qurey) use($categoryId){
                        $qurey->where('slug', $categoryId);
                    });
            })
            ->when(config('module.current_module_data'), function($query)use($zoneId){
                $query->whereHas('zone.modules', function($query){
                    $query->where('modules.id', config('module.current_module_data')['id']);
                })->module(config('module.current_module_data')['id']);
                if(!config('module.current_module_data')['all_zone_service']) {
                    $query->whereIn('zone_id', json_decode($zoneId, true));
                }
            })
            ->active()->type($type)
            ->latest()->paginate($limit, ['*'], 'page', $offset);

        $this->attachStoreCategoryIds($paginator);

        return [
            'paginator' => $paginator,
            'total_size' => $paginator->total(),
            'limit' => $limit,
            'offset' => $offset,
            'stores' => $paginator->items()
        ];
    }
    public function findWithZone(mixed $id): mixed
    {
        return $this->findWithRelations($id, ['zone']);
    }
    public function findWithDiscountAndSubscription(mixed $storeId): mixed
    {
        return $this->findWithRelations($storeId, ['discount', 'store_sub']);
    }
    public function findWithOpenStateAt(mixed $storeId, mixed $scheduleAt): mixed
    {
        return Store::with(['discount', 'store_sub'])
            ->selectRaw(...$this->openStateSelect($scheduleAt))
            ->where('id', $storeId)
            ->first();
    }
    public function countWithPendingVendor(mixed $moduleId): int
    {
        return Store::pendingApproval()->module($moduleId)->count();
    }
    public function findForVendor(mixed $vendorId): mixed
    {
        return $this->byConditions(['vendor_id' => $vendorId])->first();
    }
    public function unsubscribeExpired(mixed $currentDate): int
    {
        return $this->unscopedQuery()
            ->whereHas('store_subs', function ($query) use ($currentDate) {
                $query->withoutGlobalScopes()
                    ->where('status', 1)
                    ->whereDate('expiry_date', '<=', $currentDate);
            })
            ->update([
                'status' => 0,
                'pos_system' => 1,
                'self_delivery_system' => 1,
                'reviews_section' => 1,
                'free_delivery' => 0,
                'store_business_model' => 'unsubscribed',
            ]);
    }
    public function findActiveOpenAt(mixed $storeId, mixed $scheduleAt): ?Store
    {
        return Store::selectRaw(...$this->openStateSelect($scheduleAt))
            ->where('id', $storeId)
            ->active()
            ->first();
    }
    public function getServiceModuleProviders(): mixed
    {
        return Store::where('module_id', app(\App\Services\System\ModuleService::class)->findServiceModuleId())
            ->orderBy('name')
            ->get(['id', 'name', 'zone_id']);
    }
    private function byConditions(array $conditions): mixed
    {
        return Store::where($conditions);
    }
    private function commonListArgs(array $filters, array $paginate, array $extra = []): array
    {
        return array_merge([
            $filters['zone_id'] ?? null,
            $this->pageSize($paginate),
            $this->pageNumber($paginate),
            $filters['type'] ?? 'all',
            $filters['longitude'] ?? null,
            $filters['latitude'] ?? null,
        ], $extra);
    }
    private function unscopedQuery(): mixed
    {
        return Store::withoutGlobalScopes();
    }
    private function applyIdOrSlug(mixed $query, mixed $identifier): mixed
    {
        return $query->when(is_numeric($identifier), fn ($scoped) => $scoped->where('id', $identifier))
            ->when(! is_numeric($identifier), fn ($scoped) => $scoped->where('slug', $identifier));
    }
    private function openStateSelect(mixed $scheduleAt): array
    {
        return [
            '*, IF(((select count(*) from `store_schedule` where `stores`.`id` = `store_schedule`.`store_id`'
            . ' and `store_schedule`.`day` = ? and `store_schedule`.`opening_time` < ?'
            . ' and `store_schedule`.`closing_time` > ?) > 0) OR '.Store::alwaysOpenSql().', true, false) as open',
            [$scheduleAt->format('w'), $scheduleAt->format('H:i:s'), $scheduleAt->format('H:i:s')],
        ];
    }
    private function applyStoreMedia(Store $store, array $data): void
    {
        $store->logo = $data['logo_file']
            ? FileStorage::update('store/', $store->logo, $data['logo_file'])
            : $store->logo;
        $store->cover_photo = $data['cover_photo_file']
            ? FileStorage::update('store/cover/', $store->cover_photo, $data['cover_photo_file'])
            : $store->cover_photo;
        $store->meta_image = $data['meta_image_file']
            ? FileStorage::update('store/', $store->meta_image, $data['meta_image_file'])
            : $store->meta_image;
    }
    private function syncStoreTranslations(Store $store, array $rows, bool $dropDefaultLocale = true): void
    {
        $defaultLocale = Helpers::system_default_language();

        foreach ($rows as $row) {
            if (! isset($row['locale'], $row['key'])) {
                continue;
            }

            if ($dropDefaultLocale && $row['locale'] === $defaultLocale) {
                $store->translations()
                    ->where('locale', $row['locale'])
                    ->where('key', $row['key'])
                    ->delete();

                continue;
            }

            $store->translations()->updateOrCreate(
                ['locale' => $row['locale'], 'key' => $row['key']],
                ['value' => $row['value'] ?? null]
            );
        }
    }
    private function syncVendorUserInfo(Store $store): void
    {
        app(\App\Services\Chat\UserInfoService::class)->syncStore($store);
    }
    private function reorderItemRows(mixed $store): array
    {
        return collect($store->reorder_items ?? [])
            ->map(fn ($item) => [
                'id' => (int) $item->id,
                'name' => $item->name,
                'image_full_url' => $item->image_full_url,
                'price' => (float) $item->price,
                'discount' => (float) $item->discount,
                'discount_type' => $item->discount_type,
            ])
            ->values()
            ->all();
    }
    /** The part of an offers card that is this store's alone: its own discounted items. */
    private function topItemOptions(Store $store): array
    {
        $offerItems = $store->relationLoaded('items')
            ? collect($store->getRelation('items'))->take(self::OFFER_ITEM_LIMIT)->values()
            : collect();

        return [
            'top_items' => $offerItems->map(fn ($item) => $this->formatOfferItem($item, $store))->values()->all(),
            'with_items' => true,
        ];
    }
    private function formatOfferItem(mixed $item, Store $store): array
    {
        $discount = Helpers::product_discount_calculate($item, $item->price, $store, true);
        $price = (float) $item->price;

        return [
            'id' => (int) $item->id,
            'name' => $item->name,
            'image_full_url' => $item->image_full_url,
            'price' => $price,
            'discounted_price' => max(0, round($price - (float) ($discount['discount_amount'] ?? 0), 2)),
            'discount' => (float) ($discount['discount_percentage'] ?? 0),
            'discount_type' => $discount['original_discount_type'] ?? $item->discount_type,
        ];
    }
    private function advertisedStoreIds(mixed $zoneId, array $storeIds): array
    {
        if (empty($storeIds)) {
            return [];
        }

        $zones = json_decode((string) $zoneId, true) ?: [];
        $module = config('module.current_module_data');

        return app(AdvertisementService::class)->getValidStoreIds([
            'store_ids' => $storeIds,
            'module_id' => $module ? $module['id'] : null,
            'zone_ids' => $zones,
            'apply_zones' => ! empty($zones) && (! $module || ! ($module['all_zone_service'] ?? false)),
        ]);
    }
    private function withMainCategories(array $payload): array
    {
        $payload['stores'] = $this->attachMainCategories($payload['stores']);

        return $payload;
    }
    private function storeSortSettings(string $prefix): array
    {
        return [
            'default_status' => app(BusinessSettingService::class)->value($prefix . '_default_status') ?? 1,
            'general' => $this->findPrioritySetting(name: $prefix . '_sort_by_general', type: 'general'),
            'unavailable' => $this->findPrioritySetting(name: $prefix . '_sort_by_unavailable', type: 'unavailable'),
            'temp_closed' => $this->findPrioritySetting(name: $prefix . '_sort_by_temp_closed', type: 'temp_closed'),
            'rating' => $this->findPrioritySetting(name: $prefix . '_sort_by_rating', type: 'rating'),
        ];
    }
    private function storeRatingThreshold($setting): float
    {
        if (! $setting || $setting === 'none') {
            return 0;
        }

        return (float) match ($setting) {
            'four_plus' => 4,
            'three_half_plus' => 3.5,
            'three_plus' => 3,
            'two_plus' => 2,
            default => 0,
        };
    }
    private function storeListPayload(array $filters, array $paginate, array $spec): array
    {
        $query = Store::withOpen($filters['longitude'] ?? 0, $filters['latitude'] ?? 0)
            ->withCount($spec['with_count'])
            ->with(array_merge(['discount' => fn ($q) => $q->validate()], $spec['with'] ?? []));

        if (isset($spec['scope'])) {
            $spec['scope']($query);
        }

        $query->when(config('module.current_module_data'), function ($query) use ($filters) {
            $query->whereHas('zone.modules', fn ($q) => $q->where('modules.id', config('module.current_module_data')['id']))
                ->module(config('module.current_module_data')['id']);
            if (! config('module.current_module_data')['all_zone_service']) {
                $query->whereIn('zone_id', json_decode($filters['zone_id'], true));
            }
        })->Active()->type($filters['type'] ?? 'all');

        if (isset($spec['order'])) {
            $spec['order']($query);
        }

        if ($spec['personalise'] ?? false) {
            $query = $this->applyStorePersonalization($query, $filters['user_id'] ?? null);
        }

        $paginator = $query->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        if ($spec['attach_categories'] ?? false) {
            $this->attachTopCategoryIds($paginator);
        }

        if ($spec['verified_seller'] ?? false) {
            $paginator->getCollection()->transform(function ($store) {
                $store['verified_seller'] = Helpers::get_verified_seller_status($store, $store?->storeConfig);

                return $store;
            });
        }

        return [
            'total_size' => $paginator->total(),
            'limit' => $paginator->perPage(),
            'offset' => $paginator->currentPage(),
            'stores' => $paginator->items(),
        ];
    }
    private function withPaginator(array $payload, array $paginate): array
    {
        $payload['paginator'] = new LengthAwarePaginator(
            $payload['stores'] ?? $payload['data'] ?? [],
            (int) ($payload['total_size'] ?? 0),
            $this->pageSize($paginate),
            $this->pageNumber($paginate)
        );

        return $payload;
    }
    private function buildLatestQuery($zone_id, $limit = 50, $offset = 1, $type='all',$longitude=0,$latitude=0,$user_id=null)
    {
    $sortSettings = $this->storeSortSettings('latest_stores');

    $query = Store::withOpen($longitude??0,$latitude??0)
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns','reviews'])
            ->with(['discount'=>function($q){
                return $q->validate();
            }])
            ->when(config('module.current_module_data'), fn ($query) => $this->scopeToCurrentModule($query, $zone_id))
            ->Active()
            ->type($type);

            if($sortSettings['default_status'] == '1'){
                $query = $this->applyStorePersonalization($query, $user_id);
                $query = $query->latest();
            } else{

                if($sortSettings['default_status'] != '1') {
                    $query = $this->applyClosedAndUnavailableSort($query, $sortSettings);

                    if($sortSettings['general'] == 'rating') {
                        $query = $query->withRatingAvg('avg_r')->orderBy('avg_r', 'desc');
                    }elseif($sortSettings['general'] == 'review_count') {
                        $query = $query->orderByDesc('reviews_count');
                    }elseif($sortSettings['general'] == 'order_count') {
                        $query = $query->orderByDesc('total_order');
                    }elseif($sortSettings['general'] == 'latest_created') {
                        $query = $query->latest();
                    }elseif($sortSettings['general'] == 'first_created') {
                        $query = $query->oldest();
                    }elseif($sortSettings['general'] == 'a_to_z') {
                        $query = $query->orderBy('name');
                    }elseif($sortSettings['general'] == 'z_to_a') {
                        $query = $query->orderByDesc('name');
                    }
                }
            }

            $paginator = $query->paginate($limit??50, ['*'], 'page', $offset??1);

        return $this->paginatedStorePayload($paginator, $limit, $offset);
    }
    private function buildPopularQuery($zone_id, $limit = 50, $offset = 1, $type = 'all',$longitude=0,$latitude=0,$user_id=null)
    {
        $sortSettings = $this->storeSortSettings('popular_store');

        $query = Store::withOpen($longitude??0,$latitude??0)
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns'])
            ->with(['discount'=>function($q){
                return $q->validate();
            }])
            ->when(config('module.current_module_data'), fn ($query) => $this->scopeToCurrentModule($query, $zone_id))
            ->type($type)
            ->withCount('reviews')
            ->Active();

            if($sortSettings['default_status'] == '1') {
                $query = $this->applyStorePersonalization($query, $user_id);
                $query = $query->orderBy('open', 'desc')
                        ->orderBy('distance')
                        ->orderByDesc('total_order');
            }else{
                $query = $this->applyClosedAndUnavailableSort($query, $sortSettings);

                $rating_threshold = $this->storeRatingThreshold($sortSettings['rating']);

                if($rating_threshold > 0 || $sortSettings['general'] == 'rating') {
                    $query = $query->withRatingAvg('store_rating');

                    if($rating_threshold > 0) {
                        $query = $query->whereRatingAvg('>=', $rating_threshold);
                    }

                    if($sortSettings['general'] == 'rating') {
                        $query->orderBy('store_rating', 'desc');
                    }
                } elseif($sortSettings['general'] == 'review_count') {
                    $query = $query->orderByDesc('reviews_count');
                } elseif($sortSettings['general'] == 'order_count') {
                    $query = $query->orderByDesc('total_order');
                } elseif($sortSettings['general'] == 'nearest_first') {
                    $query = $query->orderBy('distance');
                }
            }

        $paginator = $query->paginate($limit??50, ['*'], 'page', $offset??1);

        return $this->paginatedStorePayload($paginator, $limit, $offset);
    }
    private function buildRecommendedQuery($zone_id, $limit = 50, $offset = 1, $type = 'all',$longitude=0,$latitude=0,$user_id=null)
    {
        $sortSettings = $this->storeSortSettings('recommended_store');

        $shuffle=null;
        if(config('module.current_module_data')){
            $shuffle = app(DataSettingService::class)->findValueByKeyAndType('shuffle_recommended_store', config('module.current_module_data')['id']);
        }
        $query = Store::withOpen($longitude??0,$latitude??0)
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns'])
            ->wherehas('storeConfig', function ($q){
                $q->where(['is_recommended_deleted'=> 0 , 'is_recommended' => 1]);
            })
            ->when(config('module.current_module_data'), fn ($query) => $this->scopeToCurrentModule($query, $zone_id))
            ->type($type)
            ->when($shuffle == 1 && $sortSettings['default_status'] == 1, function($q){
                $q->inRandomOrder();
            })
            ->withCount('reviews')
            ->Active();

        if($sortSettings['default_status'] == '1') {
            $query = $this->applyStorePersonalization($query, $user_id);
        }else{

            $query = $this->applyClosedAndUnavailableSort($query, $sortSettings);

            if($sortSettings['rating'] && ($sortSettings['rating'] != 'none')){
                $query = $query->withRatingAvg('avg_r');
                $query = $query->whereRatingAvg('>=', $this->storeRatingThreshold($sortSettings['rating']));
            }

            if($sortSettings['general'] == 'rating') {
                $query = $query->withRatingAvg('avg_rat')->orderBy('avg_rat', 'desc');
            }elseif($sortSettings['general'] == 'review_count') {
                $query = $query->orderByDesc('reviews_count');
            }elseif($sortSettings['general'] == 'order_count') {
                $query = $query->orderByDesc('total_order');
            }

        }
        $paginator = $query->paginate($limit??50, ['*'], 'page', $offset??1);

        return $this->paginatedStorePayload($paginator, $limit, $offset);
    }
    private function buildTopOfferQuery($zone_id, $limit = 50, $offset = 1, $type = 'all',$longitude=0,$latitude=0 , $name = null ,$sort = null, $halal = null, $user_id = null)
    {

        $sortSettings = $this->storeSortSettings('top_offer_near_me_stores');

        $query = Store::withOpen($longitude??0,$latitude??0)
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns','reviews'])
            ->with('discount')
            ->whereHas('discount' , function($q){
                $q->validate();
            })
            ->when(config('module.current_module_data'), fn ($query) => $this->scopeToCurrentModule($query, $zone_id))
            ->type($type)->Active()->Halal($halal);
            if($name){
                $key = explode(' ', $name);
                $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                    $relationships = [
                        'translations' => 'value',
                    ];
                    return  $q->applyRelationShipSearch(relationships:$relationships ,searchParameter:$key);
                }) ->orderByRaw("CASE WHEN name = ? THEN 1 WHEN name LIKE ? THEN 2 ELSE 3 END, LENGTH(name) ASC, name ASC ", [$name, "%{$name}%"]);
            }

            // The temporarily-off / currently-closed rules are part of the admin's priority
            // setup, so they stay in force even when the customer picks their own sort order.
            if($sortSettings['default_status'] != 1){
                $query = $this->applyClosedAndUnavailableSort($query, $sortSettings);
            }

            if($sort)
            {
                $query->orderBy('name',$sort);

            } elseif($sortSettings['default_status'] == 1){
                $query = $this->applyStorePersonalization($query, $user_id);
                $query= $query->orderByDesc('open')->orderby('distance');
            } else {
                    if($sortSettings['general'] == 'rating') {
                        $query = $query->withRatingAvg('avg_rat')->orderBy('avg_rat', 'desc');
                    }elseif($sortSettings['general'] == 'review_count') {
                        $query = $query->orderByDesc('reviews_count');
                    }elseif($sortSettings['general'] == 'asc_discount') {

                        // Aliased away from `discount` so the sub-select does not shadow the
                        // eager-loaded `discount` relation on the Store model.
                        $query = $query->selectSub(function ($query) {
                            $query->selectRaw('MAX(discounts.discount)')
                                ->from('discounts')
                                ->whereColumn('discounts.store_id', 'stores.id');
                        }, 'max_store_discount')
                        ->orderBy('max_store_discount', 'asc');

                    }elseif($sortSettings['general'] == 'desc_discount') {
                        $query = $query->selectSub(function ($query) {
                            $query->selectRaw('MAX(discounts.discount)')
                                ->from('discounts')
                                ->whereColumn('discounts.store_id', 'stores.id');
                        }, 'max_store_discount')
                        ->orderBy('max_store_discount', 'desc');
                    }
            }

        $paginator= $query->paginate($limit??50, ['*'], 'page', $offset??1);

        return $this->paginatedStorePayload($paginator, $limit, $offset);
    }
    private function buildQuickDeliveryQuery($zone_id, $limit = 10, $offset = 1, $type = 'all', $longitude = 0, $latitude = 0, $isAd = false, ?array $filter = null, $withItems = false, $user_id = null)
    {
        $currentModule = config('module.current_module_data');
        $advertised_store_ids = app(AdvertisementService::class)->getValidStoreIds([
            'module_id' => $currentModule ? $currentModule['id'] : null,
            'zone_ids' => json_decode($zone_id, true),
            'apply_zones' => ! $currentModule || ! $currentModule['all_zone_service'],
        ]);

        $query = Store::withStorage()->WithOpenWithDeliveryTime($longitude ?? 0, $latitude ?? 0)
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1), 'campaigns', 'reviews'])
            ->with(['discount' => function ($q) {
                return $q->validate();
            }])
            ->withRatingAvg('avg_r')
            ->when(config('module.current_module_data'), function ($query) use ($zone_id) {
                $query->whereHas('zone.modules', function ($query) {
                    $query->where('modules.id', config('module.current_module_data')['id']);
                })->module(config('module.current_module_data')['id']);
                if (!config('module.current_module_data')['all_zone_service']) {
                    $query->whereIn('zone_id', json_decode($zone_id, true));
                }
            }, function ($query) use ($zone_id) {
                $query->whereIn('zone_id', json_decode($zone_id, true));
            })
            ->Active()
            ->type($type)
            ->where(fn ($query) => $query->has('items')->orHas('pharmacyStoreItems'));

        if ($filter) {
            $query = $query->applyStoreFilter($filter);
        }

        if ($isAd && !empty($advertised_store_ids)) {
            $placeholders = implode(',', array_fill(0, count($advertised_store_ids), '?'));
            $query->orderByRaw("CASE WHEN stores.id IN ($placeholders) THEN 0 ELSE 1 END", $advertised_store_ids);
        }

        $query = $query->orderBy('open', 'desc');

        $query = $this->applyStorePersonalization($query, $user_id);

        $stores = $query->orderBy('min_delivery_time', 'asc')
            ->orderBy('distance', 'asc')
            ->limit($limit ?? 10)
            ->offset((($offset ?? 1) - 1) * ($limit ?? 10))
            ->get();

        $stores->loadMissing(['module', 'schedules']);

        $new_store_days = (int) (app(BusinessSettingService::class)->value('new_store_tag_days') ?? 30);
        $new_threshold = now()->subDays($new_store_days);

        $top_items_by_store = $withItems && $stores->isNotEmpty()
            ? $this->topItemModels($stores->pluck('id')->all(), 5)
            : collect();

        $categories_by_store = $stores->isNotEmpty()
            ? $this->topCategories($stores->pluck('id')->all(), 5)
            : collect();

        $offers_by_store = $this->offersByStore($stores->pluck('id')->all());

        $formatted = $stores->map(function ($store) use ($advertised_store_ids, $new_threshold, $withItems, $top_items_by_store, $categories_by_store, $offers_by_store) {
            $top_items = null;
            if ($withItems) {
                $top_items = ($top_items_by_store[$store->id] ?? collect())->map(function ($item) {
                    return [
                        'id' => (int) $item->id,
                        'name' => $item->name,
                        'image_full_url' => $item->image_full_url,
                        'price' => (float) $item->price,
                        'discount' => (float) $item->discount,
                        'discount_type' => $item->discount_type,
                        'order_count' => (int) $item->order_count,
                        'avg_rating' => (float) ($item->avg_rating ?? 0),
                    ];
                })->values()->all();
            }

            return (new StoreListResource($store))->withOptions([
                'advertised_store_ids' => $advertised_store_ids,
                'new_threshold' => $new_threshold,
                'top_items' => $top_items,
                'with_items' => $withItems,
                'offers' => $offers_by_store[$store->id] ?? [],
                'category_data' => $categories_by_store[$store->id] ?? [],
            ])->render();
        })->values()->all();

        return [
            'total_size' => count($formatted),
            'limit' => $limit ?? 10,
            'offset' => $offset ?? 1,
            'stores' => $formatted,
        ];
    }
    private function buildExclusiveDealsQuery($zone_id, $moduleId = null, $longitude = 0, $latitude = 0, int $limit = 25, $offset = 1, ?array $filter = null, $user_id = null)
    {
        $zones = $zone_id ? (json_decode($zone_id, true) ?: []) : [];
        $today = date('Y-m-d');
        $now = date('H:i:s');

        $advertised_store_ids = app(AdvertisementService::class)->getValidStoreIds([
            'module_id' => is_numeric($moduleId) ? $moduleId : null,
            'zone_ids' => $zones,
            'apply_zones' => ! empty($zones),
        ]);

        $query = Store::withStorage()->WithOpenWithDeliveryTime($longitude ?? 0, $latitude ?? 0)
            ->Active()
            ->when(is_numeric($moduleId), fn ($q) => $q->where('module_id', $moduleId))
            ->when(! empty($zones), fn ($q) => $q->whereIn('zone_id', $zones))
            ->whereHas('discount', fn ($q) => $q->validate())
            ->with(['discount' => fn ($q) => $q->validate(), 'schedules'])
            ->withCount('reviews')
            ->withRatingAvg('avg_r')
            ->selectSub(function ($q) use ($today, $now) {
                $q->select('discount')
                    ->from('discounts')
                    ->whereColumn('discounts.store_id', 'stores.id')
                    ->whereDate('start_date', '<=', $today)
                    ->whereDate('end_date', '>=', $today)
                    ->whereTime('start_time', '<=', $now)
                    ->whereTime('end_time', '>=', $now)
                    ->orderByDesc('discount')
                    ->limit(1);
            }, 'store_discount_value');

        if ($filter) {
            $query = $query->applyStoreFilter($filter);
        }

        $query = $query->orderByDesc('store_discount_value');

        $query = $this->applyStorePersonalization($query, $user_id);

        $stores = $query->limit(max(1, $limit))
            ->offset((($offset ?? 1) - 1) * ($limit ?? 10))
            ->get();

        $stores->loadMissing(['module', 'schedules']);

        $new_store_days = (int) (app(BusinessSettingService::class)->value('new_store_tag_days') ?? 30);
        $new_threshold = now()->subDays($new_store_days);

        $categories_by_store = $stores->isNotEmpty()
            ? $this->topCategories($stores->pluck('id')->all(), 5)
            : collect();

        $offers_by_store = $this->offersByStore($stores->pluck('id')->all());

        $formatted = $stores->map(fn ($s) => (new StoreListResource($s))->withOptions([
            'advertised_store_ids' => $advertised_store_ids,
            'new_threshold' => $new_threshold,
            'offers' => $offers_by_store[$s->id] ?? [],
            'category_data' => $categories_by_store[$s->id] ?? [],
        ])->render())->values()->all();

        return [
            'total_size' => count($formatted),
            'limit' => $limit,
            'stores' => $formatted,
        ];
    }
    private function attachMainCategories($stores)
    {
        $store_ids = collect($stores)->pluck('id')->filter()->unique()->values()->all();
        if (empty($store_ids)) {
            return $stores;
        }

        $items = app(ItemService::class)->getActiveForStores($store_ids);

        $store_category_orders = [];
        $all_ids = [];
        foreach ($items as $item) {
            foreach (Helpers::decodeJsonToArray($item['category_ids']) as $value) {
                if ((int) data_get($value, 'position') === 1) {
                    $category_id = (int) data_get($value, 'id');
                    $store_category_orders[$item['store_id']][$category_id] = ($store_category_orders[$item['store_id']][$category_id] ?? 0) + (int) $item['order_count'];
                    $all_ids[$category_id] = true;
                }
            }
        }

        $category_names = app(CategoryService::class)->getNamesByIds(array_keys($all_ids));

        foreach ($stores as $store) {
            $order_counts = $store_category_orders[$store['id']] ?? [];
            arsort($order_counts);
            $categories = [];
            foreach (array_slice(array_keys($order_counts), 0, 5) as $category_id) {
                $categories[] = [
                    'id' => $category_id,
                    'name' => $category_names[$category_id] ?? 'NA',
                ];
            }
            $store['categories'] = $categories;
        }

        return $stores;
    }
    private function buildAllStoresQuery( $zone_id, $filter_data, $type, $store_type, $limit = 10, $offset = 1, $featured=false,$longitude=0,$latitude=0,$filter=null,$rating_count=null, ?array $store_filter = null, $user_id = null, $module_id = null)
    {

        $all_stores_default_status = app(BusinessSettingService::class)->value('all_stores_default_status') ?? 1;
        $all_stores_sort_by_general = $this->findPrioritySetting(name: 'all_stores_sort_by_general', type: 'general');
        $all_stores_sort_by_unavailable = $this->findPrioritySetting(name: 'all_stores_sort_by_unavailable', type: 'unavailable');
        $all_stores_sort_by_temp_closed = $this->findPrioritySetting(name: 'all_stores_sort_by_temp_closed', type: 'temp_closed');

        $query = Store::type($type)->
        WithOpenWithDeliveryTime($longitude??0,$latitude??0)
            ->when($all_stores_default_status == '1', fn ($q) => $q->withAdExists())
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns','reviews'])
            ->with(['discount'=>function($q){
                return $q->validate();
            }])
            ->whereHas('module',function($query){
                return  $query->active();
            })
            ->Active();
        if(config('module.current_module_data')) {
            $query = $query->whereHas('zone.modules', function($query){
                return  $query->where('modules.id', config('module.current_module_data')['id']);
            })->module(config('module.current_module_data')['id'])
                ->when(!config('module.current_module_data')['all_zone_service'], function($query)use($zone_id){
                    return  $query->whereIn('zone_id', json_decode($zone_id,true));
                });
        } else {
            $query = $query->whereIn('zone_id', json_decode($zone_id,true));
            $query = $query->when(is_numeric($module_id), fn ($q) => $q->where('module_id', $module_id));
        }

            if($all_stores_default_status != '1') {
                if($all_stores_sort_by_temp_closed == 'remove'){
                    $query = $query->where('active', '>', 0);
                }elseif($all_stores_sort_by_temp_closed == 'last'){
                    $query = $query->orderByDesc('active');
                }

                if($all_stores_sort_by_unavailable == 'remove'){
                    $query = $query->openNow();
                }elseif($all_stores_sort_by_unavailable == 'last'){
                    $query = $query->orderBy('open', 'desc');
                }

                if($all_stores_sort_by_general == 'rating') {
                    $query = $query->withRatingAvg('avg_rat')->orderBy('avg_rat', 'desc');
                }elseif($all_stores_sort_by_general == 'review_count') {
                    $query = $query->orderByDesc('reviews_count');
                }elseif($all_stores_sort_by_general == 'order_count') {
                    $query = $query->orderByDesc('total_order');
                }elseif($all_stores_sort_by_general == 'latest_created') {
                    $query = $query->latest();
                }elseif($all_stores_sort_by_general == 'first_created') {
                    $query = $query->oldest();
                }elseif($all_stores_sort_by_general == 'a_to_z') {
                    $query = $query->orderBy('name');
                }elseif($all_stores_sort_by_general == 'z_to_a') {
                    $query = $query->orderByDesc('name');
                }
            }
            $query = $query->when($filter && in_array('free_delivery',$filter),function ($qurey){
                return $qurey->where('free_delivery',1);
            });
            $query = $query->when($filter && in_array('coupon', $filter), function ($query) {
                return $query->has('activeCoupons');
            });
            $query = $query->when($store_type == 'all' && $filter && !in_array('fast_delivery',$filter), function($q){
                return $q->orderBy('open', 'desc')->orderBy('distance');
            });
            $query = $query->when($filter && (in_array('currently_open', $filter) || in_array('open_now', $filter)), function ($query) {
                return $query->openNow();
            });
            $query = $query->when($filter && in_array('rx_accepted', $filter), function ($query) {
                $rx = fn ($q) => $q->where('is_prescription_required', 1);

                return $query->where(fn ($stores) => $stores->whereHas('items.pharmacy_item_details', $rx)
                    ->orWhereHas('pharmacyStoreItems', fn ($listing) => $listing->where('status', 1)->whereHas('item.pharmacy_item_details', $rx)));
            });
            $query = $query->when($store_type == 'newly_joined', function($q){
                return $q->latest();
            });
            $query = $query->when($rating_count, function($query) use ($rating_count){
                return  $query->withRatingAvg('avg_r')->whereRatingAvg('>=', (float) $rating_count);
            });
            $query = $query->when(($filter && in_array('top_rated',$filter) ) || $store_type == 'top_rated' ,function ($qurey){
                return $qurey->quickActionFilter('top_rated');
            });
            $query = $query->when(($filter && in_array('popular',$filter)) || $store_type == 'popular'  ,function ($qurey){
                // stores.total_order -- see the popular branch above. This path can run
                // alongside the model-level popular filter, and two withCount('orders')
                // calls failed the request with "Duplicate column name orders_count".
                return  $qurey->orderBy('total_order', 'desc');
            });
            $query = $query->when($filter && in_array('discounted',$filter),function ($qurey){
                return $qurey->where(function ($query) {
                    return $query->whereHas('items', function ($q) {
                        $q->Discounted();
                    })->orWhereHas('pharmacyStoreItems', fn ($listing) => $listing->where('status', 1)->where('discount', '>', 0));
                });
            });
            $query = $query->when($filter && in_array('open',$filter),function ($qurey){
                return $qurey->orderBy('open', 'desc');
            });
            $query = $query->when(($filter && in_array('nearby',$filter)) || $store_type == 'nearby'  ,function ($qurey){
                return  $qurey->quickActionFilter('nearby');
            });
            $query = $query->when($filter_data=='delivery', function($q){
                return $q->delivery();
            });

            $query = $query->when($filter_data=='take_away', function($q){
                return $q->takeaway();
            });
            $query = $query->when($featured, function($query){
                return $query->featured();
            });
            $query = $query->when($filter && in_array('fast_delivery',$filter) , function($q) {
                return $q->orderBy('open', 'desc')->orderBy('min_delivery_time');
            });

            if($all_stores_default_status == '1') {
                $query = $query->orderByDesc('advertisements_exists');

                $query = $this->applyStorePersonalization($query, $user_id, $filter);
                $query = $query->orderBy('open', 'desc');
            }

            if ($store_filter) {
                $query = $query->applyStoreFilter($store_filter);
            }

            // The `open desc, distance` order above only runs when a `filter` is sent; a plain
            // list call (the app's "all stores" screen) used to come back unsorted by distance.
            $query = $query->when($store_type == 'all' && ! $filter, fn ($q) => $q->orderBy('distance'));

        $paginator = $query->paginate($limit??50, ['*'], 'page', $offset??1);

        $store_ids = collect($paginator->items())->pluck('id')->all();
        $top_items_by_store = ! empty($store_ids)
            ? $this->topItemModels($store_ids, 5)
            : collect();

        $this->attachTopCategoryIds($paginator);

        $discounted_store_ids = $this->discountedStoreIds($paginator);

        $paginator->each(function ($store) use ($top_items_by_store, $discounted_store_ids) {
            $items = $top_items_by_store[(int) $store->id] ?? collect();
            $store->top_items = $items->map(function ($item) use ($store) {
                $discountData = Helpers::product_discount_calculate($item, $item->price, $store, true);
                $price = (float) $item->price;
                $discounted = max(0, round($price - (float) ($discountData['discount_amount'] ?? 0), 2));

                return [
                    'id' => (int) $item->id,
                    'name' => $item->name,
                    'image_full_url' => $item->image_full_url,
                    'price' => $price,
                    'discounted_price' => $discounted,
                    'discount' => (float) ($discountData['discount_percentage'] ?? $item->discount),
                    'discount_type' => $discountData['original_discount_type'] ?? $item->discount_type,
                    'order_count' => (int) $item->order_count,
                    'avg_rating' => (float) ($item->avg_rating ?? 0),
                ];
            })->values()->all();

            $store->discount_status = $discounted_store_ids->has((int) $store->id);
            unset($store['items']);
        });
        return [
            'total_size' => $paginator->total(),
            'limit' => $limit,
            'offset' => $offset,
            'stores' => $paginator->items()
        ];
    }
    private function discountedStoreIds($paginator)
    {
        $store_ids = collect($paginator->items())->pluck('id')->filter()->unique()->values()->all();

        if ($store_ids === []) {
            return collect();
        }

        return DB::table('items')
            ->whereIn('store_id', $store_ids)
            ->where('discount', '>', 0)
            ->distinct()
            ->pluck('store_id')
            ->map(fn ($id) => (int) $id)
            ->flip();
    }
    private function attachTopCategoryIds($paginator): void
    {
        $store_ids = collect($paginator->items())->pluck('id')->all();
        if (empty($store_ids)) {
            return;
        }

        $categoriesByStore = DB::table('items')
            ->join('categories', 'items.category_id', '=', 'categories.id')
            ->join('order_details', 'order_details.item_id', '=', 'items.id')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->selectRaw('
                items.store_id as store_id,
                CAST(categories.id AS UNSIGNED) as id,
                categories.parent_id,
                categories.name,
                COUNT(order_details.id) as order_count
            ')
            ->whereIn('items.store_id', $store_ids)
            ->where('categories.status', 1)
            ->whereNotIn('orders.order_status', ['failed', 'canceled'])
            ->groupBy('items.store_id', 'id', 'categories.parent_id', 'categories.name')
            ->orderByDesc('order_count')
            ->get()
            ->groupBy('store_id');

        $paginator->each(function ($store) use ($categoriesByStore) {
            $mergedIds = [];
            $mergedCategoryNames = [];

            foreach (($categoriesByStore[$store->id] ?? collect())->take(5) as $item) {
                if ($item->id != 0) {
                    $mergedIds[] = $item->id;
                    $mergedCategoryNames[] = $item->name;
                }
                if ($item->parent_id != 0) {
                    $mergedIds[] = $item->parent_id;
                    $mergedCategoryNames[] = $item->name;
                }
            }

            $store->category_ids = array_values(array_unique($mergedIds));
            $store->category_names = array_values(array_unique($mergedCategoryNames));
        });
    }
    private function buildDiscountedQuery($zone_id, $limit = 50, $offset = 1, $type = 'all',$longitude=0,$latitude=0,$filter=null,$rating_count=null, ?array $store_filter = null, $user_id = null)
    {
        $query = Store::withStorage()->WithOpenWithDeliveryTime($longitude??0,$latitude??0)
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns'])
            ->with(['discount'=>function($q){
                return $q->validate();
            }])
            ->when(config('module.current_module_data'), function($query)use($zone_id){
                // The zone filter used to sit after an early return and never ran, so the list
                // surfaced stores from zones that cannot serve the customer.
                return   $query->whereHas('zone.modules', function($query){
                    return $query->where('modules.id', config('module.current_module_data')['id']);
                })->module(config('module.current_module_data')['id'])
                    ->when(!config('module.current_module_data')['all_zone_service'], function($query)use($zone_id){
                        return $query->whereIn('zone_id', (array) json_decode((string) $zone_id, true));
                    });
            })
            ->where(function ($query) {
                return  $query->whereHas('items', function ($q) {
                    $q->Discounted();
                })->orWhereHas('pharmacyStoreItems', fn ($listing) => $listing->where('status', 1)->where('discount', '>', 0));
            })
            ->Active()
            ->type($type)
            ->when($filter && in_array('free_delivery',$filter),function ($qurey){
                return $qurey->where('free_delivery',1);
            })
            ->when($filter && in_array('coupon',$filter),function ($qurey){
                return $qurey->has('activeCoupons');
            })
            ->when($rating_count, function($query) use ($rating_count){
                return  $query->withRatingAvg('avg_r')->whereRatingAvg('>=', (float) $rating_count);
            })
            ->when($filter && in_array('top_rated',$filter),function ($qurey){
                return $qurey->whereNotNull('rating')->whereRaw("LENGTH(rating) > 0");
            })
            ->when($filter && in_array('currently_open',$filter),function ($qurey){
                return $qurey->openNow();
            })
            ->orderBy('open', 'desc')
            ->when($filter && in_array('popular',$filter),function ($qurey){
                // stores.total_order (maintained in PlaceNewOrderTrait) rather than
                // withCount('orders'), which counted the orders table per candidate store
                // before the limit could apply.
                return $qurey->orderBy('total_order', 'desc');
            })
            ->when(($filter && in_array('nearby',$filter))   ,function ($qurey){
                return  $qurey->orderBy('distance');
            })
            ->when($filter && in_array('fast_delivery',$filter),function ($qurey){
                return $qurey->orderBy('min_delivery_time');
            })
            ->when($store_filter, fn ($q) => $q->applyStoreFilter($store_filter));

        $query = $this->applyStorePersonalization($query, $user_id);

        $paginator = $query->paginate($limit??50, ['*'], 'page', $offset??1);

        $discounted_store_ids = $this->discountedStoreIds($paginator);

        $store_ids = collect($paginator->items())->pluck('id')->filter()->unique()->values()->all();
        $categories_by_store = empty($store_ids)
            ? collect()
            : app(ItemService::class)->getStoreCategoryIdRows($store_ids);

        $paginator->each(function ($store) use ($discounted_store_ids, $categories_by_store) {
            $mergedIds = [];

            foreach (($categories_by_store[$store->id] ?? collect()) as $item) {
                if ($item->id != 0) {
                    $mergedIds[] = (int) $item->id;
                }
                if ($item->parent_id != 0) {
                    $mergedIds[] = (int) $item->parent_id;
                }
            }

            $store->category_ids = array_values(array_unique($mergedIds));

            $store->discount_status = $discounted_store_ids->has((int) $store->id);
            unset($store['items']);
        });

        return $this->paginatedStorePayload($paginator, $limit, $offset);
    }
    private function fetchStoreDetail($store_id,$longitude=0,$latitude=0)
    {
        $store = Store::withOpen($longitude??0,$latitude??0)->with(['discount'=>function($q){
            return $q->validate();
        }, 'campaigns', 'schedules','activeCoupons','store_sub'])
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns','reviews_comments'])
            ->when(config('module.current_module_data'), function($query){
                $query->module(config('module.current_module_data')['id']);
            })
            ->tap(fn ($query) => $this->applyIdOrSlug($query, $store_id))
            ->first();

        if ($store?->module_type === 'pharmacy') {
            $store->reviews_comments_count = $store->reviews_comments()->count();
        }

        return $store;
    }
    private function buildSearchQuery($name, $zone_id, $category_id= null,$limit = 10, $offset = 1, $type = 'all',$longitude=0,$latitude=0,$filter=null,$rating_count=null,$category_ids=null, ?array $store_filter = null, $user_id = null, $request = null, $additional_data = [])
    {
        $key = explode(' ', $name);
        if (empty($additional_data['filter_by']) && is_array($filter) && !empty($filter)) {
            $additional_data['filter_by'] = $filter;
        }
        $paginator = Store::withStorage()->WithOpenWithDeliveryTime($longitude??0,$latitude??0)
        ->whereHas('zone.modules', function($query){
            return $query->where('modules.id', config('module.current_module_data')['id']);
        })
        ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1),'campaigns'])->with(['discount'=>function($q){
            return $q->validate();
        }])->weekday()
            ->when(config('module.current_module_data'), function($query)use($zone_id){
                // The zone filter used to sit after an early return and never ran, so search
                // surfaced stores from zones that cannot serve the customer.
                return $query->module(config('module.current_module_data')['id'])
                    ->when(!config('module.current_module_data')['all_zone_service'], function($query)use($zone_id){
                        return $query->whereIn('zone_id', (array) json_decode((string) $zone_id, true));
                    });
            })
            ->when($category_id, function($query)use($category_id){
                return $query->whereHas('items.category', function($q)use($category_id){
                    return $q->whereId($category_id)->orWhere('parent_id', $category_id);
                });
            })
            ->when($category_ids && is_array($category_ids), function($query)use($category_ids){
                return $query->whereHas('items.category', function($q)use($category_ids){
                    return $q->whereIn('id',$category_ids)->orWhereIn('parent_id', $category_ids);
                });
            })
            ->active()
            ->when($rating_count, function($query) use ($rating_count){
                return $query->withRatingAvg('avg_r')->whereRatingAvg('>=', (float) $rating_count);
            })
            ->orderBy('open', 'desc')
            ->type($type)
            ->applyFilters($additional_data)
            ->applySorting($additional_data['sort_by'] ?? 'default')
            ->applyRating($request)
            ->applyPriceRange($request)
            ->search(keywords: $key, relations: [
                'translations' => 'value',
                'items' => 'name',
                'items.translations' => 'value',
                'items.tags' => 'tag',
                'items.category' => 'name',
                'items.category.parent' => 'name',
                'items.nutritions' => 'nutrition',
                'items.allergies' => 'allergy',
                'items.generic' => 'generic_name',
                'items.ecommerce_item_details.brand' => 'name',
                'items.pharmacy_item_details.common_condition' => 'name',
                'pharmacyStoreItems.item' => 'name',
                'pharmacyStoreItems.item.generic' => 'generic_name',
                'pharmacyStoreItems.item.pharmacy_item_details.common_condition' => 'name',
            ]);

            $paginator = $this->applyStorePersonalization($paginator, $user_id, $filter);
            $paginator = $paginator->paginate($limit, ['*'], 'page', $offset);

        $store_ids = $paginator->getCollection()->pluck('id')->all();

        $top_items_by_store = $this->topItemRows($store_ids, 5);

        $discount_store_ids = empty($store_ids) ? [] : DB::table('items')
            ->whereIn('store_id', $store_ids)
            ->where('discount', '>', 0)
            ->distinct()
            ->pluck('store_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $categories_by_store = empty($store_ids) ? collect() : DB::table('items')
            ->join('categories', 'items.category_id', '=', 'categories.id')
            ->selectRaw('
                items.store_id as store_id,
                CAST(categories.id AS UNSIGNED) as id,
                categories.parent_id
            ')
            ->whereIn('items.store_id', $store_ids)
            ->where('categories.status', 1)
            ->groupBy('store_id', 'id', 'categories.parent_id')
            ->get()
            ->groupBy('store_id');

        $paginator->each(function ($store) use ($top_items_by_store, $discount_store_ids, $categories_by_store) {
            $mergedIds = [];

            foreach (($categories_by_store[$store->id] ?? collect()) as $row) {
                if ($row->id != 0) {
                    $mergedIds[] = (int) $row->id;
                }
                if ($row->parent_id != 0) {
                    $mergedIds[] = (int) $row->parent_id;
                }
            }

            $store->category_ids = array_values(array_unique($mergedIds));
            $store->discount_status = in_array((int) $store->id, $discount_store_ids, true);
            $store->top_items = $top_items_by_store[$store->id] ?? [];
            unset($store['items']);
        });

        return [
            'total_size' => $paginator->total(),
            'limit' => $limit,
            'offset' => $offset,
            'stores' => $paginator->items()
        ];
    }
    private function attachStoreCategoryIds($paginator): void
    {
        $storeIds = collect($paginator->items())->pluck('id')->filter()->unique()->values()->all();

        if (empty($storeIds)) {
            return;
        }

        $rows = app(ItemService::class)->getStoreCategoryIdRows($storeIds);

        foreach ($paginator as $store) {
            $mergedIds = [];

            foreach ($rows[$store->id] ?? [] as $row) {
                if ($row->id != 0) {
                    $mergedIds[] = (int) $row->id;
                }
                if ($row->parent_id != 0) {
                    $mergedIds[] = (int) $row->parent_id;
                }
            }

            $store->category_ids = array_values(array_unique($mergedIds));
            $store->discount_status = ! empty($store->items->where('discount', '>', 0));
            unset($store['items']);
        }
    }

    public function getNamesByIds(mixed $stores): string
    {
        $names = is_array($stores)
            ? Store::whereIn('id', $stores)->pluck('name')->toArray()
            : Store::where('id', $stores)->pluck('name')->toArray();

        return implode(', ', $names);
    }

    /**
     * May the acting store use the website builder?
     *
     * Three things have to agree: the Builder addon is published, the store's module type carries
     * the `website_builder` capability, and the store itself has it switched on.
     */
    /**
     * 404 rather than null, with an optional column list.
     *
     * The admin tax reports select only `id, name, phone` on the detail screens and the whole row
     * on the vendor-wise one; both 404 for a numeric id that does not exist.
     */
    public function findOrFailWithColumns(mixed $id, array $columns = ['*']): mixed
    {
        return Store::select($columns)->findOrFail($id);
    }

    public function websiteBuilderAvailable(): bool
    {
        return (bool) Helpers::check_website_builder_status();
    }

    public function getVerifiedSellerEligibleStores(bool $countOnly = false, ?string $moduleId = null, bool $waitForResult = false): mixed
    {
        $config = config('verified_seller.stores', []);
        $minimumOrders = (int) ($config['minimum_total_orders'] ?? 10);
        $minimumRating = (float) ($config['minimum_avg_rating'] ?? 2);
        $minimumSuccessRate = (float) ($config['minimum_success_rate'] ?? 40);
        $minimumAccountAgeMonths = (int) ($config['minimum_account_age_months'] ?? 3);
        $context = ['stores', app()->getLocale(), $countOnly, $moduleId ?? 'all', $minimumOrders, $minimumRating, $minimumSuccessRate, $minimumAccountAgeMonths];

        $compute = function () use ($countOnly, $moduleId) {
            @set_time_limit(300);

            $config = config('verified_seller.stores', []);
            $minimumOrders = (int) ($config['minimum_total_orders'] ?? 10);
            $minimumRating = (float) ($config['minimum_avg_rating'] ?? 2);
            $minimumSuccessRate = (float) ($config['minimum_success_rate'] ?? 40);
            $minimumAccountAgeMonths = (int) ($config['minimum_account_age_months'] ?? 3);
            // One cutoff for both filters below, so the candidate list and the final query agree.
            $createdBefore = now()->subMonths($minimumAccountAgeMonths);

            // Only stores that can qualify; aggregating the whole platform and filtering afterwards is what
            // timed the store list out on large data.
            $candidateStoreIds = Store::withoutGlobalScopes()->select('stores.id')
                ->when($moduleId, fn ($q) => $q->where('stores.module_id', $moduleId))
                ->where('stores.created_at', '<=', $createdBefore);

            $orderStats = DB::table('orders')
                ->where(fn ($orders) => $orders->whereNull('repeat_type')->orWhereNotNull('parent_order_id'))
                ->whereIn('store_id', $candidateStoreIds)
                ->selectRaw('store_id, COUNT(*) as total_orders, SUM(CASE WHEN order_status = "delivered" THEN 1 ELSE 0 END) as delivered_orders, SUM(CASE WHEN order_status = "canceled" THEN 1 ELSE 0 END) as canceled_orders')
                ->groupBy('store_id');

            $moduleType = $moduleId ? app(ModuleService::class)->findTypeById($moduleId) : null;
            if ($moduleType === 'service' && service_addon_active()) {
                $reviewStats = DB::table('service_reviews')
                    ->where('status', 1)
                    ->whereIn('store_id', $candidateStoreIds)
                    ->selectRaw('store_id, COALESCE(AVG(rating), 0) as avg_rating')
                    ->groupBy('store_id');
            } else {
                $reviewStats = DB::table('reviews')
                    ->join('items', 'items.id', '=', 'reviews.item_id')
                    ->where('reviews.status', 1)
                    ->whereIn('items.store_id', $candidateStoreIds)
                    ->selectRaw('items.store_id, COALESCE(AVG(reviews.rating), 0) as avg_rating')
                    ->groupBy('items.store_id');
            }

            $stores = Store::withoutGlobalScopes()
                ->select('stores.id', 'stores.name', 'stores.logo', 'stores.created_at')
                ->when(! $countOnly, function ($query) {
                    $query->with(['storage' => function ($storageQuery) {
                        $storageQuery->where('key', 'logo')->select('id', 'data_type', 'data_id', 'key', 'value');
                    }, 'translations' => function ($translationQuery) {
                        $translationQuery->where('locale', app()->getLocale());
                    }]);
                })
                ->addSelect(DB::raw('COALESCE(order_stats.total_orders, 0) as total_orders'))
                ->addSelect(DB::raw('COALESCE(review_stats.avg_rating, 0) as avg_rating'))
                ->leftJoin('store_configs', 'store_configs.store_id', '=', 'stores.id')
                ->leftJoin('modules', 'modules.id', '=', 'stores.module_id')
                ->joinSub($orderStats, 'order_stats', function ($join) {
                    $join->on('order_stats.store_id', '=', 'stores.id');
                })
                ->joinSub($reviewStats, 'review_stats', function ($join) {
                    $join->on('review_stats.store_id', '=', 'stores.id');
                })
                ->when($moduleId, function ($query) use ($moduleId) {
                    $query->where('modules.id', $moduleId);
                })
                ->where(function ($query) {
                    $query->whereNull('store_configs.id')
                        ->orWhere('store_configs.verified_seller', '!=', 1);
                })
                ->where('stores.created_at', '<=', $createdBefore)
                ->whereRaw('COALESCE(order_stats.total_orders, 0) >= ?', [$minimumOrders])
                ->whereRaw('COALESCE(review_stats.avg_rating, 0) >= ?', [$minimumRating])
                ->whereRaw('COALESCE((order_stats.delivered_orders / NULLIF(order_stats.delivered_orders + order_stats.canceled_orders, 0)) * 100, 0) >= ?', [$minimumSuccessRate]);

            if ($countOnly) {
                return $stores->count('stores.id');
            }

            return $stores->get()->map(function ($store) {
                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'logo_full_url' => Helpers::get_full_url('store', $store->logo, $store->storage->pluck('value')->first() ?? 'public'),
                    'total_orders' => (int) $store->total_orders,
                    'avg_rating' => (float) $store->avg_rating,
                ];
            });
        };

        // The list screens only show a recommendation, so they never wait; "give the badge to all"
        // acts on the list, so it does.
        return $this->cachedWithoutWaiting('verified_seller', $context, [3600, 86400], $compute, $countOnly ? 0 : collect(), $waitForResult);
    }

    public function getVerifiedSellerEligibleProviders(bool $countOnly = false, ?string $moduleId = null, bool $waitForResult = false): mixed
    {
        $config = config('verified_seller.providers', []);
        $minimumTrips = (int) ($config['minimum_total_trips'] ?? 10);
        $minimumRating = (float) ($config['minimum_avg_rating'] ?? 2);
        $minimumSuccessRate = (float) ($config['minimum_success_rate'] ?? 40);
        $minimumAccountAgeMonths = (int) ($config['minimum_account_age_months'] ?? 3);
        $context = ['providers', app()->getLocale(), $countOnly, $moduleId ?? 'all', $minimumTrips, $minimumRating, $minimumSuccessRate, $minimumAccountAgeMonths];

        $compute = function () use ($countOnly, $moduleId) {
            @set_time_limit(300);

            $config = config('verified_seller.providers', []);
            $minimumTrips = (int) ($config['minimum_total_trips'] ?? 10);
            $minimumRating = (float) ($config['minimum_avg_rating'] ?? 2);
            $minimumSuccessRate = (float) ($config['minimum_success_rate'] ?? 40);
            $minimumAccountAgeMonths = (int) ($config['minimum_account_age_months'] ?? 3);

            $tripStats = DB::table('trips')
                ->selectRaw('provider_id, COUNT(*) as total_trips, SUM(CASE WHEN trip_status = "completed" THEN 1 ELSE 0 END) as completed_trips, SUM(CASE WHEN trip_status = "canceled" THEN 1 ELSE 0 END) as canceled_trips')
                ->when($moduleId, function ($query) use ($moduleId) {
                    $query->where('module_id', $moduleId);
                })
                ->groupBy('provider_id');

            $reviewStats = DB::table('vehicle_reviews')
                ->where('status', 1)
                ->selectRaw('provider_id, COALESCE(AVG(rating), 0) as avg_rating')
                ->when($moduleId, function ($query) use ($moduleId) {
                    $query->where('module_id', $moduleId);
                })
                ->groupBy('provider_id');

            $stores = Store::withoutGlobalScopes()
                ->where('stores.status', 1)
                ->select('stores.id', 'stores.name', 'stores.logo', 'stores.created_at')
                ->when(! $countOnly, function ($query) {
                    $query->with(['storage' => function ($storageQuery) {
                        $storageQuery->where('key', 'logo')->select('id', 'data_type', 'data_id', 'key', 'value');
                    }]);
                })
                ->addSelect(DB::raw('COALESCE(trip_stats.total_trips, 0) as total_trips'))
                ->addSelect(DB::raw('COALESCE(review_stats.avg_rating, 0) as avg_rating'))
                ->leftJoin('store_configs', 'store_configs.store_id', '=', 'stores.id')
                ->leftJoin('modules', 'modules.id', '=', 'stores.module_id')
                ->joinSub($tripStats, 'trip_stats', function ($join) {
                    $join->on('trip_stats.provider_id', '=', 'stores.id');
                })
                ->joinSub($reviewStats, 'review_stats', function ($join) {
                    $join->on('review_stats.provider_id', '=', 'stores.id');
                })
                ->when($moduleId, function ($query) use ($moduleId) {
                    $query->where('modules.id', $moduleId);
                })
                ->where(function ($query) {
                    $query->whereNull('store_configs.id')
                        ->orWhere('store_configs.verified_seller', '!=', 1);
                })
                ->where('stores.created_at', '<=', now()->subMonths($minimumAccountAgeMonths))
                ->whereRaw('COALESCE(trip_stats.total_trips, 0) >= ?', [$minimumTrips])
                ->whereRaw('COALESCE(review_stats.avg_rating, 0) >= ?', [$minimumRating])
                ->whereRaw('COALESCE((trip_stats.completed_trips / NULLIF(trip_stats.completed_trips + trip_stats.canceled_trips, 0)) * 100, 0) >= ?', [$minimumSuccessRate]);

            if ($countOnly) {
                return $stores->count('stores.id');
            }

            return $stores->get()->map(function ($store) {
                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'logo_full_url' => Helpers::get_full_url('store', $store->logo, $store->storage->pluck('value')->first() ?? 'public'),
                    'total_trips' => (int) $store->total_trips,
                    'avg_rating' => (float) $store->avg_rating,
                ];
            });
        };

        // The list screens only show a recommendation, so they never wait; "give the badge to all"
        // acts on the list, so it does.
        return $this->cachedWithoutWaiting('verified_seller', $context, [3600, 86400], $compute, $countOnly ? 0 : collect(), $waitForResult);
    }

    private function scopeToCurrentModule($query, $zone_id)
    {
        $moduleData = config('module.current_module_data');

        $query->whereHas('zone.modules', function ($query) use ($moduleData) {
            $query->where('modules.id', $moduleData['id']);
        })->module($moduleData['id']);

        if (! $moduleData['all_zone_service']) {
            $query->whereIn('zone_id', json_decode($zone_id, true));
        }

        return $query;
    }

    private function applyClosedAndUnavailableSort($query, array $sortSettings)
    {
        if ($sortSettings['temp_closed'] == 'remove') {
            $query = $query->where('active', '>', 0);
        } elseif ($sortSettings['temp_closed'] == 'last') {
            $query = $query->orderByDesc('active');
        }

        if ($sortSettings['unavailable'] == 'remove') {
            $query = $query->openNow();
        } elseif ($sortSettings['unavailable'] == 'last') {
            $query = $query->orderBy('open', 'desc');
        }

        return $query;
    }

    private function paginatedStorePayload($paginator, $limit, $offset): array
    {
        return [
            'total_size' => $paginator->total(),
            'limit' => $limit ?? 50,
            'offset' => $offset ?? 1,
            'stores' => $paginator->items(),
        ];
    }

    public function hasOrderAllowance($store): bool
    {
        if ($store->store_business_model === 'commission') {
            return true;
        }

        $subscription = $store->store_sub;

        return $subscription
            && ($subscription->max_order === 'unlimited' || (int) $subscription->max_order > 0);
    }

    /**
     * The vendor's own stores, for the two business-level screens that list them.
     *
     * Global scopes are dropped for the same reason as OrderService::storeCardCounts(): these are
     * the vendor's stores, which may sit in several zones, and ZoneScope would hide the ones
     * outside whatever zone the request resolved to.
     *
     * The two screens take different shapes -- one lists approved stores with their plan and order
     * counts, the other the pending and denied ones by tab -- so they are two methods rather than a
     * query builder handed back to a controller to finish.
     */
    public function approvedListForVendor(mixed $vendorId, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->vendorOwnedQuery($vendorId, $search)
            ->where('approval_status', Store::APPROVAL_APPROVED)
            ->with(['store_sub_update_application.package'])
            ->withCount(['orders'])
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * The vendor's stores still waiting for the admin.
     *
     * Pending only. A denied store cannot be sent back for review (settled 2026-11-01), so there
     * is nothing the vendor can do with it and it is not listed to them at all (Vendor-23). Its
     * details page still opens -- that is where the admin's reason is read.
     */
    public function approvalRequestListForVendor(mixed $vendorId, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->vendorOwnedQuery($vendorId, $search)
            ->where('approval_status', Store::APPROVAL_PENDING)
            ->latest()
            ->paginate($perPage)
            ->withQueryString();
    }

    private function vendorOwnedQuery(mixed $vendorId, ?string $search)
    {
        return Store::withoutGlobalScopes()
            ->with(['module', 'zone', 'translations', 'storage', 'storeConfig'])
            ->where('vendor_id', $vendorId)
            ->when($search, fn ($query, $term) => $query->where('name', 'like', "%{$term}%"));
    }

    /** Every commission store suspended when the commission model is switched off. */
    public function suspendCommissionStores(): void
    {
        Store::where('store_business_model', 'commission')
            ->update(['store_business_model' => 'unsubscribed', 'status' => 0]);
    }

    /** Every store moved to commission when the subscription model is switched off. */
    public function moveAllToCommission(): void
    {
        Store::query()->update(['store_business_model' => 'commission']);
    }

    /**
     * The recommended-store screen's list: stores of one module that have not been removed from
     * the recommended list, searchable by name and by any translation of it.
     */
    public function adminRecommendedListQuery(mixed $moduleId, ?string $search, array $key)
    {
        return Store::withStorage()->withcount(['orders', 'items'])->with('storeConfig', 'zone:id,name')
            ->where('module_id', $moduleId)
            ->whereHas('storeConfig', function ($q) {
                $q->where('is_recommended_deleted', 0);
            })
            ->when($search, function ($q) use ($key) {
                $q->where(function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->where('name', 'like', "%{$value}%");
                    }
                    $query->orWhereHas('translations', function ($query) use ($key) {
                        $query->where(function ($q) use ($key) {
                            foreach ($key as $value) {
                                $q->where('value', 'like', "%{$value}%");
                            }
                        });
                    });
                });
            });
    }

    /** The picker above that list: six candidates of one module, optionally hiding the recommended. */
    public function adminRecommendedCandidates(mixed $moduleId, ?string $name, bool $excludeRecommended): mixed
    {
        return Store::withStorage()->withcount(['orders', 'items'])
            ->where('module_id', $moduleId)
            ->when($excludeRecommended, function ($q) {
                $q->whereDoesntHave('storeConfig', function ($sub) {
                    $sub->where('is_recommended', 1)->where('is_recommended_deleted', 0);
                });
            })
            ->search($name, ['translations' => 'value'])
            ->take(6)
            ->get();
    }

    /** The stores already picked, by id, for the chips beside that picker. */
    public function adminRecommendedSelected(array $ids, mixed $moduleId): mixed
    {
        return Store::withStorage()->whereIn('id', $ids)->where('module_id', $moduleId)
            ->get(['id', 'name', 'rating', 'logo']);
    }

    /**
     * One store by id, with only the model's own default loads.
     *
     * **Not** `find()`, which goes through `findWithRelations()` and eager-loads a set the admin
     * screens using this do not read.
     */
    public function adminFind(mixed $storeId, array $columns = ['*']): ?Store
    {
        return Store::select($columns)->find($storeId);
    }

    /** One store with its vendor, for the three store-wise transaction exports. */
    public function adminFindWithVendor(mixed $storeId): ?Store
    {
        return Store::with('vendor')->find($storeId);
    }

    /** One store, or a 404 -- what the featured and application screens answer for a bad id. */
    public function adminFindOrFail(mixed $storeId): Store
    {
        return Store::findOrFail($storeId);
    }

    /**
     * The stores behind a bulk action, by id.
     *
     * `$relations` is not optional decoration: these come back as a collection, which the
     * lazy-loading guard does not exempt, so anything the caller -- or an event listener it
     * triggers -- reads off each store has to be loaded here (D-96).
     */
    public function adminFindMany(array $storeIds, array $relations = []): mixed
    {
        return Store::with($relations)->whereIn('id', $storeIds)->get();
    }

    /** One store with its vendor, or a 404 -- the schedule writes need both and must not guess. */
    public function adminFindWithVendorOrFail(mixed $storeId): Store
    {
        return Store::with('vendor')->findOrFail($storeId);
    }

    /**
     * The row the admin edit form renders: translations raw, with the `translate` scope off, and
     * the vendor, zone and module logos the form shows. A missing id is a 404, as it was.
     */
    public function adminEditableRow(mixed $storeId): Store
    {
        return Store::withoutGlobalScope('translate')->withStorage()
            ->with(['translations', 'vendor.storage', 'zone', 'module.storage'])
            ->findOrFail($storeId);
    }

    /** The id/name pairs behind a multi-select filter chip row. */
    public function adminSelectedNames(array $storeIds): mixed
    {
        return Store::whereIn('id', $storeIds)->get(['id', 'name']);
    }

    /** One store with its logo, or a 404 -- the disbursement view screen's store filter. */
    public function adminFindWithStorageOrFail(mixed $storeId): Store
    {
        return Store::withStorage()->findOrFail($storeId);
    }

    /** Stores as id/name for the ids given, for a picker that shows what was selected. */
    public function idNameByIds($ids)
    {
        return Store::whereIn('id', $ids)->get(['id', 'name']);
    }

    /** A store with the relations its detail tab needs, or a 404. */
    public function findForDetailsOrFail($tab, $store_id)
    {
        return Store::withStorage()->when($tab == 'meta-data', function ($query) {
            $query->withoutGlobalScope('translate')->with('translations');
        })->when($tab == 'discount', function ($query) {
            $query->with('discount');
        })->when($tab == 'settings', function ($query) {
            $query->with('schedules');
        })->with(['vendor.storage', 'vendor.wallet', 'zone', 'module.storage', 'store_sub_update_application', 'store_sub_update_application.package', 'store_sub.package'])->findOrFail($store_id);
    }

    /** Store counts (total, active, inactive, recent) of the module being worked in. */
    public function moduleStoreCounts()
    {
        return Store::selectRaw("
        SUM(CASE WHEN approval_status = 'approved' THEN 1 ELSE 0 END) as total_store,

        SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as active_stores,

        SUM(CASE WHEN status = 0 AND approval_status = 'approved' THEN 1 ELSE 0 END) as inactive_stores,

        SUM(CASE WHEN created_at >= ? AND approval_status = 'approved' THEN 1 ELSE 0 END) as recent_stores
        ", [now()->subDays(30)->toDateTimeString()])
            ->where('module_id', Config::get('module.current_module_id'))
            ->first();
    }

    /** Approved stores for the vendor list: filtered, searched, with their relations. */
    public function approvedListForPage($zone_id, $module_id, $request, $key, $type)
    {
        return Store::withStorage()->with(['vendor', 'module', 'zone:id,name', 'package:id,package_name', 'store_sub_update_application.package:id,package_name'])->approved()
            ->when(is_numeric($zone_id), function ($query) use ($zone_id) {
                return $query->where('zone_id', $zone_id);
            })
            ->when(is_numeric($module_id), function ($query) use ($request) {
                return $query->module($request->query('module_id'));
            })
            ->when($request['search'], function ($query) use ($key, $request) {
                return $query->where(function ($query) use ($key) {
                    $query->orWhereHas('vendor', function ($q) use ($key) {
                        $q->where(function ($q) use ($key) {
                            foreach ($key as $value) {
                                $q->orWhere('f_name', 'like', "%{$value}%")
                                    ->orWhere('l_name', 'like', "%{$value}%")
                                    ->orWhere('email', 'like', "%{$value}%")
                                    ->orWhere('phone', 'like', "%{$value}%");
                            }
                        });
                    })->orWhere(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('name', 'like', "%{$value}%")
                                ->orWhere('email', 'like', "%{$value}%")
                                ->orWhere('phone', 'like', "%{$value}%");
                        }
                    });
                })->orderByRaw('FIELD(name, ?) DESC', [$request->search]);
            })
            ->module(Config::get('module.current_module_id'))
            ->type($type)->latest()->paginate(config('default_pagination'));
    }

    /** Stores of one approval status for the requests list: filtered and searched. */
    public function listByApprovalStatus($storeApproveStatus, $zone_id, $module_id, $request, $search_by, $key, $type)
    {
        return Store::withStorage()->with(['vendor:id,f_name,l_name,email,status,approval_status,rejection_note', 'zone:id,name', 'package:id,package_name', 'store_sub_update_application.package:id,package_name'])
            ->where('approval_status', $storeApproveStatus)
            ->when(is_numeric($zone_id), function ($query) use ($zone_id) {
                return $query->where('zone_id', $zone_id);
            })
            ->when(is_numeric($module_id), function ($query) use ($request) {
                return $query->module($request->query('module_id'));
            })
            ->when($search_by, function ($query) use ($key) {
                return $query->where(function ($query) use ($key) {
                    $query->orWhereHas('vendor', function ($q) use ($key) {
                        $q->where(function ($q) use ($key) {
                            foreach ($key as $value) {
                                $q->orWhereAny(['f_name', 'l_name', 'email', 'phone'], 'like', "%{$value}%");
                            }
                        });
                    })->orWhere(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhereAny(['name', 'email', 'phone'], 'like', "%{$value}%");
                        }
                    });
                });
            })
            ->module(Config::get('module.current_module_id'))
            ->type($type)->latest()->paginate(config('default_pagination'));
    }

    /** Approved stores for the export: filtered and searched. */
    public function approvedListForExport($zone_id, $module_id, $request, $key)
    {
        return Store::approved()
            ->when(is_numeric($zone_id), function ($query) use ($zone_id) {
                return $query->where('zone_id', $zone_id);
            })
            ->when(is_numeric($module_id), function ($query) use ($request) {
                return $query->module($request->query('module_id'));
            })
            ->when($request['search'], function ($query) use ($key) {
                return $query->where(function ($query) use ($key) {
                    $query->orWhereHas('vendor', function ($q) use ($key) {
                        $q->where(function ($q) use ($key) {
                            foreach ($key as $value) {
                                $q->orWhere('f_name', 'like', "%{$value}%")
                                    ->orWhere('l_name', 'like', "%{$value}%")
                                    ->orWhere('email', 'like', "%{$value}%")
                                    ->orWhere('phone', 'like', "%{$value}%");
                            }
                        });
                    })->orWhere(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('name', 'like', "%{$value}%")
                                ->orWhere('email', 'like', "%{$value}%")
                                ->orWhere('phone', 'like', "%{$value}%");
                        }
                    });
                });
            })
            ->module(Config::get('module.current_module_id'))
            ->with('vendor', 'module')
            ->orderBy('id', 'DESC')
            ->withCount(['items', 'pharmacyStoreItems as pharmacy_items_count' => fn ($listing) => $listing->where('status', 1), 'trips', 'orders as store_orders_count' => fn ($query) => $query->StoreOrder()])
            ->when($request->is_rental == 1, fn ($query) => $query->withCount('vehicles')->withAvg('vehicle_reviews', 'rating'));
    }

    /** Stores as id/name/zone/module for a picker, minus hidden module types and excluded ids. */
    public function pickerOptions($hiddenModuleTypes, $zone_ids, $exclude_ids, $request)
    {
        return Store::translateOnly('name')
            ->select('stores.id', 'stores.name', 'stores.zone_id', 'stores.module_id')
            ->with([
                'storeConfig',
                'zone' => fn ($query) => $query->select('id', 'name')->translateOnly('name'),
            ])
            ->when(! empty($hiddenModuleTypes), function ($query) use ($hiddenModuleTypes) {
                $query->whereHas('module', function ($q) use ($hiddenModuleTypes) {
                    $q->whereNotIn('module_type', $hiddenModuleTypes);
                });
            })
            ->when($zone_ids, function ($query) use ($zone_ids) {
                $query->whereIn('stores.zone_id', $zone_ids);
            })
            ->when($exclude_ids, function ($query) use ($exclude_ids) {
                $query->whereNotIn('stores.id', $exclude_ids);
            })
            ->when($request->module_id, function ($query) use ($request) {
                $query->where('module_id', $request->module_id);
            })
            ->when($request->show_active == 1, function ($query)  {
                $query->active();
            })
            ->when($request->module_type, function ($query) use ($request) {
                $query->whereHas('module', function ($q) use ($request) {
                    $q->where('module_type', $request->module_type);
                });
            })
            ->where('stores.name', 'like', '%'.$request->q.'%')
            ->limit(8)->get()
            ->map(function ($store) {
                return [
                    'id' => $store->id,
                    'text' => $store->name.' ('.$store->zone?->name.')',
                    'verified' => $store->verified_seller,
                ];
            });
    }

    /** Stores with an active vendor as id/name/zone, optionally limited to zones, for a picker. */
    public function pickerOptionsByZone($zone_ids, $request)
    {
        return Store::translateOnly('name')
            ->without('storeConfig')
            ->select('id', 'name', 'zone_id')
            ->with(['zone' => fn ($query) => $query->select('id', 'name')->translateOnly('name')])
            ->wherehas('vendor', function ($query) {
                $query->where('status', 1);
            })
            ->when(count($zone_ids) > 0, function ($query) use ($zone_ids) {
                $query->whereIn('zone_id', $zone_ids);
            })
            ->when($request->module_id, function ($query) use ($request) {
                $query->where('module_id', $request->module_id);
            })
            ->whereHas('module', function ($q) {
                $q->where('module_type', 'rental');
            })
            ->where('name', 'like', '%'.$request->q.'%')
            ->limit(8)
            ->get()
            ->map(function ($store) {
                return [
                    'id' => $store->id,
                    'text' => $store->name.' ('.$store->zone?->name.')',
                ];
            });
    }

    /** A rental store's trip transactions, newest first. */
    public function tripTransactionsOf($store)
    {
        return TripTransaction::where('provider_id', $store->id)->latest()->get();
    }

    /** An active store with the relations the POS screen needs, or null. */
    public function findActiveForPos($store_id)
    {
        return Store::active()->withStorage()->with([
            'store_sub',
            'discount',
            'happyHourEnrollments' => fn ($query) => $query->approved()->with('happyHour.dates'),
        ])->find($store_id);
    }

    /** An active store with its discount, or null. */
    public function findActiveWithDiscount($id)
    {
        return Store::active()->with('discount')->find($id);
    }

    /** One store or null. */
    public function findStoreById($id)
    {
        return Store::find($id);
    }

    /** A store with its subscription, or null. */
    public function findWithSubscription($id)
    {
        return Store::with('store_sub')->find($id);
    }

    /** A store with what the POS tax and delivery recompute needs, or null. */
    public function findForRecompute($id)
    {
        return Store::with(['module', 'discount', 'happyHourEnrollments' => fn ($query) => $query->approved()->with('happyHour.dates')])->find($id);
    }

    /** A store with its subscription, or null. */
    public function findWithSubscriptionViaQuery($id)
    {
        return Store::query()->with('store_sub')->find($id);
    }

    /** A store with its zone, or null. */
    public function findWithZoneRelation($id)
    {
        return Store::with('zone')->find($id);
    }

    /** One store with its config, or a 404. */
    public function findWithConfigOrFail($id)
    {
        return Store::with('storeConfig')->findOrFail($id);
    }

    /** A store name and zone, or null. */
    public function nameAndZoneOfStore($request)
    {
        return Store::where('id', $request->store_id)->select(['name', 'zone_id'])->first();
    }

    /** The name of a store, or a 404. */
    public function nameOfStoreOrFail($id)
    {
        return Store::findOrFail($id)?->name;
    }

    /** The module type of a store, or null. */
    public function moduleTypeOfStore($id)
    {
        return Store::find($id)?->module_type;
    }

    /** ERP feed: one page of stores with module, zone and vendor. */
    public function erpStorePage($perPage)
    {
        return Store::withoutGlobalScopes()
            ->with(['module:id,module_name', 'zone:id,name', 'vendor:id,f_name,l_name,email,phone'])
            ->select([
                'id', 'name', 'phone', 'email', 'logo', 'cover_photo',
                'address', 'latitude', 'longitude',
                'module_id', 'zone_id', 'vendor_id',
                'comission', 'status', 'active',
                'rating', 'total_order', 'order_count',
                'created_at',
            ])
            ->orderBy('id')
            ->paginate($perPage);
    }

    /** ERP feed: one store with module, zone and vendor, or a 404. */
    public function erpFindStore($id)
    {
        return Store::withoutGlobalScopes()
            ->with(['module:id,module_name', 'zone:id,name', 'vendor:id,f_name,l_name,email,phone'])
            ->findOrFail($id);
    }

    /** ERP feed: the total, approved and pending store counts in one row. */
    public function erpStoreCounts()
    {
        return Store::withoutGlobalScopes()
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS approved, SUM(CASE WHEN status <> 1 OR status IS NULL THEN 1 ELSE 0 END) AS pending')
            ->first();
    }

    /** Vendor app home: every store the vendor can reach that is not denied, newest first or by name. */
    public function vendorAppMyStores($sortByName)
    {
        return Store::withoutGlobalScopes()->with(['module:id,module_name,module_type', 'translations', 'storage', 'storeConfig'])
            ->whereIn('id', \App\Support\Vendor\StoreContext::accessibleStoreIds())
            ->where('approval_status', '!=', Store::APPROVAL_DENIED)
            ->when($sortByName, fn ($query) => $query->orderBy('name'), fn ($query) => $query->latest())
            ->get();
    }

    /** Vendor app store list: pending or approved stores the vendor can reach, searched by name, one page. */
    public function vendorAppStoresPage($requested, $searchTerm, $perPage, $page)
    {
        return Store::withoutGlobalScopes()->with(['module:id,module_name,module_type', 'translations', 'storage', 'storeConfig'])
            ->whereIn('id', StoreContext::accessibleStoreIds())
            ->when($requested,
                fn ($query) => $query->where('approval_status', Store::APPROVAL_PENDING),
                fn ($query) => $query->where('approval_status', Store::APPROVAL_APPROVED))
            ->when($searchTerm, fn ($query, $search) => $query->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate($perPage, ['*'], 'page', $page);
    }

    /** One store with module, translations and storage, or a 404. */
    public function vendorAppFindStore($id)
    {
        return Store::withoutGlobalScopes()->with(['module', 'translations', 'storage'])->findOrFail($id);
    }

    /** A store with its module id and type, or null. */
    public function findStoreWithModuleType($id)
    {
        return \App\Models\Store::with('module:id,module_type')->find($id);
    }

    /**
     * A cached value the admin never waits for, unless $wait. Fresh (younger than $ttl[0]):
     * served. Stale: served, and rebuilt after the response. Missing: $whileBuilding now, built
     * after the response -- or, with $wait, built inline and cached. Entries live $ttl[1] seconds.
     * A variant of AdminDashboardService::cachedWithoutWaiting(); if a third caller appears, move it
     * into ApiCache. The illuminate:cache:flexible:* names are framework-internal (Laravel 12) --
     * re-check them on a framework upgrade.
     */
    private function cachedWithoutWaiting(string $group, mixed $context, array $ttl, callable $compute, mixed $whileBuilding, bool $wait = false): mixed
    {
        if (! ApiCache::enabled()) {
            return $compute();
        }

        $store = ApiCache::store();
        $key = ApiCache::key($group, $context);
        $stamp = "illuminate:cache:flexible:created:{$key}";
        $cached = $store->many([$key, $stamp]);
        $value = $cached[$key];
        $created = $cached[$stamp];

        // Fresh: served from this one read. Handing it to flexible() instead would read again and
        // compute inline if the entry expired in between -- the one way a request could still wait.
        if ($value !== null && $created !== null && $created + $ttl[0] > now()->getTimestamp()) {
            return $value;
        }

        // A caller that acts on the result builds a missing value inline (and caches it); a stale
        // one is served like everywhere else and refreshed after the response.
        if ($wait && $value === null) {
            $value = $compute();
            $store->putMany([$key => $value, $stamp => now()->getTimestamp()], $ttl[1]);

            return $value;
        }

        // Stale or missing: rebuilt after the response, one build at a time under flexible()'s own
        // lock name, and skipped when another build has finished since this request read the stamp.
        // A store without locks (APC) just builds.
        $build = function () use ($store, $key, $stamp, $created, $ttl, $compute) {
            if ($store->get($stamp) !== $created) {
                return;
            }

            $store->putMany([$key => $compute(), $stamp => now()->getTimestamp()], $ttl[1]);
        };
        defer(fn () => $store->getStore() instanceof LockProvider
            ? $store->getStore()->lock("illuminate:cache:flexible:lock:{$key}", self::BUILD_LOCK_TTL)->get($build)
            : $build(), "cached_without_waiting:{$key}");

        // Stale, or written by remember() without a stamp: still right, so serve it meanwhile.
        return $value ?? $whileBuilding;
    }
}
