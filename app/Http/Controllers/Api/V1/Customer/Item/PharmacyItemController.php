<?php

namespace App\Http\Controllers\Api\V1\Customer\Item;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Customer\Item\ItemCategoryIdsRequest;
use App\Http\Requests\Customer\Item\ItemSearchRequest;
use App\Http\Resources\Common\Item\ItemDetailResource;
use App\Http\Resources\Common\Item\ItemListResource;
use App\Http\Resources\Common\Item\ItemOfferResource;
use App\Http\Resources\Common\Item\ItemResource;
use App\Http\Resources\Common\Store\StoreDetailResource;
use App\Http\Resources\Customer\Item\CategorySummaryResource;
use App\Http\Resources\Customer\Item\StoreCategoryItemResource;
use App\Services\Customer\PersonalizationService;
use App\Services\Item\CategoryService;
use App\Services\Item\ItemService;
use App\Services\Item\PharmacyItemService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Search\RecentSearchService;
use App\Services\Search\SearchLogService;
use App\Services\Store\StoreCategoryService;
use App\Services\Store\StoreService;
use App\Traits\Api\ApiRequestContextTrait;
use App\Traits\Api\ItemListFiltersTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\Customer\VisitorLogService;
use App\Support\JsonArray;

class PharmacyItemController extends BaseApiController
{
    use ApiRequestContextTrait;
    use ItemListFiltersTrait;

    private const MAX_SEARCH_CATEGORIES = 100;

    public function __construct(
        private readonly PharmacyItemService $pharmacyItemService,
        private readonly PharmacyStoreItemService $pharmacyStoreItemService,
        private readonly ItemService $itemService,
        private readonly StoreService $storeService,
    ) {
    }

    public function latest(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['sort' => 'latest']);
    }

    public function recommended(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['recommended' => true]);
    }

    public function organic(Request $request): JsonResponse
    {
        return $this->emptyListResponse($request);
    }

    public function suggested(Request $request): JsonResponse
    {
        if (! $this->storeId($request)) {
            return $this->emptyListResponse($request);
        }

        return $this->listResponse(
            request: $request,
            filters: ['recommended' => $request->boolean('recommended'), 'sort' => 'popular'],
            withCategories: false,
        );
    }

    public function relatedStoreItems(Request $request, mixed $item_id): JsonResponse
    {
        $item = $this->pharmacyItemService->customerQuery($this->applyZoneIds($request), $this->moduleId())->find($item_id);

        if (! $item) {
            return $this->responseFormatter(config('response.default_404'), errors: [
                ['code' => 'product-001', 'message' => translate('No data found')],
            ]);
        }

        if (! $this->storeId($request)) {
            return $this->emptyListResponse($request);
        }

        return $this->listResponse($request, ['except_id' => $item->id, 'prefer_category_id' => $item->category_id], withCategories: false);
    }

    public function offerItems(Request $request): JsonResponse
    {
        $items = $this->customerList($request, ['discounted' => true, 'category_ids' => $this->categoryIds($request)]);

        return $this->responseFormatter(config('response.default_200'), [
            'data' => ItemOfferResource::collection($this->itemService->loadListRelations($items->items())),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    public function recentOrdered(Request $request): JsonResponse
    {
        $zoneIds = $this->applyZoneIds($request);
        $items = $this->pharmacyItemService->getCustomerRecentOrdered($zoneIds, $this->moduleId(), auth('api')->id(), $this->pageParams($request));

        $this->pharmacyStoreItemService->applyZonePrices($items->items(), $zoneIds, $this->moduleId());

        return $this->responseFormatter(config('response.default_200'), [
            'data' => $this->listData($request, $items),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    public function customerSuggested(Request $request): JsonResponse
    {
        $items = $this->customerList($request, [
            'category_ids' => JsonArray::decode($request->user()?->interest),
            'sort' => 'popular',
        ]);

        return $this->responseFormatter(config('response.default_200'), [
            'data' => ItemResource::collection($this->itemService->loadListRelations($items->items())),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    public function commonConditions(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['has_condition' => true], withCategories: false);
    }

    public function storePopularItems(Request $request, mixed $id): JsonResponse
    {
        return $this->listResponse($request, ['store_id' => $this->resolveStoreId($id), 'sort' => 'popular'], withCategories: false);
    }

    public function storeCategoryItems(Request $request): JsonResponse
    {
        $storeId = $this->storeId($request);
        $filters = $this->listFilters($request, ['store_id' => $storeId]);
        $counts = [];
        $byStoreCategory = false;

        if ($storeId && app(StoreCategoryService::class)->featureEnabled()) {
            $counts = array_filter($this->pharmacyItemService->getCustomerGroupCounts($filters, byStoreCategory: true), fn ($group) => (int) $group > 0, ARRAY_FILTER_USE_KEY);
            $byStoreCategory = $counts !== [];
        }

        if ($storeId && ! $byStoreCategory) {
            $counts = $this->pharmacyItemService->getCustomerGroupCounts($filters, byStoreCategory: false);
        }

        $categories = $byStoreCategory
            ? app(StoreCategoryService::class)->getActiveForStore($storeId)->whereIn('id', array_keys($counts))
            : collect(app(CategoryService::class)->getByIdsWithStorage(array_keys($counts)));
        $items = $storeId ? $this->customerList($request, ['store_id' => $storeId]) : new LengthAwarePaginator([], 0, $this->perPage($request), $this->page($request));
        $buckets = collect($items->items())->groupBy(fn ($item) => (int) ($byStoreCategory ? $item->store_category_id : $item->top_category_id));
        $grouped = [];

        foreach ($categories->sortBy('name') as $category) {
            if ($buckets->has($category->id)) {
                $grouped[(string) $category->id] = StoreCategoryItemResource::collection($this->itemService->loadListRelations($buckets->get($category->id)->all()))->resolve();
            }
        }

        return $this->responseFormatter(config('response.default_200'), [
            'total_size' => array_sum($counts),
            'limit' => $items->perPage(),
            'offset' => $items->currentPage(),
            'category_source' => $byStoreCategory ? 'store_category' : 'main_category',
            'categories' => $categories->sortBy('name')->map(fn ($category) => (new CategorySummaryResource($category, $counts[$category->id] ?? 0))->resolve())->values()->all(),
            'category_wise_items' => (object) $grouped,
        ]);
    }

    public function newArrivals(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['sort' => 'latest']);
    }

    public function popular(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['sort' => 'popular']);
    }

    public function mostReviewed(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['sort' => 'most_reviewed', 'reviewed' => true]);
    }

    public function topRated(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['sort' => 'top_rated']);
    }

    public function discounted(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['discounted' => true]);
    }

    public function recentlyViewed(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['sort' => 'viewed']);
    }

    public function featuredItems(Request $request): JsonResponse
    {
        $items = $this->customerList($request, ['featured' => true]);

        return $this->responseFormatter(config('response.default_200'), [
            'data' => ItemResource::collection($this->itemService->loadListRelations($items->items())),
            'pagination' => $this->paginateFormatter($items),
            'categories' => app(CategoryService::class)->getBasicActiveByIds(collect($items->items())->pluck('category_id')->unique()->values()->all()),
        ]);
    }

    public function basic(Request $request): JsonResponse
    {
        return $this->listResponse($request, ['sort' => 'popular', 'basic' => true]);
    }

    public function search(ItemSearchRequest $request): JsonResponse
    {
        $filters = ['search' => $request->input('name'), 'category_ids' => $this->categoryIds($request)];
        $items = $this->customerList($request, $filters, withStores: true);
        $userId = auth('api')->id();

        if ($userId) {
            app(RecentSearchService::class)->record([
                'user_id' => $userId,
                'keyword' => $request->input('name'),
                'route_uri' => $request->path(),
                'route_full_url' => $request->fullUrl(),
            ]);
            app(PersonalizationService::class)->recordSearchAction($userId, $request->input('name'), $this->moduleId());
        }

        app(SearchLogService::class)->log(
            keyword: (string) $request->input('name'),
            userId: $userId,
            guestId: $userId ? null : ($request->input('guest_id') ?? $request->header('guestId')),
            moduleId: $this->moduleId(),
            zoneId: (string) $request->header('zoneId'),
            resultCount: (int) $items->total(),
        );

        return $this->responseFormatter(config('response.default_200'), [
            'data' => $this->listData($request, $items),
            'categories' => app(CategoryService::class)->getSearchTree(
                $this->pharmacyItemService->getCustomerCategoryIds($this->listFilters($request, $filters)), self::MAX_SEARCH_CATEGORIES,
            ),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    public function searchSuggestions(ItemSearchRequest $request): JsonResponse
    {
        $items = $this->pharmacyItemService->getCustomerSuggestions(
            $this->applyZoneIds($request), $this->moduleId(), $request->input('name'), $this->pageParams($request),
        );

        return $this->responseFormatter(config('response.default_200'), [
            'data' => $items->items(),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    public function index(ItemCategoryIdsRequest $request): JsonResponse
    {
        $filters = match ($request->query('data_type', 'all')) {
            'searched' => ['search' => $request->input('name')],
            'discounted' => ['discounted' => true],
            'new' => ['sort' => 'latest'],
            'top_rated' => ['sort' => 'top_rated'],
            'category' => ['category_ids' => $this->categoryIds($request)],
            default => null,
        };

        if ($filters === null) {
            return $this->emptyListResponse($request);
        }

        return $this->listResponse($request, $filters);
    }

    public function related(Request $request, mixed $item_id): JsonResponse
    {
        $item = $this->pharmacyItemService->customerQuery($this->applyZoneIds($request), $this->moduleId())->find($item_id);

        if (! $item) {
            return $this->responseFormatter(config('response.default_404'), errors: [
                ['code' => 'product-001', 'message' => translate('No data found')],
            ]);
        }

        return $this->listResponse($request, ['category_ids' => [$item->category_id], 'except_id' => $item->id], withCategories: false);
    }

    public function show(Request $request, mixed $id): JsonResponse
    {
        $zoneIds = $this->applyZoneIds($request);
        $storeId = is_numeric($request->input('store_id')) ? (int) $request->input('store_id') : null;
        $item = $this->pharmacyItemService->findCustomerItem($zoneIds, $this->moduleId(), $id, $storeId);

        if (! $item) {
            return $this->responseFormatter(config('response.default_404'), errors: [
                ['code' => 'product-001', 'message' => translate('messages.Item currently unavailable')],
            ]);
        }

        $alternativeIds = $item->alternatives()->pluck('items.id')->all();
        $listing = $storeId
            ? $this->pharmacyStoreItemService->zoneListings([$item->id], $zoneIds, $this->moduleId())->firstWhere('store_id', $storeId)
            : null;

        if (auth('api')->check()) {
            app(VisitorLogService::class)->record(model: 'item', userId: auth('api')->id(), visitorLogId: $item->id, orderCount: false);
            // Only a pharmacy that really sells it here earns the view, not any id in the query.
            app(PersonalizationService::class)->recordItemAction(auth('api')->id(), $item->id, 'item_view', $listing?->store_id);
        }

        if ($listing) {
            $item = $this->pharmacyStoreItemService->itemForStore($listing->setRelation('item', $item));
        } else {
            $this->pharmacyStoreItemService->applyZonePrices([$item], $zoneIds, $this->moduleId());
        }

        $data = ItemDetailResource::legacyCollection($this->itemService->loadDetailRelations(collect([$item])))[0];
        $data['store_details'] = $listing ? $this->storeDetails($request, $listing->store_id) : null;
        $data['stores'] = $this->pharmacyStoreItemService->zoneStoreOptions($item->id, $zoneIds, $this->moduleId());
        $data['store_count'] = count($data['stores']);
        $data['alternatives'] = $this->alternatives($request, $alternativeIds, $zoneIds);

        return $this->responseFormatter(config('response.default_200'), $data);
    }

    public function categoryItems(Request $request, mixed $category_id): JsonResponse
    {
        return $this->categoryResponse($request, $this->customerList($request, ['category_ids' => [$category_id]]));
    }

    public function categoryItemsList(Request $request): JsonResponse
    {
        return $this->categoryResponse($request, $this->customerList($request, ['category_ids' => $this->categoryIds($request)]));
    }

    public function categoryAllItems(Request $request, mixed $category_id): JsonResponse
    {
        $items = $this->customerList($request, ['category_ids' => [$category_id]]);

        return $this->responseFormatter(config('response.default_200'), ItemResource::collection($this->itemService->loadListRelations($items->items())));
    }

    public function conditionItems(Request $request, mixed $condition_id): JsonResponse
    {
        $items = $this->customerList($request, ['condition_id' => $condition_id]);

        return $this->responseFormatter(config('response.default_200'), [
            'data' => $this->listData($request, $items),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    private function listResponse(Request $request, array $filters, bool $withCategories = true): JsonResponse
    {
        $items = $this->customerList($request, array_merge(
            $withCategories ? ['category_ids' => $this->categoryIds($request)] : [],
            $filters,
        ));

        return $this->responseFormatter(config('response.default_200'), [
            'data' => $this->listData($request, $items),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    private function categoryResponse(Request $request, LengthAwarePaginator $items): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'data' => ItemResource::collection($this->itemService->loadListRelations($items->items())),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    private function customerList(Request $request, array $filters, bool $withStores = false): LengthAwarePaginator
    {
        $filters = $this->listFilters($request, $filters);

        $items = $this->pharmacyItemService->getCustomerList($filters, $this->pageParams($request));

        if ($filters['store_id']) {
            $this->pharmacyStoreItemService->applyStorePrices($items->items(), $filters['store_id'], $filters['zone_ids'], $this->moduleId());

            return $items;
        }

        $this->pharmacyStoreItemService->applyZonePrices(
            $items->items(), $filters['zone_ids'], $this->moduleId(),
            discountedOnly: ($filters['discounted'] ?? false) || in_array('discounted', $filters['filter'], true),
            withStores: $withStores,
        );

        return $items;
    }

    private function listFilters(Request $request, array $filters): array
    {
        // The same inputs every other module's search reads: filter / filter_by / quick_action,
        // sort_by, rating and price_min/price_max as well as the older names.
        $listFilters = $this->itemSearchFilters($request);

        return array_merge([
            'search' => $listFilters['search'],
            'filter' => $this->pharmacyFilterOptions($listFilters),
            // input(), not query(): the aliases above are merged into the JSON body when the app
            // sends a JSON content type, and query() would not see them.
            'min_price' => $request->input('min_price'),
            'max_price' => $request->input('max_price'),
            'rating' => $request->input('rating_count'),
            'store_id' => $this->storeId($request),
            'store_category_id' => is_numeric($request->query('store_category_id')) ? (int) $request->query('store_category_id') : null,
        ], $filters, [
            'zone_ids' => $this->applyZoneIds($request),
            'module_id' => $this->moduleId(),
            'user_id' => auth('api')->id(),
        ]);
    }

    private function emptyListResponse(Request $request): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'data' => [],
            'pagination' => $this->paginateFormatter(new LengthAwarePaginator([], 0, $this->perPage($request), $this->page($request))),
        ]);
    }

    private function storeId(Request $request): ?int
    {
        return $this->resolveStoreId($request->input('store_id'));
    }

    private function resolveStoreId(mixed $identifier): ?int
    {
        if (is_numeric($identifier)) {
            return (int) $identifier ?: null;
        }

        return is_string($identifier) && $identifier !== '' ? ((int) $this->storeService->findIdBySlug($identifier) ?: null) : null;
    }

    private function listData(Request $request, LengthAwarePaginator $items): array
    {
        return ItemListResource::collection($this->itemService->loadListRelations($items->items()))->toArray($request);
    }

    private function alternatives(Request $request, array $alternativeIds, array $zoneIds): array
    {
        $sellable = $this->pharmacyItemService->customerQuery($zoneIds, $this->moduleId())
            ->whereIn('items.id', $alternativeIds)
            ->whereHas('pharmacyStoreItems', fn ($listing) => $listing->sellableIn($zoneIds, $this->moduleId())->where('stock', '>', 0))
            ->get();

        $this->pharmacyStoreItemService->applyZonePrices($sellable, $zoneIds, $this->moduleId(), withStores: true);

        $sellable->each(function ($item) {
            $inStock = array_values(array_filter($item->stores ?? [], fn ($store) => $store['in_stock']));
            $item->forceFill(['stores' => $inStock, 'store_count' => count($inStock)]);
        });

        $rows = ItemListResource::collection($this->itemService->loadListRelations($sellable))->toArray($request);

        // An alternative is picked by its pack, so it carries the variations like the details do.
        return $sellable->values()->map(fn ($item, $index) => $rows[$index] + [
            'variations' => (new ItemListResource($item))->detailFields()['variations'],
        ])->all();
    }

    private function storeDetails(Request $request, int $storeId): ?array
    {
        $store = $this->storeService->findDetail($storeId);

        if (! $store) {
            return null;
        }

        $categoryIds = $this->pharmacyStoreItemService->storeMainCategoryIds($storeId);

        $details = (new StoreDetailResource($this->storeService->loadStoreRelations($store), [
            'category_ids' => $categoryIds,
            'category_details' => $this->itemService->categoriesByIds($categoryIds),
            'price_range' => $this->pharmacyStoreItemService->storePriceRange($storeId),
        ]))->toArray($request);

        foreach (['delivery', 'take_away', 'schedule_order', 'repeat_order', 'prescription_order'] as $flag) {
            $details[$flag] = (int) $details[$flag];
        }

        return $details;
    }

    private function categoryIds(Request $request): array
    {
        $ids = $request->input('category_ids', $request->input('category_id'));
        $ids = is_string($ids) ? (json_decode($ids, true) ?? explode(',', $ids)) : $ids;

        return array_values(array_filter((array) $ids, fn ($id) => is_numeric($id) && (int) $id > 0));
    }

    private function moduleId(): int
    {
        return (int) (config('module.current_module_data')['id'] ?? 0);
    }
}
