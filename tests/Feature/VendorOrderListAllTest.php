<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\System\BusinessSettingService;
use App\Support\Settings\BusinessRules;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The vendor order list's "All" tab 500'd with "Undefined variable $allExclusions": the
 * closures for that tab never imported it. It only ran when neither the platform lets stores
 * confirm orders nor the store delivers itself -- so that is the case set up here.
 *
 * The confirmation model is mocked rather than saved: writing the setting would mean flushing
 * the shared settings cache, which then keeps the test's value after the rollback.
 */
class VendorOrderListAllTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_all_tab_and_its_export_render(): void
    {
        $this->partialMock(BusinessSettingService::class, function ($mock) {
            $mock->shouldReceive('value')->passthru()->byDefault();
            $mock->shouldReceive('value')->with('order_confirmation_model', false)->andReturn('deliveryman');
        });
        $this->assertFalse(BusinessRules::storeConfirmsOrder());

        $store = Store::withoutGlobalScopes()
            ->where('status', 1)
            ->where('store_business_model', 'commission')
            ->where('self_delivery_system', 0)
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->first();
        $vendor = $store ? Vendor::find($store->vendor_id) : null;

        if (! $vendor) {
            $this->markTestSkipped('needs an active commission store without self delivery');
        }

        $session = ['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => $store->id];

        $this->actingAs($vendor, 'vendor')->withSession($session)
            ->get(route('vendor.order.list', ['status' => 'all']))
            ->assertOk();

        $this->actingAs($vendor, 'vendor')->withSession($session)
            ->get(route('vendor.order.export', ['file_type' => 'excel', 'status' => 'all', 'type' => 'all']))
            ->assertOk();
    }
}
