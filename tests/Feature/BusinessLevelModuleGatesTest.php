<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Http\Middleware\ProviderRentalModuleCheckMiddleware;
use App\Http\Middleware\ProviderServiceModuleCheckMiddleware;
use App\Http\Middleware\VendorMiddleware;
use App\Models\Store;
use App\Models\Vendor;
use App\Navigation\VendorNav;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Driver and serviceman management moved to the Business sidebar (settled 2026-10-18, rule #1):
 * a vendor opens them with no store selected. Three checks were written assuming a store is
 * always on hand and read that null as "refuse" -- 404ing, or permission-denying, the very links
 * the Business sidebar had just offered.
 *
 * `Helpers::get_store_data()` returning null at the Business level is correct by design; these
 * checks now ask "does the vendor run a provider of this kind at all" instead.
 */
class BusinessLevelModuleGatesTest extends TestCase
{
    use DatabaseTransactions;

    private function onBusinessLevel(Vendor $vendor): void
    {
        auth('vendor')->setUser($vendor);

        $memo = (new ReflectionClass(StoreContext::class))->getProperty('memo');
        $memo->setAccessible(true);
        $memo->setValue(null, ['store' => null]);
    }

    private function onStore(Vendor $vendor, Store $store): void
    {
        auth('vendor')->setUser($vendor);

        $memo = (new ReflectionClass(StoreContext::class))->getProperty('memo');
        $memo->setAccessible(true);
        $memo->setValue(null, ['store' => $store->load('module')]);
    }

    private function passes(object $middleware): bool
    {
        try {
            $response = $middleware->handle(Request::create('/x'), fn ($req) => response('OK', 200));

            return $response->getStatusCode() === 200;
        } catch (NotFoundHttpException) {
            return false;
        }
    }

    public function test_rental_module_gate_passes_at_the_business_level_for_a_rental_vendor(): void
    {
        $store = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', 'rental'))->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs a rental store');
        }

        $this->onBusinessLevel(Vendor::findOrFail($store->vendor_id));

        $this->assertTrue($this->passes(app(ProviderRentalModuleCheckMiddleware::class)));
    }

    public function test_rental_module_gate_refuses_a_vendor_with_no_rental_provider(): void
    {
        $rentalVendorIds = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', 'rental'))->pluck('vendor_id');
        $vendor = Vendor::whereHas('stores')->whereNotIn('id', $rentalVendorIds)->first();

        if (! $vendor) {
            $this->markTestSkipped('dataset needs a vendor with no rental provider');
        }

        $this->onBusinessLevel($vendor);

        $this->assertFalse($this->passes(app(ProviderRentalModuleCheckMiddleware::class)));
    }

    public function test_rental_module_gate_still_works_at_the_store_level(): void
    {
        $rentalStore = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', 'rental'))->first();
        $foodStore = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', 'food'))->first();

        if (! $rentalStore || ! $foodStore) {
            $this->markTestSkipped('dataset needs a rental store and a food store');
        }

        $middleware = app(ProviderRentalModuleCheckMiddleware::class);

        $this->onStore(Vendor::findOrFail($rentalStore->vendor_id), $rentalStore);
        $this->assertTrue($this->passes($middleware), 'on its own rental store the gate must still pass');

        $this->onStore(Vendor::findOrFail($foodStore->vendor_id), $foodStore);
        $this->assertFalse($this->passes($middleware), 'on a non-rental store the gate must still refuse');
    }

    public function test_service_module_gate_passes_at_the_business_level_for_a_service_vendor(): void
    {
        $store = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', 'service'))->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs a service store');
        }

        $this->onBusinessLevel(Vendor::findOrFail($store->vendor_id));

        $this->assertTrue($this->passes(app(ProviderServiceModuleCheckMiddleware::class)));
    }

    public function test_service_module_gate_refuses_a_vendor_with_no_service_provider(): void
    {
        $serviceVendorIds = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', 'service'))->pluck('vendor_id');
        $vendor = Vendor::whereHas('stores')->whereNotIn('id', $serviceVendorIds)->first();

        if (! $vendor) {
            $this->markTestSkipped('dataset needs a vendor with no service provider');
        }

        $this->onBusinessLevel($vendor);

        $this->assertFalse($this->passes(app(ProviderServiceModuleCheckMiddleware::class)));
    }

    public function test_deliveryman_permission_at_the_business_level_follows_whether_any_store_can_self_deliver(): void
    {
        // Pick by the rule the grant actually applies — Store::runsOwnDelivery(). Owning a delivery
        // man is not that rule, and neither is `self_delivery_system` on its own: for a
        // SUBSCRIPTION store the package's `self_delivery` decides (decision #33). Picking on the
        // flag landed on store 1, a subscription grocery whose package says no, so the grant was
        // correctly false and this case failed for the wrong reason.
        $selfDeliveryVendorIds = Store::withoutGlobalScopes()->runsOwnDelivery()->distinct()->pluck('vendor_id');

        if ($selfDeliveryVendorIds->isEmpty()) {
            $this->markTestSkipped('dataset needs a store that runs its own delivery');
        }

        $this->onBusinessLevel(Vendor::findOrFail($selfDeliveryVendorIds->first()));
        $this->assertTrue(Helpers::employee_module_permission_check('deliveryman'));

        $noSelfDeliveryVendor = Vendor::whereHas('stores')
            ->whereNotIn('id', $selfDeliveryVendorIds)->first();

        if ($noSelfDeliveryVendor) {
            $this->onBusinessLevel($noSelfDeliveryVendor);
            $this->assertFalse(Helpers::employee_module_permission_check('deliveryman'));
        }
    }

    public function test_deliveryman_permission_still_works_at_the_store_level(): void
    {
        $store = Store::withoutGlobalScopes()->where('self_delivery_system', 1)->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs a self-delivery store');
        }

        $this->onStore(Vendor::findOrFail($store->vendor_id), $store);
        $this->assertTrue(Helpers::employee_module_permission_check('deliveryman'));

        $store->forceFill(['self_delivery_system' => 0])->saveQuietly();
        $this->onStore(Vendor::findOrFail($store->vendor_id), $store);
        $this->assertFalse(Helpers::employee_module_permission_check('deliveryman'));
    }

    /**
     * Reported bug (2026-10-18): the deliveryman sidebar section/links were offered on the
     * Business sidebar, but opening them redirected back to the dashboard. The grant check
     * (Helpers::employee_module_permission_check(), asserted above) already passed -- the leak
     * was VendorNav::context()'s own `self_delivery` flag, which read `$store?->self_delivery_system`
     * directly instead of going through Helpers::storeCapability(), so VendorNav::can()'s extra
     * `visible` condition for the deliveryman units stayed false at the Business level no matter
     * what the grant said.
     */
    public function test_deliveryman_nav_units_are_visible_at_the_business_level_for_a_self_delivery_vendor(): void
    {
        // At the BUSINESS level the question is whether any of the vendor's stores runs its own
        // delivery, so the fixture has to satisfy that rule — `self_delivery_system` alone does
        // not, because a subscription store defers to its package (decision #33). The store-level
        // case above is right to pick on the flag: there the grant reads the column directly.
        $store = Store::withoutGlobalScopes()->runsOwnDelivery()->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs a store that runs its own delivery');
        }

        $this->onBusinessLevel(Vendor::findOrFail($store->vendor_id));
        VendorNav::flush();

        $this->assertTrue(VendorNav::can('deliveryman'));
        $this->assertTrue(VendorNav::can('deliveryman_list'));
    }

    /**
     * Reported bug (2026-10-18): opening http://.../vendor-panel/service/serviceman/list (or
     * /create, or the delivery-man/driver equivalents) from Business Overview redirected to the
     * dashboard. VendorMiddleware::storeGate() treats "no store selected" as "needs a store" for
     * any route not on its VENDOR_LEVEL_ROUTES allowlist, and these three route groups were
     * missing from it even though rule #1 moved their management to the Business sidebar.
     */
    public function test_vendor_level_routes_allowlist_covers_deliveryman_driver_and_serviceman(): void
    {
        $patterns = (new ReflectionClass(VendorMiddleware::class))->getConstant('VENDOR_LEVEL_ROUTES');

        foreach (['vendor.delivery-man.list', 'vendor.driver.list', 'vendor.service.serviceman.list'] as $routeName) {
            $this->assertTrue(
                \Illuminate\Support\Str::is($patterns, $routeName),
                "{$routeName} must be reachable with no store selected (VENDOR_LEVEL_ROUTES)"
            );
        }
    }
}
