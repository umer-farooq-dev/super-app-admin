<?php

namespace App\Services\Store;

use App\Models\Item;
use App\Models\Store;
use App\Models\TempProduct;
use App\Services\BaseService;
use App\Services\Item\ItemService;
use Illuminate\Support\Facades\DB;

/**
 * Everything a store owns, removed when the store is.
 *
 * Deleting a store used to leave its catalogue and most of its content behind. Of the 56 tables
 * keyed by a store -- 43 by `store_id`, 13 by a Rental or Service `provider_id` -- only 7 carry a
 * foreign key, and the four delete paths (the vendor panel, admin Store Management, and the Rental
 * and Service provider pages) each cleaned a slightly different five things. Everything else
 * survived, pointing at a row that no longer existed.
 *
 * This runs from `Store::deleting`, so all four paths get it and a fifth cannot forget. Nothing is
 * wrapped in a transaction: the content goes before the store row, so a failure part-way leaves the
 * store in place and re-running the delete finishes the job.
 *
 * Full delete/keep list and the reasoning behind each line:
 * Documentation/multi-store/multi-store-test-cases.md, finding F-27.
 */
class StoreDeletionService extends BaseService
{
    /**
     * The store's own content: for each table, the column holding the store's id.
     *
     * What is deliberately absent, and must not be added without reading F-27 first:
     *
     * - **Money and history.** `orders`, `order_taxes`, `order_transactions`, `expenses`,
     *   `disbursement_details`, `disbursement_withdrawal_methods`, `store_subscriptions`,
     *   `subscription_transactions`, `subscription_billing_and_refund_histories`. Order history
     *   survives a deleted product on its own: `order_details.item_details` is a snapshot taken
     *   at order time and both order views read it null-safely.
     * - **The vendor's people, not the store's.** `delivery_men`, `vehicle_drivers` and
     *   `servicemen` belong to the vendor and work in one zone (decision #33). `forStore()`
     *   resolves a store's people by vendor + zone, and the `store_id` / `provider_id` column on
     *   those tables is history that current code no longer writes -- so deleting by it would
     *   remove people still serving the vendor's other stores. `vendor_employees` and
     *   `employee_roles` are the vendor's too (decision #25); only the access pivots go.
     * - **Would break something else.** `user_infos` is the store's chat participant identity and
     *   conversations reference it by id. `user_notifications` have already been delivered to
     *   customers.
     * - **Handled already.** `discounts`, `store_schedule`, `store_configs`, `translations` and
     *   `pharmacy_store_items` in code; `bogo_offer_store`, `bundles`, `happy_hour_store`,
     *   `reels`, `store_items` and `carts` by the database.
     */
    private const CORE = [
        'add_ons' => 'store_id',
        'advertisements' => 'store_id',
        'campaign_store' => 'store_id',
        'coupons' => 'store_id',
        'item_campaigns' => 'store_id',
        'prescription_offers' => 'store_id',
        'reviews' => 'store_id',
        'store_categories' => 'store_id',
        'store_notification_settings' => 'store_id',
        'vendor_driver_stores' => 'store_id',
        'vendor_employee_stores' => 'store_id',
        'wishlists' => 'store_id',
    ];

    /**
     * A Rental provider's own rows. `vehicles` is here as well as in the module's own `destroy`,
     * because the vendor panel deletes a provider without going through that controller.
     * `trips`, `trip_transactions` and `trip_deposits` are money and stay.
     */
    private const RENTAL = [
        'rental_carts' => 'provider_id',
        'rental_wishlishes' => 'provider_id',
        'vehicle_identities' => 'provider_id',
        'vehicle_reviews' => 'provider_id',
        'vehicles' => 'provider_id',
    ];

    /**
     * A Service provider's own rows. `service_bookings` and `booking_transactions` are money and
     * stay -- provider earnings are summed from the latter.
     */
    private const SERVICE = [
        'custom_service_bidding_offers' => 'provider_id',
        'custom_service_request_ignores' => 'store_id',
        'service_campaigns' => 'store_id',
        'service_reviews' => 'store_id',
        'services' => 'store_id',
        'temp_services' => 'store_id',
    ];

    public function purge(Store $store): void
    {
        $this->purgeCatalogue($store);

        foreach ($this->tables() as $table => $column) {
            DB::table($table)->where($column, $store->id)->delete();
        }
    }

    /**
     * An addon's rows are swept only while that addon is published. A disabled addon's data is
     * left exactly as it is, to come back with it.
     */
    private function tables(): array
    {
        return array_merge(
            self::CORE,
            addon_published_status('Rental') ? self::RENTAL : [],
            addon_published_status('Service') ? self::SERVICE : [],
        );
    }

    /**
     * Products go one at a time through the cascade a single delete already uses -- the pending
     * edit, the carts holding it, the image and video files, the translations and the taxables --
     * rather than a second copy of that list here. A pending product that never had a parent item
     * is not reached by the first loop, which is what the second one is for.
     *
     * Global scopes are off for the same reason the `pharmacy_store_items` line in
     * `Store::booted()` has them off: StoreScope and ZoneScope would hide rows that still have to
     * go. Chunked so a large catalogue is not held in memory at once.
     */
    private function purgeCatalogue(Store $store): void
    {
        $items = app(ItemService::class);

        Item::withoutGlobalScopes()->where('store_id', $store->id)
            ->chunkById(100, fn ($chunk) => $chunk->each(fn (Item $item) => $items->deleteForPanel($item)));

        TempProduct::withoutGlobalScopes()->where('store_id', $store->id)
            ->chunkById(100, fn ($chunk) => $chunk->each(fn (TempProduct $temp) => $items->deleteForPanel($temp)));
    }
}
