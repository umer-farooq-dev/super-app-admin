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
 * A store under review keeps its item management in the vendor app, as it does in the panel
 * (settled 2026-10-31): items for a regular store, vehicles for a rental provider, services for
 * a service provider. Everything else -- orders, trips, bookings, reviews -- still answers
 * `403 store_under_review` until the admin approves it.
 */
class VendorAppPendingStoreItemsTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Pending', 'l_name' => 'Owner', 'email' => 'pending-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'auth_token' => Str::random(40), 'login_remember_token' => Str::random(40),
        ]);
    }

    public function test_a_pending_store_manages_its_items_in_the_app(): void
    {
        $store = $this->pendingStore('grocery');

        $category = DB::table('categories')->value('id');

        foreach (['get-items-list?limit=10&offset=1', 'item/pending/item/list?limit=10&offset=1', 'categories', 'addon', 'unit', 'attributes',
            "categories/childes/{$category}", "categories/category-wise-products/{$category}?limit=10&offset=1", 'store-category/list?limit=10&offset=1'] as $path) {
            $this->getJson('/api/v1/vendor/'.$path, $this->headers($store))->assertOk();
        }

        foreach (['current-orders', 'item/reviews', 'coupon/list'] as $path) {
            $this->getJson('/api/v1/vendor/'.$path, $this->headers($store))
                ->assertForbidden()->assertJsonPath('errors.0.code', 'store_under_review');
        }
    }

    public function test_a_pending_rental_provider_manages_its_vehicles_in_the_app(): void
    {
        $store = $this->pendingStore('rental', 'Rental');

        foreach (['vehicle/list?limit=10&offset=1', 'category/list', 'brand/list', 'rental-config'] as $path) {
            $this->getJson('/api/v1/rental/vendor/'.$path, $this->headers($store))->assertOk();
        }

        foreach (['vehicle/reviews', 'trip/list/all'] as $path) {
            $this->getJson('/api/v1/rental/vendor/'.$path, $this->headers($store))
                ->assertForbidden()->assertJsonPath('errors.0.code', 'store_under_review');
        }
    }

    public function test_a_pending_service_provider_manages_its_services_in_the_app(): void
    {
        $store = $this->pendingStore('service', 'Service');

        foreach (['service/list?limit=10&offset=1', 'service/pending-list?limit=10&offset=1', 'service/gallery?limit=10&offset=1'] as $path) {
            $this->getJson('/api/v1/vendor/'.$path, $this->headers($store))->assertOk();
        }

        foreach (['service/reviews', 'booking/list', 'service/store-setup'] as $path) {
            $this->getJson('/api/v1/vendor/'.$path, $this->headers($store))
                ->assertForbidden()->assertJsonPath('errors.0.code', 'store_under_review');
        }
    }

    public function test_a_pending_service_provider_manages_its_services_in_the_panel(): void
    {
        $store = $this->pendingStore('service', 'Service');
        $panel = $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $store->id,
        ]);

        $panel->get(route('vendor.service.list'))->assertOk();
        $panel->get(route('vendor.service.pending-list'))->assertOk();
        $panel->get(route('vendor.service.booking.list'))->assertRedirect(route('vendor.dashboard'));
    }

    public static function categoryPages(): array
    {
        return [
            'grocery' => ['grocery', null, ['vendor.category.add', 'vendor.category.add-sub-category', 'vendor.store-category.list', 'vendor.item.get-categories']],
            'pharmacy' => ['pharmacy', null, ['vendor.category.add', 'vendor.pharmacy-item.categories']],
            'rental' => ['rental', 'Rental', ['vendor.vehicle_category.list', 'vendor.vehicle_brand.list']],
            // Not `vendor.store-category.list`: for a provider that page follows the admin's "provider can
            // create category" setting (Helpers::vendorCategoryStatus()), not the review gate.
            'service' => ['service', 'Service', ['vendor.category.add', 'vendor.service.get-categories']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('categoryPages')]
    public function test_a_pending_store_opens_its_category_pages_in_the_panel(string $moduleType, ?string $addon, array $routes): void
    {
        $store = $this->pendingStore($moduleType, $addon);

        foreach ($routes as $route) {
            $this->actingAs($this->vendor, 'vendor')->withSession([
                'login_remember_token' => $this->vendor->login_remember_token, StoreContext::SESSION_KEY => $store->id,
            ])->get(route($route))->assertOk();
        }
    }

    private function pendingStore(string $moduleType, ?string $addon = null): Store
    {
        if ($addon && ! addon_published_status($addon)) {
            $this->markTestSkipped("the {$addon} addon is not published");
        }

        $template = Store::withoutGlobalScopes()->approved()->withModuleType($moduleType)->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped("dataset needs an approved {$moduleType} store");
        }

        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Pending store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'pending-store-'.Str::random(6).'@example.test',
            'slug' => 'pending-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_PENDING,
            'status' => 0,
            // A copied subscription store would have no plan row, and the plan check would
            // refuse it before the review gate is reached.
            'store_business_model' => 'commission',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }

    private function headers(Store $store): array
    {
        return [
            'Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner',
            'Accept' => 'application/json', StoreContext::HEADER => $store->id,
        ];
    }
}
