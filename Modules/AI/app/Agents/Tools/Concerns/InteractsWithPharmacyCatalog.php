<?php

namespace Modules\AI\app\Agents\Tools\Concerns;

use App\Models\Item;
use App\Models\Store;
use App\Services\Item\PharmacyItemService;
use App\Services\Item\PharmacyStoreItemService;
use Illuminate\Database\Eloquent\Collection;

/**
 * A medicine is one shared catalogue row (`items.store_id` null) that many pharmacies sell, each
 * through its own `pharmacy_store_items` listing with its own price, discount, stock and switch.
 * The generic item queries the chat tools run find none of them (Item::active() needs a store),
 * and the catalogue price is one no pharmacy charges. These helpers go through the storefront's
 * own pharmacy services instead, so the chat shows what the app's lists show.
 */
trait InteractsWithPharmacyCatalog
{
    /**
     * Medicines sellable in the customer's zones, priced like the storefront list: from the named
     * store's listing when `store_id` is filtered on, otherwise from the cheapest in-stock listing
     * in the zone. Each row carries `store_id` and `store` for the pharmacy its price comes from.
     */
    protected function pharmacyProducts(int $moduleId, array $zoneIds, array $filters, int $limit, bool $discountedOnly = false): Collection
    {
        if (empty($zoneIds)) {
            return new Collection;
        }

        $zoneIds = array_values($zoneIds);
        $paginator = app(PharmacyItemService::class)->getCustomerList(
            $filters + ['zone_ids' => $zoneIds, 'module_id' => $moduleId],
            ['per_page' => $limit, 'page' => 1],
        );

        $items = new Collection($paginator->items());

        if ($items->isEmpty()) {
            return $items;
        }

        // `storage` too: image_full_url would otherwise load it once per row.
        $items->loadMissing(['category:id,name', 'storage']);

        $storeId = ($filters['store_id'] ?? null) ? (int) $filters['store_id'] : null;
        $listings = app(PharmacyStoreItemService::class);

        if ($storeId) {
            $listings->applyStorePrices($items, $storeId, $zoneIds, $moduleId);
        } else {
            $listings->applyZonePrices($items, $zoneIds, $moduleId, discountedOnly: $discountedOnly);
        }

        $priceStoreIds = $items->mapWithKeys(fn (Item $item) => [
            $item->getKey() => $storeId ?: (int) data_get($item->getAttribute('cheapest_store'), 'store_id'),
        ]);

        $stores = Store::withStorage()
            ->whereIn('id', $priceStoreIds->filter()->unique()->values()->all())
            ->get(['id', 'name', 'logo', 'rating', 'delivery_time', 'minimum_order', 'free_delivery', 'zone_id'])
            ->keyBy('id');

        foreach ($items as $item) {
            $sid = $priceStoreIds->get($item->getKey()) ?: null;

            // In memory only, never saved: the catalogue row stays storeless. The relation is set
            // even when null so formatting never lazy-loads it.
            $item->forceFill(['store_id' => $sid]);
            $item->setRelation('store', $sid ? $stores->get($sid) : null);
        }

        return $items;
    }

    /** The pharmacy-only fields added to a product row, beside the shared ones. */
    protected function pharmacyExtras(Item $item): array
    {
        $cheapest = $item->getAttribute('cheapest_store');
        $details = $item->relationLoaded('pharmacy_item_details') ? $item->pharmacy_item_details : null;

        return [
            'store_count' => (int) $item->getAttribute('store_count'),
            'prescription_required' => (bool) $details?->is_prescription_required,
            'cheapest_store' => is_array($cheapest) ? $cheapest : null,
        ];
    }

    /** The model-facing suffix for a pharmacy row: how many pharmacies sell it, and the Rx flag. */
    protected function pharmacyLineSuffix(array $product): string
    {
        $suffix = '';

        if (($product['store_count'] ?? 0) > 0) {
            $suffix .= ' (at '.$product['store_count'].' pharmacies)';
        }

        if (! empty($product['prescription_required'])) {
            $suffix .= ' [prescription required]';
        }

        return $suffix;
    }

    /**
     * Prices a cart's medicine lines from the listing of the pharmacy each line belongs to, the
     * way CartService does for the app's cart: the catalogue row carries no discount of its own.
     * One query per store.
     */
    protected function overlayPharmacyCartListings(iterable $carts): void
    {
        collect($carts)
            ->filter(fn ($cart) => $cart->item instanceof Item && $cart->item->store_id === null && $cart->store_id)
            // Lines can share one loaded item; each needs its own copy for its own pharmacy.
            ->each(fn ($cart) => $cart->setRelation('item', clone $cart->item))
            ->groupBy('store_id')
            ->each(fn ($storeCarts, $storeId) => app(PharmacyStoreItemService::class)->withStoreListings($storeCarts->pluck('item'), (int) $storeId));
    }
}
