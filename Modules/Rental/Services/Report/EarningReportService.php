<?php

namespace Modules\Rental\Services\Report;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Services\Vendor\VendorEarningReportService;
use Illuminate\Http\Request;

/**
 * What the three rental earning report screens need besides the report itself (doc section 85).
 *
 * The reports themselves live in `Modules\Rental\Traits\RentalReportGeneratorTrait` (1,422 lines),
 * which the three controllers and `ProviderReportService` share -- a real shared home, left where
 * it is for the same reason §74 left RideShare's. What the controllers still did for themselves was
 * read the filters and look up the provider, which is the model query and the `Helpers::` call that
 * put two of them on the ratchet lists. That, and only that, is here.
 *
 * `all` rather than null is the "no filter" value throughout, because that is the string the trait
 * compares against.
 */
class EarningReportService
{
    /** The module filter. The rental screens are module-scoped but the control is optional. */
    public function moduleId(Request $request): string
    {
        return $request->query('module_id', 'all');
    }

    /** The provider picked in the **admin** screen's filter; `all` when none is. */
    public function adminProviderId(Request $request): string
    {
        return $request->query('store_id', 'all');
    }

    /**
     * The provider a **provider-panel** report covers: the store the panel is on, never a request
     * parameter, so the screen cannot be pointed at someone else's earnings.
     *
     * `Helpers::get_store_id()` and not `StoreContext::id()`: the helper also shares the store's
     * subscription package with the views, which the report layout reads.
     *
     * At the Business level no store is open, and `all` would mean every rental provider on the
     * platform: the report covers the vendor's own approved rental providers, or the one picked.
     */
    public function currentProviderId(Request $request): string|array
    {
        if ($storeId = Helpers::get_store_id()) {
            return (string) $storeId;
        }

        return app(VendorEarningReportService::class)->providerIds('rental', $request->query('store_id'));
    }

    /** The store the provider panel is on, for the page header and the sheet's name. */
    public function currentStore(): ?Store
    {
        return Helpers::get_store_data();
    }

    /**
     * The name the admin sheet prints in its header.
     *
     * `All` for no filter **and** for an id that is not there -- a stale filter prints "All" rather
     * than 404, which is what this export has always done.
     */
    public function providerName(mixed $providerId): string
    {
        return is_numeric($providerId) ? (Store::find($providerId)?->name ?? 'All') : 'All';
    }
}
