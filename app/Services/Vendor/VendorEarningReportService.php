<?php

namespace App\Services\Vendor;

use App\Models\Store;
use App\Support\Vendor\StoreContext;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which stores each earning report covers in the vendor panel.
 *
 * At the Business level the report is split into tabs the way the admin's
 * `admin/transactions/report/store-earning-report?tab=` is: Order modules, Rental module and
 * Service module. A Rental or Service tab is offered only when its addon is published and the
 * vendor has an approved provider of that kind. At the store level the open store's module
 * decides which report it gets.
 */
class VendorEarningReportService
{
    public const TAB_ORDER = 'order';

    public const PROVIDER_TABS = ['rental' => 'Rental', 'service' => 'Service'];

    /** The store-level report each provider module uses instead of the order report. */
    public const PROVIDER_REPORT_ROUTES = [
        'rental' => 'vendor.report.earning-report',
        'service' => 'vendor.service.report.earning-report',
    ];

    /** The tabs this vendor gets, in the admin's order: [key => label]. */
    public function tabs(): array
    {
        $types = $this->approvedStores()->pluck('module.module_type')->unique();
        $tabs = [];

        if ($types->contains(fn ($type) => ! array_key_exists($type, self::PROVIDER_TABS)) || $types->isEmpty()) {
            $tabs[self::TAB_ORDER] = translate('Order modules');
        }

        foreach (self::PROVIDER_TABS as $type => $addon) {
            if (addon_published_status($addon) && $types->contains($type)) {
                $tabs[$type] = translate($addon.' module');
            }
        }

        return $tabs;
    }

    /** The asked-for tab when the vendor has it, else the first one they do. */
    public function activeTab(array $tabs, mixed $requested): string
    {
        return array_key_exists((string) $requested, $tabs) ? (string) $requested : (string) array_key_first($tabs);
    }

    /** The order report's stores: every reachable store that is not a rental or service provider. */
    public function orderStoreIds(array $storeIds): array
    {
        return Store::withoutGlobalScopes()->whereIn('id', $storeIds)
            ->whereDoesntHave('module', fn ($module) => $module->whereIn('module_type', array_keys(self::PROVIDER_TABS)))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** The store picker on the Business-level order tab. */
    public function orderStores(): Collection
    {
        return $this->approvedStores()
            ->reject(fn (Store $store) => array_key_exists($store->module?->module_type, self::PROVIDER_TABS))
            ->values();
    }

    /** The provider picker on a Business-level rental or service tab. */
    public function providers(string $moduleType): Collection
    {
        return $this->approvedStores()
            ->filter(fn (Store $store) => $store->module?->module_type === $moduleType)
            ->values();
    }

    /**
     * The providers a Business-level rental or service report covers: the vendor's own approved
     * providers of that kind, or the one picked. Never `all`, which the module reports read as
     * every provider on the platform.
     */
    public function providerIds(string $moduleType, mixed $picked = null): array
    {
        return $this->providersAmong($moduleType, StoreContext::reportStoreIds($picked));
    }

    /**
     * The approved providers of that kind among these stores. The vendor app passes its own list:
     * there a request with no `storeId` header resolves to the owner's first approved store, not
     * to the Business level, so `StoreContext::reportStoreIds()` would hand back that one store.
     */
    public function providersAmong(string $moduleType, array $storeIds): array
    {
        return Store::withoutGlobalScopes()->approved()->withModuleType($moduleType)
            ->whereIn('id', $storeIds)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function approvedStores(): Collection
    {
        return Store::withoutGlobalScopes()->with(['module:id,module_type', 'translations'])
            ->whereIn('id', StoreContext::accessibleStoreIds())
            ->approved()->orderBy('id')->get(['id', 'name', 'module_id']);
    }
}
