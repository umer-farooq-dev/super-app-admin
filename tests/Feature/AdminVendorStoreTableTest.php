<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Services\Vendor\VendorLayoutService;
use App\Services\Vendor\VendorManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * The admin's vendor page lists the vendor's stores in the vendor panel's store-list format: SL,
 * the action column pinned, the catalogue counted as the store switcher counts it, and a
 * subscription plan with its real price and days (the package was loaded without them, so every
 * plan read "0.00 · 0 seconds").
 */
class AdminVendorStoreTableTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    private function asAdmin(): static
    {
        $admin = Admin::where('role_id', 1)->first() ?? $this->markTestSkipped('needs a master admin');
        $token = $admin->login_remember_token ?: Str::random(40);
        $admin->forceFill(['is_logged_in' => 1, 'login_remember_token' => $token])->save();

        return $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $token]);
    }

    public function test_the_store_table_follows_the_vendor_panel_format(): void
    {
        $vendorId = DB::table('stores')->whereNotNull('vendor_id')->where('approval_status', Store::APPROVAL_APPROVED)->value('vendor_id')
            ?? $this->markTestSkipped('needs a vendor with an approved store');

        $response = $this->asAdmin()->get(route('admin.users.vendor.view', $vendorId))->assertOk();
        $html = $response->getContent();
        $stores = $response->viewData('stores');
        $rows = $response->viewData('rows');

        $this->assertStringContainsString('table--sticky-actions', $html);
        $this->assertStringContainsString('#admin-vendor-stores .table.card-table', $html, 'the vendor table geometry is applied');

        $switcher = app(VendorLayoutService::class)->catalogueCounts(collect($stores->items()));
        foreach ($stores as $store) {
            $this->assertSame($switcher[$store->id]['count'] ?? 0, $rows[$store->id]['catalogue'], "store {$store->id}'s item count");
        }
    }

    /** A verified store carries the verified badge beside its name, here and on the vendor's own list. */
    public function test_a_verified_store_shows_the_badge_on_both_lists(): void
    {
        if (! \App\CentralLogics\Helpers::get_business_settings('verified_seller_badge')) {
            $this->markTestSkipped('needs the verified seller badge setting on');
        }
        $store = Store::withoutGlobalScopes()->approved()->whereNotNull('vendor_id')
            ->whereHas('module', fn ($q) => $q->where('module_type', '!=', 'service'))
            ->whereHas('storeConfig', fn ($q) => $q->where('verified_seller', 1))
            ->first() ?? $this->markTestSkipped('needs an approved verified store');
        $badge = '#store-name-row">.*?'.preg_quote($store->name, '#').'.*?tio-verified text-success#s';

        $admin = $this->asAdmin()->get(route('admin.users.vendor.view', [$store->vendor_id, 'search' => $store->name]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression($badge, $admin);

        $this->flushSession();
        $vendor = $this->asVendor($store->vendor)->get(route('vendor.business.stores.index', ['search' => $store->name]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression($badge, $vendor);
    }

    public function test_a_subscription_plan_shows_its_price_and_days(): void
    {
        $store = Store::withoutGlobalScopes()->approved()->where('store_business_model', 'subscription')
            ->whereHas('store_sub_update_application.package', fn ($q) => $q->where('validity', '>', 0))
            ->first() ?? $this->markTestSkipped('needs an approved store on a subscription package');
        $package = $store->store_sub_update_application->package;

        $service = app(VendorManagementService::class);
        $page = $service->storesOfVendorPage($store->vendor, 'stores', new \Illuminate\Http\Request(['search' => $store->name]));
        $row = $service->storeRows($page)[$store->id] ?? $this->fail('the store is listed');

        $this->assertSame($package->package_name, $row['plan']);
        $this->assertStringContainsString(' / '.$package->validity.' ', $row['planNote']);
    }
}
