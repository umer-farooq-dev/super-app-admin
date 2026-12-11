<?php

namespace App\Services\Vendor;

use App\Models\Store;
use App\Services\BaseService;
use App\Support\Vendor\StoreContext;

/**
 * The store the vendor panel is working on, as `Helpers::get_store_data()` has always answered it.
 *
 * The body is moved here verbatim (doc section 121) and the helper now delegates to it, because 46
 * files outside the panel refactor still call it -- among them `OrderService`, which was a service
 * reaching into `CentralLogics` for the current store.
 *
 * **This is not `StoreContext::store()`, and it is not interchangeable with it.** Both return the
 * same store. This one also runs {@see self::shareSubscriptionPackage()} first, and that is why the
 * obvious simplification -- replace `Helpers::get_store_id()` with `StoreContext::id()` -- is wrong:
 * it silently drops the relation copy. `OrderService` already carries a comment saying so, and the
 * `Vendor/OrderController` swaps must go through {@see self::storeId()}, not around it.
 *
 * What the copy is *for*: it saves a query. The panel loads the store's `store_sub` with its
 * `package`, and the view then reads `store_sub_update_application->package` -- a second relation
 * object over the same row. Copying the loaded relation across avoids that second query, and avoids
 * a lazy-load violation on any path that eager-loaded only the first. It changes no value anyone
 * can read. Its absence costs one silent query in production, and a LazyLoadingViolation only where
 * the ban is armed AND the store came from a multi-model collection -- so a page test with a
 * single-store fixture does not notice it missing (`VendorStoreScopeTest` passes with the copy
 * deleted; measured). `PanelStoreServiceTest` asserts it directly for that reason.
 *
 * The copy is skipped for an employee: they have no subscription screens.
 */
class PanelStoreService extends BaseService
{
    public function storeData()
    {
        $store = StoreContext::store();

        if (! StoreContext::isEmployee()) {
            $this->shareSubscriptionPackage($store);
        }

        return $store;
    }

    /** The current store's id, through the same path as {@see self::storeData()}, side effect included. */
    public function storeId()
    {
        return $this->storeData()?->id;
    }

    private function shareSubscriptionPackage(?Store $store): void
    {
        $application = $store?->store_sub_update_application;

        if (! $application || $application->relationLoaded('package')) {
            return;
        }

        // Only worth doing when `package` is already on store_sub: the point is to save the
        // query, and reading an unloaded relation here pays exactly the query it was avoiding --
        // which the API lazy-load sweep catches on any path that did not eager-load it.
        if (! $store->store_sub?->relationLoaded('package')) {
            return;
        }

        if ($store->store_sub->getKey() === $application->getKey()) {
            $application->setRelation('package', $store->store_sub->package);
        }
    }
}
