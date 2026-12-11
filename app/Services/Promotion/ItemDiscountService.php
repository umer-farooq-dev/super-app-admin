<?php

namespace App\Services\Promotion;

use App\Services\BaseService;
use App\Services\Marketing\FlashSaleItemService;

/**
 * The discount on one item or service at one price: a running flash sale, else the larger of the
 * item's own discount and the store-wide rate.
 *
 * Moved here verbatim from `Helpers` (doc section 122): `product_discount_calculate()`,
 * `service_discount_calculate()` and the two private helpers they share, which now delegate. They
 * had to move **together**. `item_store_discount_calculate()` is the fold both end in, and splitting
 * the pair would have left the same 25 lines in two places -- the drift `add_to_cart` suffered
 * (section 119).
 *
 * Twenty files call the product helper (five of them services, four resources, three blade views), and
 * it is called once per item on a listing. That is why the memo below exists, and why this class adds no
 * work per call beyond the `app()` resolution the helper's delegate already pays.
 *
 * Parameter names, `$check_store_discount` included, are the helper's snake_case. Callers pass
 * positionally today; keeping the names stops a future named-argument call from breaking silently
 * (the trap section 115 hit).
 */
class ItemDiscountService extends BaseService
{
    public function productDiscount($product, $price, $store, $check_store_discount = true)
    {
        $discount_percentage = 0;
        $store_discount_percentage = 0;
        $store_discount = null;

        $running_flash_sale = $this->runningFlashSale($product['id']);

        if ($running_flash_sale) {
            $discount_percentage = $running_flash_sale['discount'];
            if ($running_flash_sale['discount_type'] == 'percent') {
                $price_discount = ($price / 100) * $running_flash_sale['discount'];
            } else {
                $price_discount = $running_flash_sale['discount'];
            }

            return [
                'discount_type' => 'flash_sale',
                'discount_amount' => $price_discount,
                'admin_discount_amount' => ($price_discount * $running_flash_sale->flashSale->admin_discount_percentage) / 100,
                'vendor_discount_amount' => ($price_discount * $running_flash_sale->flashSale->vendor_discount_percentage) / 100,
                'discount_percentage' => $discount_percentage ?? 0,
                'original_discount_type' => $running_flash_sale['discount_type'],
            ];
        }
        return $this->itemStoreDiscount($product, $price, $store, $check_store_discount, 'product_discount');
    }

    public function serviceDiscount($service, $price, $store, $check_store_discount = true)
    {
        return $this->itemStoreDiscount($service, $price, $store, $check_store_discount, 'service_discount');
    }

    private function itemStoreDiscount($item, $price, $store, $check_store_discount, string $ownDiscountType)
    {
        $store_discount = null;
        $store_discount_percentage = 0;
        $store_price_discount = 0;

        if ($check_store_discount) {
            $store_discount = app(StoreDiscountResolver::class)->resolve($store);
            if (isset($store_discount)) {
                $store_price_discount = ($price / 100) * $store_discount['discount'];
                $store_discount_percentage = $store_discount['discount'];
            }
        }

        $discount_percentage = $item['discount'];
        if ($item['discount_type'] == 'percent') {
            $price_discount = ($price / 100) * $item['discount'];
        } else {
            $price_discount = $item['discount'];
        }

        $discount_percentage = isset($store_discount) && $price_discount == $store_price_discount ? $store_discount_percentage : $discount_percentage ?? 0;

        $price_discount = max($store_price_discount, $price_discount);
        $discount_type = isset($store_discount) && $price_discount == $store_price_discount ? 'store_discount' : $ownDiscountType;

        return [
            'discount_type' => $discount_type,
            'discount_amount' => $price_discount,
            'discount_percentage' => $discount_type == 'store_discount' ? $store_discount['discount'] : $item['discount'],
            'original_discount_type' => $discount_type == 'store_discount' ? 'percent' : $item['discount_type'],
        ];
    }

    /**
     * The running flash-sale line for an item, or null.
     *
     * **The memo is a function-level `static`, so it is shared by every instance in the process.**
     * That is deliberate and unchanged: this is called per item from a listing, and querying per id
     * made every product listing an N+1. Two consequences worth knowing:
     *
     * - there is exactly ONE copy of it, here. The helpers that used to hold it now delegate, so a
     *   caller going through `Helpers::product_discount_calculate()` and one calling this service
     *   directly read the same memo, not two inconsistent ones;
     * - it lives for the whole process, not "once per request" as the comment inside it says. Under
     *   php-fpm those are the same. In a queue worker or a long-lived test process they are not: a
     *   flash sale that starts or ends after the first call is not seen until the process restarts.
     */
    private function runningFlashSale($itemId)
    {
        // Resolved once per request. This is called per item from
        // product_discount_calculate(), so querying per id made every product
        // listing an N+1.
        static $running_flash_sales = null;

        if ($running_flash_sales === null) {
            $running_flash_sales = app(FlashSaleItemService::class)->runningQuery()->get()->keyBy('item_id');
        }

        return $running_flash_sales[$itemId] ?? null;
    }
}
