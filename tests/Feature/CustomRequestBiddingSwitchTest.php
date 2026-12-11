<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Service\Services\ServiceSettings;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * The admin's bidding switch (`service_bidding_system`) shows or hides customized booking
 * requests in the provider panel and the vendor app alike. On, both offer the feature; off, the
 * panel drops the menu, its pages and the new-request popup, and every app endpoint refuses.
 */
class CustomRequestBiddingSwitchTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    private Store $store;

    private Vendor $vendor;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Service')) {
            $this->markTestSkipped('needs the Service addon');
        }

        $this->store = Store::withoutGlobalScopes()->approved()->where('status', 1)->whereNotNull('vendor_id')
            ->whereHas('module', fn ($q) => $q->where('module_type', 'service'))
            ->whereHas('vendor', fn ($q) => $q->where('status', 1))->orderBy('id')->first()
            ?? $this->markTestSkipped('needs an approved service provider');
        $this->vendor = Vendor::findOrFail($this->store->vendor_id);
        $this->vendor->forceFill(['auth_token' => $token = Str::random(40)])->save();
        $this->headers = ['Authorization' => 'Bearer '.$token, 'vendorType' => 'owner', 'Accept' => 'application/json', StoreContext::HEADER => $this->store->id];
    }

    private function bidding(int $on): void
    {
        DB::table('data_settings')->where('type', 'service_business_settings')->where('key', 'service_bidding_system')->update(['value' => $on]);
        foreach (['cache' => [], 'loaded' => false] as $property => $value) {
            (new \ReflectionProperty(ServiceSettings::class, $property))->setValue(null, $value);
        }
    }

    private function panel(string $route)
    {
        $this->flushSession();

        return $this->asVendor($this->vendor, $this->store)->get(route($route));
    }

    public function test_on_both_the_panel_and_the_app_offer_custom_requests(): void
    {
        $this->bidding(1);

        $this->assertStringContainsString(route('vendor.service.custom-request.list'), $this->panel('vendor.service.dashboard')->getContent());
        $this->panel('vendor.service.custom-request.list')->assertOk();
        $this->panel('vendor.service.custom-request.my-bids')->assertOk();

        $this->assertTrue($this->getJson('/api/v1/config')->json('content.service_module.bidding_system'));
        $this->getJson('/api/v1/vendor/service/custom-requests?type=new', $this->headers)->assertOk();
        $this->getJson('/api/v1/vendor/service/custom-requests?type=my-bids', $this->headers)->assertOk();
    }

    public function test_off_both_the_panel_and_the_app_close_custom_requests(): void
    {
        $this->bidding(0);

        $dashboard = $this->panel('vendor.service.dashboard')->getContent();
        $this->assertStringNotContainsString(route('vendor.service.custom-request.list'), $dashboard, 'no menu entry');
        $this->assertStringNotContainsString('service-request-popup-modal', $dashboard, 'no new-request popup');
        foreach (['vendor.service.custom-request.list', 'vendor.service.custom-request.my-bids', 'vendor.service.custom-request.latest-new'] as $route) {
            $this->panel($route)->assertRedirect();
        }

        $this->assertFalse($this->getJson('/api/v1/config')->json('content.service_module.bidding_system'));
        foreach (['?type=new', '?type=my-bids', '/1'] as $path) {
            $this->getJson('/api/v1/vendor/service/custom-requests'.$path, $this->headers)
                ->assertForbidden()->assertJsonPath('errors.0.message', 'Bidding system is currently disabled');
        }
        $this->postJson('/api/v1/vendor/service/custom-requests/1/bids', ['offer_price' => 10], $this->headers)->assertForbidden();
        $this->deleteJson('/api/v1/vendor/service/bids/1', [], $this->headers)->assertForbidden();
    }
}
