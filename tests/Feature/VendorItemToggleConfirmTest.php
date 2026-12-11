<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Every vendor-panel switch that turns an item (or a service or vehicle) on or off, or recommends
 * it, asks first (2026-11-19). The ask is status-toggle.js's own confirm step, driven by
 * data-confirm-on / data-confirm-off; a details page sits outside a table, so it also opts in to
 * that flow with data-ajax="true" -- without it the click navigated straight away.
 */
class VendorItemToggleConfirmTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_item_list_asks_before_status_and_recommended(): void
    {
        $store = $this->storeWith('grocery', 'items', 'store_id');
        $html = $this->on($store)->get(route('vendor.item.list'))->assertOk()->getContent();

        $this->assertSwitchAsks($html, 'vendor-panel/item/status/', 'Turn this item off? Customers will not see or order it.');
        $this->assertSwitchAsks($html, 'vendor-panel/item/recommended/', 'Recommend this item to customers?');
    }

    public function test_the_pharmacy_list_asks_before_status_and_recommended(): void
    {
        $store = $this->storeWith('pharmacy', 'pharmacy_store_items', 'store_id');
        $html = $this->on($store)->get(route('vendor.item.list'))->assertOk()->getContent();

        $this->assertSwitchAsks($html, 'vendor-panel/item/status/', 'Turn this item');
        $this->assertSwitchAsks($html, 'vendor-panel/item/recommended/', 'this item');
    }

    public function test_the_service_list_and_details_ask_before_status(): void
    {
        if (! addon_published_status('Service')) {
            $this->markTestSkipped('Service addon is not published');
        }

        $store = $this->storeWith('service', 'services', 'store_id');
        $serviceId = DB::table('services')->where('store_id', $store->id)->value('id');

        $list = $this->on($store)->get(route('vendor.service.list'))->assertOk()->getContent();
        $this->assertSwitchAsks($list, 'vendor-panel/service/status/', 'Turn this service');
        $this->assertSwitchAsks($list, 'vendor-panel/service/recommended/', 'this service');

        $details = $this->get(route('vendor.service.details.index', $serviceId))->assertOk()->getContent();
        $this->assertSwitchAsks($details, 'vendor-panel/service/status/', 'Turn this service', ajax: true);
    }

    public function test_the_vehicle_list_and_details_ask_before_status(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('Rental addon is not published');
        }

        $store = $this->storeWith('rental', 'vehicles', 'provider_id');
        $vehicleId = DB::table('vehicles')->where('provider_id', $store->id)->value('id');

        $list = $this->on($store)->get(route('vendor.vehicle.list'))->assertOk()->getContent();
        $this->assertSwitchAsks($list, 'vendor-panel/vehicle/status/', 'Turn this vehicle');

        $details = $this->get(route('vendor.vehicle.details', $vehicleId))->assertOk()->getContent();
        $this->assertSwitchAsks($details, 'vendor-panel/vehicle/status/', 'Turn this vehicle', ajax: true);
    }

    /** The <input> whose data-url points at $urlPart carries both confirm texts (and data-ajax when asked). */
    private function assertSwitchAsks(string $html, string $urlPart, string $expectedText, bool $ajax = false): void
    {
        preg_match_all('/<input\b[^>]*>/s', $html, $inputs);
        $switches = array_values(array_filter($inputs[0], fn ($tag) => str_contains($tag, $urlPart)));

        $this->assertNotEmpty($switches, "no switch for {$urlPart}");

        foreach ($switches as $tag) {
            $this->assertStringContainsString('data-confirm-on="', $tag, $urlPart);
            $this->assertStringContainsString('data-confirm-off="', $tag, $urlPart);
            if ($ajax) {
                $this->assertStringContainsString('data-ajax="true"', $tag, $urlPart);
            }
        }

        $this->assertStringContainsString($expectedText, implode(' ', $switches));
    }

    private function storeWith(string $moduleType, string $table, string $column): Store
    {
        $storeId = DB::table($table)->whereNotNull($column)
            ->whereIn($column, Store::withoutGlobalScopes()->approved()->where('status', 1)
                ->whereHas('module', fn ($q) => $q->where('module_type', $moduleType))
                ->whereHas('vendor', fn ($q) => $q->where('status', 1))->pluck('id'))
            ->value($column);

        return Store::withoutGlobalScopes()->find($storeId) ?? $this->markTestSkipped("needs an approved {$moduleType} store with rows in {$table}");
    }

    private function on(Store $store): static
    {
        $vendor = Vendor::findOrFail($store->vendor_id);
        $vendor->forceFill(['login_remember_token' => $vendor->login_remember_token ?: Str::random(40)])->saveQuietly();

        return $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            StoreContext::SESSION_KEY => $store->id,
        ]);
    }
}
