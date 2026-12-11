<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Vehicle;
use Modules\Service\Entities\Service;
use Tests\TestCase;

class VendorBusinessAnalyticsProviderScopesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_analytics_splits_pending_stores_and_items_by_service_and_rental_providers(): void
    {
        $vendor = Vendor::find(223);
        if (! $vendor) {
            $this->markTestSkipped('Vendor 223 (service and rental providers, some pending) is not in this database.');
        }
        $vendor->forceFill(['auth_token' => Str::random(40)])->save();

        $stores = Store::withoutGlobalScopes()->with('module:id,module_type')->where('vendor_id', 223)->get();
        $of = fn (string $type) => $stores->filter(fn ($s) => $s->module?->module_type === $type);

        $response = $this->getJson('/api/v1/vendor/business/analytics', ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner'])->assertOk();

        $service = $of('service');
        $rental = $of('rental');
        $response
            ->assertJsonPath('content.service_providers.pending_stores', $service->where('approval_status', Store::APPROVAL_PENDING)->count())
            ->assertJsonPath('content.service_providers.total_items', Service::withoutGlobalScopes()->whereIn('store_id', $service->pluck('id'))->count())
            ->assertJsonPath('content.rental_providers.pending_stores', $rental->where('approval_status', Store::APPROVAL_PENDING)->count())
            ->assertJsonPath('content.rental_providers.total_items', Vehicle::withoutGlobalScopes()->whereIn('provider_id', $rental->pluck('id'))->count());

        $this->assertGreaterThan(0, $response->json('content.service_providers.pending_stores'));
    }

    public function test_a_vendor_without_service_or_rental_providers_gets_neither_key(): void
    {
        $vendorId = Store::withoutGlobalScopes()->join('modules', 'modules.id', '=', 'stores.module_id')
            ->groupBy('stores.vendor_id')->havingRaw("sum(modules.module_type in ('service','rental')) = 0")->value('stores.vendor_id');
        $vendor = $vendorId ? Vendor::find($vendorId) : null;
        if (! $vendor) {
            $this->markTestSkipped('dataset needs a vendor with only ordinary stores');
        }
        $vendor->forceFill(['auth_token' => Str::random(40)])->save();

        $content = $this->getJson('/api/v1/vendor/business/analytics', ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner'])->assertOk()->json('content');

        $this->assertArrayNotHasKey('service_providers', $content);
        $this->assertArrayNotHasKey('rental_providers', $content);
    }
}
