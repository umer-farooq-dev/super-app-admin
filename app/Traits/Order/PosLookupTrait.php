<?php

namespace App\Traits\Order;

use App\Models\Item;
use App\Scopes\StoreScope;
use App\Services\Item\PharmacyStoreItemService;
use App\Support\Vendor\StoreContext;
use Illuminate\Support\Facades\Log;

/**
 * The POS screen's item and cart lookups, shared across its split controllers.
 *
 * These four were private helpers on the 1,278-line POSController, and they are here because the
 * dependency map cut across the split the method names suggested (doc section 39.1):
 *
 *   storeItem              -> the catalog screens AND addToCart
 *   get_stocks             -> the catalog screens AND addToCart
 *   cartLine               -> quick_view_card_item and item_stock_view_update, both catalog
 *   cartHasOtherStoreItems -> index (catalog) AND addToCart
 *
 * `storeItem()` is also the ownership guard for every POS item read: it filters on the acting
 * store and `findOrFail`s, so another store's product id answers 404 rather than being priced
 * onto this cart.
 */
trait PosLookupTrait
{
    protected function storeItem($id, array $relations = []): Item
    {
        $store = StoreContext::store();

        $product = $store?->module_type === 'pharmacy'
            ? app(PharmacyStoreItemService::class)->withStoreListing(
                app(PharmacyStoreItemService::class)->posItemQuery($store->id)->with($relations)->findOrFail($id),
                $store->id
            )
            : Item::with($relations)->where('store_id', $store?->id)->findOrFail($id);
        $product->setRelation('store', $store);

        return $product;
    }

    protected function get_stocks($product,$selected_item){
        try {
            if($product->module->module_type == 'food'){
                return null;
            }
            $choice_options=   json_decode($product?->choice_options, true);
            $variation=  json_decode($product?->variations, true);

            if(is_array($choice_options) && is_array($variation)  &&  count($choice_options) == 0 && count($variation) == 0 ){
                return $product->stock ?? null ;
            }

            $choiceNames = array_column($choice_options, 'name');
            $variations = array_map(function ($choiceName) use ($selected_item) {
                return str_replace(' ', '', $selected_item[$choiceName]);
            }, $choiceNames);
            $resultString = implode('-', $variations);
            $stockVariations = json_decode($product->variations, true);
            foreach ($stockVariations as $variation) {
                if ($variation['type'] == $resultString) {
                    $stock = $variation['stock'];
                    break;
                }
            }
        } catch (\Throwable $th) {
            Log::error('vendor.pos_controller.get_stocks_failed', [
                'error' => $th->getMessage(),
                'file' => $th->getFile().':'.$th->getLine(),
            ]);
        }

        return $stock ?? null ;
    }

    protected function cartLine($item_key): ?array
    {
        if ($item_key === null || $item_key === '') {
            return null;
        }

        $cart = session()->get('cart');
        $line = $cart instanceof \Illuminate\Support\Collection
            ? $cart->get($item_key)
            : ($cart[$item_key] ?? null);

        return is_array($line) ? $line : null;
    }

    /**
     * Does the session cart hold an item belonging to a store other than the acting one?
     *
     * `withoutGlobalScope(StoreScope::class)` is the whole point. StoreScope adds
     * `store_id = <acting store>` to every Item query on a vendor-panel request, so the plain
     * `Item::whereIn(...)->where('store_id', '!=', ...)` this used to be asked for
     * `store_id = X AND store_id != X` and could never match -- the guard was dead, and a vendor
     * who switched stores with a non-empty cart kept the old store's lines and could add the new
     * store's items on top of them (doc section 41.4).
     */
    protected function cartHasOtherStoreItems($cart): bool
    {
        $cart_item_ids = collect($cart)
            ->filter(fn ($cart_item) => is_array($cart_item))
            ->pluck('id')
            ->filter()
            ->unique();

        return $cart_item_ids->isNotEmpty()
            && Item::withoutGlobalScope(StoreScope::class)
                ->whereIn('id', $cart_item_ids)
                ->where('store_id', '!=', StoreContext::id())
                ->exists();
    }
}
