<?php

namespace App\Services\Item;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\Store;
use App\Models\StoreCategory;
use App\Models\PharmacyStoreItem;
use App\Http\Requests\Pharmacy\PharmacyStoreItemRequest;
use App\Scopes\StoreScope;
use App\Services\BaseService;
use App\Services\Promotion\StoreDiscountResolver;
use App\Traits\Item\ItemRelationsTrait;
use App\Traits\Item\ItemStockTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PharmacyStoreItemService extends BaseService
{
    use ItemRelationsTrait;
    use ItemStockTrait;

    private const BULK_COLUMNS = ['ItemId', 'Name', 'Price', 'Stock', 'Discount', 'DiscountType', 'MaximumCartQuantity', 'Variations', 'StoreCategoryId', 'Status', 'Recommended'];

    public function getLowStockList(int $moduleId, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->lowStockQuery($moduleId, $filters)
            ->paginate($this->pageSize($paginate), ['pharmacy_store_items.*'], 'page', $this->pageNumber($paginate));
    }

    public function getLowStockExportRows(int $moduleId, array $filters = []): Collection
    {
        return $this->lowStockQuery($moduleId, $filters)->get(['pharmacy_store_items.*'])->values()->map(fn (PharmacyStoreItem $storeItem, int $index) => [
            translate('messages.SL') => $index + 1,
            translate('messages.Item') => $storeItem->item?->name,
            translate('messages.Store') => $storeItem->store?->name,
            translate('messages.Zone') => $storeItem->store?->zone?->name,
            translate('Current Stock') => max($storeItem->stock, 0),
        ]);
    }

    public function getItemStoreList(int $itemId, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $storeItems = $this->itemStoreQuery($itemId, $filters)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        $orderCounts = $this->orderCountsByStore($itemId, $storeItems->pluck('store_id')->all());
        $storeItems->getCollection()->each(fn (PharmacyStoreItem $storeItem) => $storeItem->setAttribute('total_order', $orderCounts[$storeItem->store_id] ?? 0));

        return $storeItems;
    }

    public function getItemStoreExportRows(int $itemId, array $filters = []): Collection
    {
        $storeItems = $this->itemStoreQuery($itemId, $filters)->get();
        $orderCounts = $this->orderCountsByStore($itemId, $storeItems->pluck('store_id')->all());

        return $storeItems->values()->map(fn (PharmacyStoreItem $storeItem, int $index) => [
            translate('messages.SL') => $index + 1,
            translate('messages.Store') => $storeItem->store?->name,
            translate('Added Date') => $storeItem->created_at?->format('d M Y'),
            translate('Selling Price') => $storeItem->price,
            translate('messages.Discount') => $storeItem->discount.($storeItem->discount_type === 'percent' ? '%' : ''),
            translate('messages.Stock') => $storeItem->stock,
            translate('Total Order') => $orderCounts[$storeItem->store_id] ?? 0,
        ]);
    }

    public function create(int $itemId, array $data): PharmacyStoreItem
    {
        return PharmacyStoreItem::create(array_merge($this->attributes($data), [
            'item_id' => $itemId,
            'store_id' => $data['store_id'],
        ]));
    }

    public function update(PharmacyStoreItem $storeItem, array $data): PharmacyStoreItem
    {
        $storeItem->update($this->attributes($data));

        return $storeItem;
    }

    public function getStoreList(int $storeId, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storeListQuery($storeId, $filters)
            ->paginate($this->pageSize($paginate), ['pharmacy_store_items.*'], 'page', $this->pageNumber($paginate));
    }

    public function getStoreExportRows(int $storeId, array $filters = []): Collection
    {
        return $this->storeListQuery($storeId, $filters)->get(['pharmacy_store_items.*'])->values()->map(fn (PharmacyStoreItem $storeItem, int $index) => [
            translate('messages.SL') => $index + 1,
            translate('messages.Item') => $storeItem->item?->name,
            translate('messages.Category') => $storeItem->item?->category?->parent?->name ?? $storeItem->item?->category?->name,
            translate('Selling Price') => $storeItem->price,
            translate('messages.Discount') => $storeItem->discount.($storeItem->discount_type === 'percent' ? '%' : ''),
            translate('messages.Stock') => $storeItem->stock,
            translate('messages.Status') => $storeItem->status ? translate('messages.Active') : translate('messages.Inactive'),
        ]);
    }

    public function itemForStore(PharmacyStoreItem $storeItem): Item
    {
        return $this->overlayListing(clone $storeItem->item, $storeItem);
    }

    public function applyStorePrices(iterable $items, int $storeId, array $zoneIds, int $moduleId): void
    {
        $items = collect($items);

        if ($items->isEmpty()) {
            return;
        }

        $zoneListings = $this->zoneListings($items->pluck('id')->all(), $zoneIds, $moduleId);
        $storeCounts = $zoneListings->countBy('item_id');
        $listings = $zoneListings->where('store_id', $storeId)->keyBy('item_id');

        foreach ($items as $item) {
            $item->forceFill(['store_count' => $storeCounts->get($item->id, 0)]);

            if ($listings->has($item->id)) {
                $this->overlayListing($item, $listings->get($item->id));
            }
        }
    }

    private function overlayListing(Item $item, PharmacyStoreItem $storeItem): Item
    {
        $item->forceFill([
            'store_id' => $storeItem->store_id,
            'store_category_id' => $storeItem->store_category_id,
            'price' => $storeItem->price,
            'discount' => $storeItem->discount,
            'discount_type' => $storeItem->discount_type,
            'stock' => $storeItem->stock,
            'maximum_cart_quantity' => $storeItem->maximum_cart_quantity,
            'variations' => json_encode($storeItem->variations ?? []),
            'choice_options' => empty($storeItem->variations) ? '[]' : json_encode($this->choiceOptionsFor($item->choice_options, $storeItem->variations)),
            'status' => (int) $storeItem->status,
            'recommended' => (int) $storeItem->recommended,
        ]);

        $item->setRelation('store', $storeItem->store);
        $item->setRelation('listingStore', $storeItem->store);
        $item->setRelation('storeCategory', $storeItem->storeCategory);

        return $item;
    }

    /**
     * The medicine's choice groups cut down to the options this store actually sells.
     *
     * A variant the store switched off is left out of its listing, but the option lists come from
     * the shared medicine, so a customer was still offered it ("yel" with only blue-type-1 on
     * sale). An option stays when some sold variant uses it; a variant's type is its options,
     * spaces removed, joined with "-", in group order -- the same rule that built it.
     */
    private function choiceOptionsFor(mixed $choiceOptions, array $variations): array
    {
        $groups = is_array($choiceOptions) ? $choiceOptions : (json_decode((string) $choiceOptions, true) ?: []);
        $sold = array_flip(array_column($variations, 'type'));

        if (! $groups || ! $sold) {
            return $groups;
        }

        $kept = array_fill(0, count($groups), []);
        $options = array_map(fn ($group) => array_values((array) ($group['options'] ?? [])), $groups);

        foreach (Helpers::combinations($options) as $combination) {
            $combination = array_values($combination);
            if (! isset($sold[implode('-', array_map(fn ($value) => str_replace(' ', '', (string) $value), $combination))])) {
                continue;
            }
            foreach ($combination as $index => $value) {
                $kept[$index][(string) $value] = true;
            }
        }

        foreach ($groups as $index => $group) {
            $groups[$index]['options'] = array_values(array_filter($options[$index], fn ($value) => isset($kept[$index][(string) $value])));
        }

        return $groups;
    }

    public function storeMainCategoryIds(int $storeId): array
    {
        return DB::table('pharmacy_store_items')
            ->join('items', 'items.id', '=', 'pharmacy_store_items.item_id')
            ->join('categories', 'items.category_id', '=', 'categories.id')
            ->where('pharmacy_store_items.store_id', $storeId)
            ->where('pharmacy_store_items.status', 1)
            ->where('items.status', 1)
            ->where('items.is_approved', 1)
            ->where('categories.status', 1)
            ->selectRaw('IF((categories.position = "0"), categories.id, categories.parent_id) as category')
            ->distinct()
            ->pluck('category')
            ->map(fn ($categoryId) => (int) $categoryId)
            ->all();
    }

    public function storePriceRange(int $storeId): array
    {
        return PharmacyStoreItem::withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->where('status', 1)
            ->whereHas('item', fn ($item) => $item->where('status', 1)->where('is_approved', 1))
            ->selectRaw('MIN(price) AS min_price, MAX(price) AS max_price')
            ->toBase()
            ->get()
            ->toArray();
    }

    public function storeCategoryCounts(int $storeId, array $storeCategoryIds): array
    {
        if ($storeCategoryIds === []) {
            return [];
        }

        return PharmacyStoreItem::where('store_id', $storeId)
            ->whereIn('store_category_id', $storeCategoryIds)
            ->whereHas('item')
            ->groupBy('store_category_id')
            ->selectRaw('store_category_id, COUNT(*) AS total')
            ->pluck('total', 'store_category_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    public function getStoreCategoryItems(int $storeId, mixed $storeCategoryId, array $paginate = []): LengthAwarePaginator
    {
        return $this->asStoreItems($this->storeListingQuery($storeId)
            ->where('store_category_id', $storeCategoryId)
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)));
    }

    public function getCategoryItems(int $storeId, mixed $categoryId, bool $subCategory, array $paginate = []): LengthAwarePaginator
    {
        return $this->asStoreItems($this->storeListingQuery($storeId)
            ->whereHas('item', fn ($item) => $item->where('is_approved', 1)->where($subCategory ? 'category_id' : 'top_category_id', $categoryId))
            ->orderByDesc('id')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)));
    }

    public function getAssignableList(int $storeId, int $storeCategoryId, ?string $search = null, array $paginate = []): LengthAwarePaginator
    {
        $listings = PharmacyStoreItem::with(['item.storage' => fn ($storage) => $storage->select(STORAGE_RELATION_COLUMNS), 'store', 'storeCategory'])
            ->where('store_id', $storeId)
            ->where(fn ($query) => $query->whereNull('store_category_id')->orWhere('store_category_id', $storeCategoryId))
            ->whereHas('item', fn ($item) => $item->when($search, fn ($query) => $query->search(trim($search), ['translations' => 'value'], ['name', 'id'], false)))
            ->orderByDesc('id')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        return $listings->setCollection($listings->getCollection()->map(fn (PharmacyStoreItem $storeItem) => $this->itemForStore($storeItem)));
    }

    public function unassignedCount(int $storeId): int
    {
        return PharmacyStoreItem::where('store_id', $storeId)->whereNull('store_category_id')->whereHas('item')->count();
    }

    public function unlistedItemIds(int $storeId, array $itemIds): array
    {
        $listed = PharmacyStoreItem::where('store_id', $storeId)->whereIn('item_id', $itemIds)->pluck('item_id')->all();

        return array_values(array_diff($itemIds, $listed));
    }

    public function syncStoreCategoryAssignment(int $storeId, int $storeCategoryId, array $itemIds): int
    {
        $allowedIds = $itemIds === [] ? [] : PharmacyStoreItem::where('store_id', $storeId)
            ->whereIn('item_id', $itemIds)
            ->where(fn ($query) => $query->whereNull('store_category_id')->orWhere('store_category_id', $storeCategoryId))
            ->pluck('item_id')
            ->all();

        if ($allowedIds) {
            PharmacyStoreItem::where('store_id', $storeId)->whereIn('item_id', $allowedIds)->update(['store_category_id' => $storeCategoryId]);
        }

        PharmacyStoreItem::where('store_id', $storeId)
            ->where('store_category_id', $storeCategoryId)
            ->when($allowedIds, fn ($query) => $query->whereNotIn('item_id', $allowedIds))
            ->update(['store_category_id' => null]);

        return count($allowedIds);
    }

    private function storeListingQuery(int $storeId): Builder
    {
        return PharmacyStoreItem::with(['item', 'store' => $this->itemRelationSet()['store'], 'storeCategory'])
            ->where('store_id', $storeId)
            ->whereHas('item');
    }

    private function asStoreItems(LengthAwarePaginator $listings): LengthAwarePaginator
    {
        $items = EloquentCollection::make($listings->getCollection()->map(fn (PharmacyStoreItem $storeItem) => $this->itemForStore($storeItem))->all());

        $items->load(Arr::except($this->itemRelationSet(), 'store'));

        return $listings->setCollection($items);
    }

    public function applyZonePrices(iterable $items, array $zoneIds, int $moduleId, bool $discountedOnly = false, bool $withStores = false): void
    {
        $items = collect($items);

        if ($items->isEmpty()) {
            return;
        }

        $listings = $this->zoneListings($items->pluck('id')->all(), $zoneIds, $moduleId)->groupBy('item_id');

        $items->each(function (Item $item) use ($listings, $discountedOnly, $withStores) {
            $itemListings = $listings->get($item->id, collect());
            $discounted = $itemListings->where('discount', '>', 0);
            $sorted = $this->sortForCustomer($discountedOnly && $discounted->isNotEmpty() ? $discounted : $itemListings);
            $cheapest = $sorted->firstWhere('stock', '>', 0) ?? $sorted->first();
            $item->forceFill(['store_count' => $itemListings->count()]);

            if ($withStores) {
                $item->forceFill(['stores' => $this->sortForCustomer($itemListings)->map(fn (PharmacyStoreItem $listing) => $this->storeOption($listing))->all()]);
            }

            $item->setRelation('listingStore', $cheapest?->store);

            if (! $cheapest) {
                return;
            }

            $item->forceFill([
                'price' => $cheapest->price,
                'discount' => $cheapest->discount,
                'discount_type' => $cheapest->discount_type,
                'stock' => $itemListings->sum('stock'),
                'maximum_cart_quantity' => $cheapest->maximum_cart_quantity,
                'variations' => json_encode($cheapest->variations ?? []),
                'cheapest_store' => $this->storeOption($cheapest),
            ]);
        });
    }

    public function zoneStoreOptions(int $itemId, array $zoneIds, int $moduleId): array
    {
        return $this->sortForCustomer($this->zoneListings([$itemId], $zoneIds, $moduleId))
            ->map(fn (PharmacyStoreItem $listing) => $this->storeOption($listing) + [
                'stock' => (int) $listing->stock,
                'maximum_cart_quantity' => $listing->maximum_cart_quantity,
                'variations' => $listing->variations ?? [],
            ])
            ->all();
    }

    private function storeOption(PharmacyStoreItem $listing): array
    {
        return [
            'store_id' => $listing->store_id,
            'store_name' => $listing->store?->name,
            'store_logo_full_url' => $listing->store?->logo_full_url,
            'price' => (float) $listing->price,
            'discount' => $this->storeWideRunning($listing->store) ? 0 : (float) $listing->discount,
            'discount_type' => $listing->discount_type,
            'discounted_price' => $this->discountedPrice((float) $listing->price, (float) $listing->discount, $listing->discount_type, $listing->store),
            'in_stock' => $listing->stock > 0,
        ];
    }

    public function zoneListings(array $itemIds, array $zoneIds, int $moduleId): Collection
    {
        return PharmacyStoreItem::sellableIn($zoneIds, $moduleId)
            ->whereIn('item_id', $itemIds)
            ->with(['store.storage', 'store.discount', 'storeCategory'])
            ->get();
    }

    private function sortForCustomer(Collection $listings): Collection
    {
        return $listings->sortBy(fn (PharmacyStoreItem $listing) => [$this->finalPrice($listing), -$listing->stock])->values();
    }

    public function storeWideRunning(?Store $store): bool
    {
        return app(StoreDiscountResolver::class)->resolve($store) !== null;
    }

    private function ownDiscount(float $price, float $discount, ?string $type): float
    {
        return $type === 'percent' ? $price * $discount / 100 : $discount;
    }

    private function finalPrice(PharmacyStoreItem $listing): float
    {
        $price = (float) $listing->price;
        $storeWide = app(StoreDiscountResolver::class)->resolve($listing->store);
        $off = $storeWide ? $price * $storeWide['discount'] / 100 : $this->ownDiscount($price, (float) $listing->discount, $listing->discount_type);

        return round(max($price - $off, 0), 2);
    }

    public function discountedPrice(float $price, float $discount, ?string $type, ?Store $store): float
    {
        $off = $this->storeWideRunning($store) ? 0 : $this->ownDiscount($price, $discount, $type);

        return round(max($price - $off, 0), 2);
    }

    public function findByItem(int $storeId, mixed $itemId): ?PharmacyStoreItem
    {
        return PharmacyStoreItem::with(['item', 'store', 'storeCategory'])->where('store_id', $storeId)->where('item_id', $itemId)->first();
    }

    public function bulkSummary(int $storeId): array
    {
        return Helpers::bulkDataSummary(PharmacyStoreItem::where('store_id', $storeId));
    }

    public function bulkExportRows(int $storeId, array $filters): Collection
    {
        return PharmacyStoreItem::with('item')
            ->where('store_id', $storeId)
            ->when(($filters['type'] ?? null) === 'date_wise', fn ($query) => $query->whereBetween('created_at', [$filters['from_date'].' 00:00:00', $filters['to_date'].' 23:59:59']))
            ->when(($filters['type'] ?? null) === 'id_wise', fn ($query) => $query->whereBetween('id', [$filters['start_id'], $filters['end_id']]))
            ->orderBy('id')
            ->get()
            ->map(fn (PharmacyStoreItem $listing) => [
                'ItemId' => $listing->item_id,
                'Name' => $listing->item?->getRawOriginal('name'),
                'Price' => $listing->price,
                'Stock' => $listing->stock,
                'Discount' => $listing->discount,
                'DiscountType' => $listing->discount_type,
                'MaximumCartQuantity' => $listing->maximum_cart_quantity,
                'Variations' => $listing->variations ? json_encode($listing->variations) : '',
                'StoreCategoryId' => $listing->store_category_id,
                'Status' => (int) $listing->status,
                'Recommended' => (int) $listing->recommended,
            ]);
    }

    public function bulkImport(Store $store, Collection $rows, bool $update): array
    {
        if ($rows->isEmpty() || array_diff(self::BULK_COLUMNS, array_keys($rows->first()))) {
            return ['error' => translate('messages.You have uploaded a wrong format file').': '.implode(', ', self::BULK_COLUMNS)];
        }

        $payloads = [];

        foreach ($rows->values() as $index => $row) {
            $result = $this->bulkRow($store, $row, $update);

            if (is_string($result)) {
                return ['error' => translate('messages.Row').' '.($index + 2).': '.$result];
            }

            $payloads[] = $result;
        }

        if (count(array_unique(array_column($payloads, 'item_id'))) !== count($payloads)) {
            return ['error' => translate('messages.The same ItemId is in the file more than once')];
        }

        $inactive = PharmacyStoreItem::where('store_id', $store->id)->where('status', 0)->pluck('item_id')->all();
        $activating = collect($payloads)->filter(fn ($payload) => $payload['status'] && (! $update || in_array($payload['item_id'], $inactive)))->count();

        if ($error = $this->storeLimitError($store, adding: $activating > 0) ?? $this->bulkLimitError($store, $activating)) {
            return ['error' => $error];
        }

        DB::transaction(function () use ($store, $payloads, $update) {
            foreach ($payloads as $payload) {
                $listing = $update
                    ? $this->update(PharmacyStoreItem::where('store_id', $store->id)->where('item_id', $payload['item_id'])->lockForUpdate()->first(), $payload)
                    : $this->create($payload['item_id'], $payload);
                $listing->update(['status' => $payload['status'], 'recommended' => $payload['recommended']]);
            }
        });

        return ['count' => count($payloads), 'message' => $update ? translate('messages.Items updated successfully') : translate('messages.Items imported successfully')];
    }

    private function bulkLimitError(Store $store, int $activating): ?string
    {
        $check = $store->product_uploaad_check;

        return $activating > 0 && is_numeric($check) && $check + $activating > 0
            ? translate('messages.Your current package does not allow to activate more than allocated items in your package')
            : null;
    }

    private function bulkRow(Store $store, array $row, bool $update): array|string
    {
        $item = Item::storelessQuery()->where('module_id', $store->module_id)->where('is_approved', 1)->when(! $update, fn ($query) => $query->where('status', 1))->find($row['ItemId']);
        $listed = $item && PharmacyStoreItem::where('store_id', $store->id)->where('item_id', $item->id)->exists();
        $itemTypes = array_column(json_decode($item?->variations ?? '[]', true) ?: [], 'type');
        $variations = $row['Variations'] === '' ? [] : json_decode($row['Variations'], true);
        $minPrice = Helpers::getDecimalPlaces();

        $error = match (true) {
            ! $item => translate('messages.No approved medicine with this ItemId').': '.$row['ItemId'],
            $update && ! $listed => translate('messages.Your store does not sell this medicine yet').': '.$row['ItemId'],
            ! $update && $listed => translate('messages.This store already sells this item').': '.$row['ItemId'],
            ! is_array($variations) => translate('messages.Variations must be a JSON array'),
            collect($variations)->contains(fn ($variation) => ! in_array($variation['type'] ?? null, $itemTypes, true)) => translate('messages.Variation type not found for this medicine'),
            collect($variations)->contains(fn ($variation) => ! is_numeric($variation['price'] ?? null) || $variation['price'] < $minPrice || ! is_numeric($variation['stock'] ?? 0) || $variation['stock'] < 0) => translate('messages.Every variation needs a price and a stock that is not negative'),
            ! $variations && (! is_numeric($row['Price']) || $row['Price'] < $minPrice) => translate('messages.Selling price is required'),
            ! $variations && $row['Stock'] !== '' && (! is_numeric($row['Stock']) || $row['Stock'] < 0) => translate('messages.Stock cannot be negative'),
            $row['Discount'] !== '' && (! is_numeric($row['Discount']) || $row['Discount'] < 0) => translate('messages.Discount cannot be negative'),
            ! in_array($row['DiscountType'] ?: 'percent', ['percent', 'amount'], true) => translate('messages.DiscountType must be percent or amount'),
            $row['MaximumCartQuantity'] !== '' && (! is_numeric($row['MaximumCartQuantity']) || $row['MaximumCartQuantity'] < 1) => translate('messages.MaximumCartQuantity must be at least 1'),
            $row['StoreCategoryId'] === '' && $this->requiresStoreCategory($store->id) => translate('messages.Store category required'),
            $row['StoreCategoryId'] !== '' && ! StoreCategory::active()->where('store_id', $store->id)->whereKey($row['StoreCategoryId'])->exists() => translate('messages.Store category not found').': '.$row['StoreCategoryId'],
            PharmacyStoreItemRequest::discountTooHigh($variations, $row['Price'], $row['Discount'] ?: 0, $row['DiscountType'] ?: 'percent') => translate('Discount must be less than the unit price'),
            default => null,
        };

        return $error ?? [
            'item_id' => $item->id,
            'store_id' => $store->id,
            'store_category_id' => $row['StoreCategoryId'] !== '' ? (int) $row['StoreCategoryId'] : null,
            'price' => (float) ($row['Price'] ?: 0),
            'discount' => (float) ($row['Discount'] ?: 0),
            'discount_type' => $row['DiscountType'] ?: 'percent',
            'maximum_cart_quantity' => $row['MaximumCartQuantity'] !== '' ? (int) $row['MaximumCartQuantity'] : null,
            'stock' => (int) ($row['Stock'] ?: 0),
            'variations' => array_map(fn ($variation) => ['type' => $variation['type'], 'price' => (float) $variation['price'], 'stock' => (int) ($variation['stock'] ?? 0)], $variations),
            'status' => $row['Status'] === '' ? 1 : (int) (bool) $row['Status'],
            'recommended' => (int) (bool) $row['Recommended'],
        ];
    }

    public function dashboardHighlights(int $storeId, int $limit): array
    {
        $listed = DB::table('pharmacy_store_items')->where('store_id', $storeId)->select('item_id');

        $sold = DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->where('orders.store_id', $storeId)
            ->whereNotIn('orders.order_status', ['failed', 'canceled'])
            ->whereIn('order_details.item_id', $listed)
            ->selectRaw('order_details.item_id, SUM(order_details.quantity) as sold')
            ->groupBy('order_details.item_id')
            ->orderByDesc('sold')
            ->limit($limit)
            ->pluck('sold', 'item_id');

        $rated = DB::table('reviews')
            ->where('store_id', $storeId)
            ->where('status', 1)
            ->whereIn('item_id', $listed)
            ->selectRaw('item_id, AVG(rating) as avg_rating, COUNT(*) as rating_count')
            ->groupBy('item_id')
            ->orderByDesc('avg_rating')
            ->limit($limit)
            ->get()
            ->keyBy('item_id');

        $items = PharmacyStoreItem::with(['item' => fn ($item) => $item->withStorage(), 'store', 'storeCategory'])
            ->where('store_id', $storeId)
            ->whereIn('item_id', $sold->keys()->merge($rated->keys())->unique()->all())
            ->get()
            ->mapWithKeys(fn (PharmacyStoreItem $listing) => [$listing->item_id => $this->itemForStore($listing)]);

        return [
            'top_sell' => new EloquentCollection($sold->map(fn ($count, $itemId) => $items->get($itemId)?->forceFill(['order_count' => (int) $count]))->filter()->values()->all()),
            'most_rated_items' => new EloquentCollection($rated->map(fn ($row, $itemId) => $items->get($itemId)?->forceFill(['avg_rating' => round((float) $row->avg_rating, 1), 'rating_count' => (int) $row->rating_count]))->filter()->values()->all()),
        ];
    }

    public function lowestStockItem(int $storeId, int $threshold): ?Item
    {
        $listing = PharmacyStoreItem::with(['item' => fn ($item) => $item->withStorage(), 'store', 'storeCategory'])
            ->where('store_id', $storeId)
            ->where('stock', '<=', $threshold)
            ->orderBy('stock')
            ->latest()
            ->first();

        return $listing ? $this->itemForStore($listing) : null;
    }

    public function posItemQuery(int $storeId): Builder
    {
        return Item::withoutGlobalScope(StoreScope::class)
            ->where('status', 1)
            ->where('is_approved', 1)
            ->whereHas('pharmacyStoreItems', fn ($listing) => $listing->where('store_id', $storeId)->where('status', 1));
    }

    public function withStoreListings(iterable $items, int $storeId): void
    {
        $items = collect($items)->filter(fn (Item $item) => $item->store_id === null);
        $listings = PharmacyStoreItem::with(['store', 'storeCategory'])
            ->where('store_id', $storeId)
            ->whereIn('item_id', $items->pluck('id'))
            ->get()
            ->keyBy('item_id');

        foreach ($items as $item) {
            if ($listings->has($item->id)) {
                $this->overlayListing($item, $listings->get($item->id));
            }
        }
    }

    public function withStoreListing(?Item $item, mixed $storeId): ?Item
    {
        if ($item && $storeId) {
            $this->withStoreListings([$item], (int) $storeId);
        }

        return $item;
    }

    public function findOrderable(int $storeId, mixed $itemId): ?PharmacyStoreItem
    {
        return PharmacyStoreItem::with(['item.module', 'item.pharmacy_item_details', 'store', 'storeCategory'])
            ->where('store_id', $storeId)
            ->where('item_id', $itemId)
            ->where('status', 1)
            ->whereHas('item', fn ($item) => $item->where('status', 1)->where('is_approved', 1))
            ->lockForUpdate()
            ->first();
    }

    public function adjustStock(int $storeId, mixed $itemId, ?string $variant, int $quantity): void
    {
        $listing = PharmacyStoreItem::where('store_id', $storeId)->where('item_id', $itemId)->lockForUpdate()->first();

        if ($listing) {
            self::updateItemStock($listing, $quantity, $variant)->save();
        }
    }

    public function findForStore(int $storeId, mixed $id): ?PharmacyStoreItem
    {
        return PharmacyStoreItem::with(['item', 'store'])->where('store_id', $storeId)->find($id);
    }

    public function updateStatus(PharmacyStoreItem $storeItem, mixed $status): bool
    {
        return $storeItem->update(['status' => (bool) $status]);
    }

    public function updateRecommended(PharmacyStoreItem $storeItem, mixed $recommended): bool
    {
        return $storeItem->update(['recommended' => (bool) $recommended]);
    }

    public function drawerVariations(Item $item, ?PharmacyStoreItem $storeItem): array
    {
        $saved = collect($storeItem?->variations ?? [])->keyBy('type');

        return collect(json_decode($item->variations ?? '[]', true) ?: [])->map(fn (array $variation) => [
            'type' => $variation['type'],
            'enabled' => $saved->has($variation['type']),
            'price' => $saved->get($variation['type'])['price'] ?? null,
            'stock' => $saved->get($variation['type'])['stock'] ?? null,
        ])->all();
    }

    public function storeCategoryOptions(int $storeId): Collection
    {
        if (! Helpers::storeCategoryStatus()) {
            return collect();
        }

        return StoreCategory::active()->where('store_id', $storeId)->orderBy('priority', 'desc')->get(['id', 'name']);
    }

    public function requiresStoreCategory(int $storeId): bool
    {
        return Helpers::storeCategoryStatus() && StoreCategory::active()->where('store_id', $storeId)->exists();
    }

    public function storeIdsForItem(int $itemId): array
    {
        return PharmacyStoreItem::where('item_id', $itemId)->pluck('store_id')->all();
    }

    public function find(int $moduleId, mixed $id): ?PharmacyStoreItem
    {
        return PharmacyStoreItem::with(['item', 'store'])
            ->whereHas('item', fn ($query) => $query->where('module_id', $moduleId))
            ->find($id);
    }

    public function updateStock(PharmacyStoreItem $storeItem, int $stock, array $variationStocks = []): PharmacyStoreItem
    {
        $variations = collect($storeItem->variations ?? [])->map(function (array $variation) use ($variationStocks) {
            $variation['stock'] = (int) ($variationStocks[$variation['type']] ?? $variation['stock'] ?? 0);

            return $variation;
        });

        $storeItem->update([
            'variations' => $variations->all(),
            'stock' => $variations->isNotEmpty() ? $variations->sum('stock') : $stock,
        ]);

        return $storeItem;
    }

    public function storeLimitError(Store $store, bool $adding): ?string
    {
        if (! $store->item_section) {
            return translate('messages.Permission denied');
        }

        if (! $adding) {
            return null;
        }

        // effective_subscription: a store under review holds its plan (free trial too) inactive until approval.
        if ($store->store_business_model === 'unsubscribed' || ($store->store_business_model === 'subscription' && ! $store->effective_subscription)) {
            return translate('messages.You are not subscribed to any package');
        }

        $check = $store->product_uploaad_check;

        return is_numeric($check) && $check >= 0
            ? translate('messages.Your current package does not allow to activate more than allocated items in your package')
            : null;
    }

    public function syncItemVariations(Item $item): void
    {
        $types = array_column(json_decode($item->variations ?? '[]', true) ?: [], 'type');

        PharmacyStoreItem::where('item_id', $item->id)->whereNotNull('variations')->get()->each(function (PharmacyStoreItem $storeItem) use ($types) {
            $variations = collect($storeItem->variations ?? [])->whereIn('type', $types)->values()->all();

            if (count($variations) === count($storeItem->variations ?? [])) {
                return;
            }

            $storeItem->update([
                'variations' => $variations,
                'price' => $variations ? min(array_column($variations, 'price')) : $storeItem->price,
                'stock' => $variations ? array_sum(array_column($variations, 'stock')) : 0,
            ]);
        });
    }

    private function attributes(array $data): array
    {
        $variations = $data['variations'];

        return [
            'store_category_id' => $data['store_category_id'],
            'price' => $variations ? min(array_column($variations, 'price')) : $data['price'],
            'discount' => $data['discount'],
            'discount_type' => $data['discount_type'],
            'maximum_cart_quantity' => $data['maximum_cart_quantity'],
            'stock' => $variations ? array_sum(array_column($variations, 'stock')) : $data['stock'],
            'variations' => $variations,
        ];
    }

    private function storeListQuery(int $storeId, array $filters): Builder
    {
        $sortable = ['id' => 'pharmacy_store_items.id', 'price' => 'pharmacy_store_items.price', 'discount' => 'pharmacy_store_items.discount', 'stock' => 'pharmacy_store_items.stock', 'status' => 'pharmacy_store_items.status'];

        $categoryId = $filters['category_id'] ?? null;

        return PharmacyStoreItem::with(['item.category.parent', 'item.pharmacy_item_details', 'item.generic', 'item.module', 'item.unit', 'store', 'storeCategory'])
            ->where('pharmacy_store_items.store_id', $storeId)
            ->when($filters['store_category_id'] ?? null, fn ($query, $storeCategoryId) => $query->where('pharmacy_store_items.store_category_id', $storeCategoryId))
            ->when((string) ($filters['status'] ?? '') === '1', fn ($query) => $query->where('pharmacy_store_items.status', 1))
            ->whereHas('item', fn ($item) => $item->where('is_approved', 1)
                ->when((string) ($filters['status'] ?? '') === '1', fn ($query) => $query->where('items.status', 1))
                ->when(is_numeric($categoryId) && $categoryId > 0, fn ($query) => $query->where(fn ($inner) => $inner->where('items.top_category_id', $categoryId)->orWhere('items.category_id', $categoryId)))
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->search($search, ['translations' => 'value'], 'name', false)))
            ->orderBy($sortable[$filters['sort'] ?? ''] ?? 'pharmacy_store_items.id', ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc');
    }

    private function itemStoreQuery(int $itemId, array $filters): Builder
    {
        return PharmacyStoreItem::with('store')
            ->where('item_id', $itemId)
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereHas('store', fn ($store) => $store->search($search, [], 'name', false)))
            ->orderBy(
                ['date' => 'created_at', 'price' => 'price', 'discount' => 'discount', 'stock' => 'stock'][$filters['sort'] ?? ''] ?? 'id',
                ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc',
            );
    }

    private function orderCountsByStore(int $itemId, array $storeIds): array
    {
        if ($storeIds === []) {
            return [];
        }

        return DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->where('order_details.item_id', $itemId)
            ->whereIn('orders.store_id', $storeIds)
            ->groupBy('orders.store_id')
            ->selectRaw('orders.store_id, COUNT(DISTINCT orders.id) AS total_order')
            ->pluck('total_order', 'store_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    private function lowStockQuery(int $moduleId, array $filters): Builder
    {
        return PharmacyStoreItem::query()
            ->join('items', 'items.id', '=', 'pharmacy_store_items.item_id')
            ->leftJoin('store_configs', 'store_configs.store_id', '=', 'pharmacy_store_items.store_id')
            ->where('items.module_id', $moduleId)
            ->where('items.is_approved', 1)
            ->where(fn ($query) => $query->where('pharmacy_store_items.stock', '<=', 0)
                ->orWhereColumn('pharmacy_store_items.stock', '<=', 'store_configs.minimum_stock_for_warning'))
            ->when(is_numeric($filters['zone_id'] ?? null), fn ($query) => $query->whereHas('store', fn ($store) => $store->where('zone_id', $filters['zone_id'])))
            ->when(is_numeric($filters['store_id'] ?? null), fn ($query) => $query->where('pharmacy_store_items.store_id', $filters['store_id']))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereHas('item', fn ($item) => $item->search($search, ['translations' => 'value'], 'name', false)))
            ->with(['item.category.parent', 'item.pharmacy_item_details', 'item.generic', 'item.module', 'item.unit', 'store.zone', 'store.storeConfig', 'storeCategory'])
            ->orderBy('pharmacy_store_items.stock');
    }
}
