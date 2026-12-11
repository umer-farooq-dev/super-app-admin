<?php

namespace App\Builder\Support;

use App\Models\Item;
use App\Models\OrderDetail;
use App\Models\PharmacyItemDetails;
use App\Models\PharmacyStoreItem;
use App\Models\Review;
use App\Services\Item\PharmacyStoreItemService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Modules\Builder\ValueObjects\StorefrontScope;

/**
 * How a pharmacy storefront reads its items.
 *
 * Every other module keeps one `items` row per store product, which is what the storefront
 * providers were written against. Pharmacy does not: a medicine is a shared row with no store
 * (`items.store_id` NULL), and what a store sells it at -- price, discount, stock, variants --
 * lives on its `pharmacy_store_items` listing. So a pharmacy storefront selects the medicines
 * this store has an active listing for, filters and sorts on the listing's columns, and lays
 * the listing over each row before it is rendered. The providers call into this class only
 * when isPharmacy() holds; the other modules' storefronts never reach it.
 */
class PharmacyStorefront
{
    public static function isPharmacy(?StorefrontScope $scope): bool
    {
        return $scope?->moduleType === 'pharmacy' && $scope->subTenantId;
    }

    /** The medicines this store sells, by the same rule the customer app lists them. */
    public static function itemQuery(StorefrontScope $scope, string $type = 'all'): Builder
    {
        $zoneIds = $scope->regionId ? [(int) $scope->regionId] : [];
        $moduleId = (int) $scope->moduleId;

        return Item::storelessQuery()
            ->withStorage()
            ->with(['module'])
            ->sellableMedicine($zoneIds, $moduleId)
            ->whereHas('pharmacyStoreItems', fn (Builder $listing) => self::storeListing($listing, $scope))
            ->type($type);
    }

    /** Narrows to medicines whose listing in this store also meets $condition. */
    public static function whereListing(Builder $items, StorefrontScope $scope, callable $condition): Builder
    {
        return $items->whereHas('pharmacyStoreItems', fn (Builder $listing) => $condition(self::storeListing($listing, $scope)));
    }

    /** A listing column of this store, usable in orderBy() / selects on an items query. */
    public static function listingColumn(StorefrontScope $scope, string $column): Builder
    {
        return PharmacyStoreItem::query()
            ->select($column)
            ->whereColumn('pharmacy_store_items.item_id', 'items.id')
            ->where('pharmacy_store_items.store_id', (int) $scope->subTenantId)
            ->limit(1);
    }

    public static function priceRange(StorefrontScope $scope): array
    {
        $row = app(PharmacyStoreItemService::class)->storePriceRange((int) $scope->subTenantId)[0] ?? null;

        return [
            'min' => (int) floor((float) ($row->min_price ?? 0)),
            'max' => (int) ceil((float) ($row->max_price ?? 0)),
        ];
    }

    /**
     * Lays this store's listing over each medicine, so price, discount, stock and variants read
     * as this store's. The overlay replaces the `store` relation with the listing's, so the
     * relations the renderers read off it are loaded here rather than lazily per row.
     */
    public static function overlay(StorefrontScope $scope, iterable $items, array $storeRelations = ['discount']): void
    {
        $items = collect($items)->filter(fn ($item) => $item instanceof Item)->values();

        if ($items->isEmpty()) {
            return;
        }

        app(PharmacyStoreItemService::class)->withStoreListings($items, (int) $scope->subTenantId);

        $stores = $items->map(fn (Item $item) => $item->relationLoaded('store') ? $item->store : null)->filter()->values();
        (new EloquentCollection($stores->all()))->loadMissing($storeRelations);
    }

    /** Whether this store has an active listing of an orderable medicine -- what add-to-cart needs. */
    public static function sells(StorefrontScope $scope, int $itemId): bool
    {
        return self::itemQuery($scope)->whereKey($itemId)->exists();
    }

    /**
     * The reviews a medicine's page shows on this storefront.
     *
     * A pharmacy order is reviewed once, against the store that filled it (item_id NULL), because
     * the medicine is shared by every store that sells it. So a medicine has no reviews of its
     * own here: its page shows this store's published reviews of orders that contained it.
     */
    public static function reviewQuery(int $storeId, int $itemId): Builder
    {
        return Review::query()
            ->where('store_id', $storeId)
            ->whereNull('item_id')
            ->where('status', 1)
            ->whereIn('order_id', OrderDetail::select('order_id')->where('item_id', $itemId));
    }

    public static function needsPrescription(array $itemIds): bool
    {
        return $itemIds !== [] && PharmacyItemDetails::whereIn('item_id', $itemIds)->where('is_prescription_required', 1)->exists();
    }

    private static function storeListing(Builder $listing, StorefrontScope $scope): Builder
    {
        return $listing->where('pharmacy_store_items.store_id', (int) $scope->subTenantId)
            ->where('pharmacy_store_items.status', 1);
    }
}
