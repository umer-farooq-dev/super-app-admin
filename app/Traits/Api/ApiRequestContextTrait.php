<?php

namespace App\Traits\Api;

use App\Models\Store;
use App\Services\Vendor\VendorEarningReportService;
use App\Services\Zone\ZoneService;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait ApiRequestContextTrait
{
    public function pageParams(Request $request): array
    {
        return ['per_page' => $this->perPage($request), 'page' => $this->page($request)];
    }

    /**
     * The store this vendor-API request works on — chosen by VendorTokenIsValid through
     * StoreContext (the storeId header, else the owner's first store or the employee's own).
     * The fallback covers a request that set 'vendor' without passing that middleware.
     */
    protected function vendorStore(Request $request): mixed
    {
        return StoreContext::store() ?? $request->input('vendor')?->stores[0] ?? null;
    }

    protected function vendorStoreId(Request $request): mixed
    {
        return $this->vendorStore($request)?->id;
    }

    /**
     * Which report a vendor report endpoint serves, and over which stores -- the panel's report
     * tabs (VendorEarningReportService). With the storeId header: that store, its module deciding
     * the report. Without it, the app's Business level: `?tab=` order, rental or service, over
     * the vendor's stores of that kind or the one picked in `?store_id=`. Null when the vendor
     * does not have the tab asked for: Rental and Service need the addon and at least one
     * approved provider of that kind.
     *
     * @return array{tab: string, store_ids: int[]}|null
     */
    protected function reportScope(Request $request): ?array
    {
        if ($this->atStoreLevel($request)) {
            $type = (string) StoreContext::store()?->module?->module_type;

            return [
                'tab' => array_key_exists($type, VendorEarningReportService::PROVIDER_TABS) ? $type : VendorEarningReportService::TAB_ORDER,
                'store_ids' => [(int) $this->vendorStoreId($request)],
            ];
        }

        $requested = $request->query('tab');

        // App builds from before the tabs send no `tab`: they keep the report they had, the order
        // report over every store of the vendor.
        if ($requested === null) {
            return ['tab' => VendorEarningReportService::TAB_ORDER, 'store_ids' => $this->businessReportStoreIds($request)];
        }

        $reports = app(VendorEarningReportService::class);
        $tabs = $reports->tabs();

        if (! is_string($requested) || ! array_key_exists($requested, $tabs)) {
            return null;
        }

        $tab = $reports->activeTab($tabs, $requested);
        $storeIds = $this->businessReportStoreIds($request);

        return [
            'tab' => $tab,
            'store_ids' => $tab === VendorEarningReportService::TAB_ORDER
                ? $reports->orderStoreIds($storeIds)
                : $reports->providersAmong($tab, $storeIds),
        ];
    }

    /**
     * A Rental or Service report's providers: the storeId header's store, else the vendor's
     * approved providers of that kind, or the one picked in `?store_id=`. Never `all`, which the
     * module reports read as every provider on the platform.
     *
     * @return int[]
     */
    protected function reportProviderIds(Request $request, string $moduleType): array
    {
        return $this->atStoreLevel($request)
            ? [(int) $this->vendorStoreId($request)]
            : app(VendorEarningReportService::class)->providersAmong($moduleType, $this->businessReportStoreIds($request));
    }

    /** The answer when reportScope() finds no such tab for this vendor. */
    protected function reportTabRefused(): JsonResponse
    {
        return $this->errorResponse(config('response.forbidden_403'), translate('This report is not available for your business'), 'tab');
    }

    /** A request with no storeId header still resolves a store (the owner's first approved one), so the header decides. */
    private function atStoreLevel(Request $request): bool
    {
        return (string) $request->header(StoreContext::HEADER) !== '' && $this->vendorStoreId($request);
    }

    /** @return int[] */
    private function businessReportStoreIds(Request $request): array
    {
        $picked = $request->query('store_id');

        return StoreContext::canAccess($picked) ? [(int) $picked] : StoreContext::accessibleStoreIds();
    }

    protected function vendorId(Request $request): mixed
    {
        return $request->input('vendor')?->id;
    }

    protected function deliveryMan(): mixed
    {
        return auth('delivery_men')->user();
    }

    protected function deliveryManId(): mixed
    {
        return auth('delivery_men')->id();
    }

    protected function applyZoneIds(Request $request): array
    {
        $zoneIdHeader = $request->hasHeader('zoneId') ? $request->header('zoneId') : null;

        // The vendor app sends `storeId`, not `zoneId`: use that store's zone rather than the
        // default zone, which may not even carry the store's module.
        if (($zoneIdHeader === null || $zoneIdHeader === '') && is_numeric($request->header(StoreContext::HEADER))) {
            $storeZoneId = Store::withoutGlobalScopes()->whereKey((int) $request->header(StoreContext::HEADER))->value('zone_id');
            $zoneIdHeader = $storeZoneId ? json_encode([(int) $storeZoneId]) : null;
        }

        $zoneIds = app(ZoneService::class)->resolveZoneIds(
            $zoneIdHeader,
            $request->hasHeader('moduleId') ? $request->header('moduleId') : null,
        );

        $request->headers->set('zoneId', json_encode($zoneIds));

        return $zoneIds;
    }

    protected function zoneIds(Request $request): array
    {
        $decoded = json_decode((string) $request->header('zoneId'), true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function headerModuleId(Request $request): ?int
    {
        $moduleId = $request->header('moduleId') ? getModuleId($request->header('moduleId')) : null;

        return is_numeric($moduleId) ? (int) $moduleId : null;
    }

    protected function isServiceModuleContext(): bool
    {
        $module = config('module.current_module_data');

        return service_addon_active()
            && $module
            && ($module['module_type'] ?? null) === 'service'
            && (int) ($module['status'] ?? 0) === 1;
    }

    protected function currentModuleId(): mixed
    {
        return config('module.current_module_data')['id'] ?? null;
    }

    protected function currentModuleServesAllZones(): mixed
    {
        return config('module.current_module_data')['all_zone_service'] ?? null;
    }

    protected function translationRows(Request $request): array
    {
        $raw = $request->input('translations');

        if (is_array($raw)) {
            return $raw;
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    protected function orderOwner(Request $request): array
    {
        return [
            'user_id' => $request->user ? $request->user->id : $request->input('guest_id'),
            'is_guest' => $request->user ? 0 : 1,
        ];
    }

    protected function cartOwner(Request $request): array
    {
        return [
            'user_id' => $request->user ? $request->user->id : $request->input('guest_id'),
            'is_guest' => $request->user ? 0 : 1,
            'module_id' => getModuleId($request->header('moduleId')),
        ];
    }

    protected function cartStoreId(Request $request): ?int
    {
        $storeId = $request->input('store_id');

        if ($storeId === null || $storeId === '') {
            return null;
        }

        return is_numeric($storeId) ? (int) $storeId : Store::where('slug', $storeId)->value('id');
    }

    protected function apiContext(Request $request): array
    {
        return [
            'zone_ids' => $this->zoneIds($request),
            'zone_header' => $request->header('zoneId'),
            'module_id' => $this->currentModuleId(),
            'customer_id' => auth('api')->id(),
            'type' => $request->query('type', 'all'),
            'longitude' => $request->header('longitude'),
            'latitude' => $request->header('latitude'),
        ];
    }
}
