<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * The store-level dashboards draw their item rails as the Business overview's item cards: the
 * store dashboard's Top selling / Top rated items and the service provider's Top services. The
 * admin's service dashboard keeps its list.
 */
class StoreDashboardItemCardsTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    private function approvedStoreOf(string $type): Store
    {
        return Store::withoutGlobalScopes()->approved()->where('status', 1)->whereNotNull('vendor_id')
            ->whereHas('module', fn ($q) => $q->where('module_type', $type))
            ->whereHas('vendor', fn ($q) => $q->where('status', 1))
            ->orderBy('id')->first() ?? $this->markTestSkipped("needs an approved {$type} store");
    }

    public function test_the_store_dashboard_draws_item_cards(): void
    {
        $store = $this->approvedStoreOf('grocery');
        $item = DB::table('items')->where('store_id', $store->id)->value('id') ?? $this->markTestSkipped('needs an item in the store');
        DB::table('items')->where('id', $item)->update(['order_count' => 999999]);

        $html = $this->asVendor(Vendor::findOrFail($store->vendor_id), $store)->get(route('vendor.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('class="mdb-icards"', $html);
        $this->assertMatchesRegularExpression('#<a class="mdb-icard"\s+href="'.preg_quote(route('vendor.item.view', [$item]), '#').'"#', $html);
        $this->assertStringNotContainsString('class="mdb-list"', $html);
    }

    /** A pharmacy's dashboard lists its Recent orders where other stores list Top rated items. */
    public function test_a_pharmacy_dashboard_shows_recent_orders_instead_of_top_rated(): void
    {
        $store = $this->approvedStoreOf('pharmacy');
        $order = \App\Models\Order::withoutGlobalScopes()->withoutRepeatContainer()->where('store_id', $store->id)->latest('updated_at')->value('id')
            ?? $this->markTestSkipped('needs an order of the pharmacy');

        $response = $this->asVendor(Vendor::findOrFail($store->vendor_id), $store)->get(route('vendor.dashboard'))->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('id="recent-orders-view"', $html);
        $this->assertStringNotContainsString('id="top-rated-items-view"', $html);
        $this->assertStringContainsString(route('vendor.order.details', ['id' => $order]), $html);
        $this->assertLessThanOrEqual(6, count($response->viewData('data')['recent_orders']));
    }

    /** The Business rails leave pharmacy stores out, and say so above them. */
    public function test_business_rails_leave_out_pharmacies_and_say_so(): void
    {
        $pharmacy = $this->storeTemplateOrSkip('pharmacy');
        $vendor = $this->makeVendor($pharmacy->zone_id);
        $store = $this->copyStoreTo($vendor, $pharmacy, ['zone_id' => $pharmacy->zone_id]);
        $source = (array) (DB::table('items')->first() ?? $this->markTestSkipped('needs an item to copy'));
        unset($source['id']);
        DB::table('items')->insert(array_merge($source, ['store_id' => $store->id, 'name' => 'Pharmacy own row', 'slug' => 'ph-own-'.Str::random(6), 'order_count' => 50, 'avg_rating' => 5]));

        $html = $this->asVendor($vendor)->get(route('vendor.business.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('Top performer and Most rated do not include pharmacy stores.', $html);
        $this->assertStringNotContainsString('Pharmacy own row', $html);
    }

    /** An item nobody has ordered is not a top seller, so it gets no card there. */
    public function test_top_selling_leaves_out_unsold_items(): void
    {
        $template = $this->storeTemplateOrSkip('grocery');
        $vendor = $this->makeVendor($template->zone_id);
        $store = $this->copyStoreTo($vendor, $template, ['zone_id' => $template->zone_id]);
        $source = (array) (DB::table('items')->where('store_id', $template->id)->first() ?? $this->markTestSkipped('needs an item to copy'));
        unset($source['id']);
        $sold = DB::table('items')->insertGetId(array_merge($source, ['store_id' => $store->id, 'name' => 'Sold one', 'slug' => 'sold-one-'.Str::random(6), 'order_count' => 3, 'avg_rating' => 0]));
        $unsold = DB::table('items')->insertGetId(array_merge($source, ['store_id' => $store->id, 'name' => 'Never sold', 'slug' => 'never-sold-'.Str::random(6), 'order_count' => 0, 'avg_rating' => 0]));

        $html = $this->asVendor($vendor, $store)->get(route('vendor.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString(route('vendor.item.view', [$sold]), $html);
        $this->assertStringNotContainsString(route('vendor.item.view', [$unsold]), $html);
    }

    public function test_the_service_dashboards_cards_for_the_provider_list_for_the_admin(): void
    {
        if (! addon_published_status('Service')) {
            $this->markTestSkipped('needs the Service addon');
        }

        $store = $this->approvedStoreOf('service');
        $service = DB::table('services')->where('store_id', $store->id)->value('id') ?? $this->markTestSkipped('needs a service of the provider');
        DB::table('services')->where('id', $service)->update(['is_approved' => 1, 'rating_count' => 3, 'avg_rating' => 5]);

        $provider = $this->asVendor(Vendor::findOrFail($store->vendor_id), $store)->get(route('vendor.service.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('class="mdb-icards"', $provider);
        $this->assertStringContainsString(route('vendor.service.details.index', $service), $provider);

        $admin = Admin::where('role_id', 1)->first() ?? $this->markTestSkipped('needs a master admin');
        $token = $admin->login_remember_token ?: Str::random(40);
        $admin->forceFill(['is_logged_in' => 1, 'login_remember_token' => $token])->save();
        $this->flushSession();

        $adminHtml = $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $token])
            ->get(route('admin.service.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('class="mdb-icards"', $adminHtml, 'the admin dashboard keeps its list');
    }

    /** With nothing sold or rated yet, each rail shows its own empty state, worded for its level. */
    public function test_empty_rails_use_the_rail_empty_state_with_level_wording(): void
    {
        $template = $this->storeTemplateOrSkip('grocery');
        $vendor = $this->makeVendor($template->zone_id);
        $store = $this->copyStoreTo($vendor, $template, ['zone_id' => $template->zone_id]);

        $business = $this->asVendor($vendor)->get(route('vendor.business.dashboard'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($business, 'mdb-empty mdb-empty--rail'));
        $this->assertStringContainsString('No top performers yet', $business);
        $this->assertStringContainsString('Best sellers from all your stores will appear here once customers start ordering', $business);
        $this->assertStringContainsString('No rated items yet', $business);

        $this->flushSession();
        $storePage = $this->asVendor($vendor, $store)->get(route('vendor.dashboard'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($storePage, 'mdb-empty mdb-empty--rail'));
        $this->assertStringContainsString('No top selling items yet', $storePage);
        $this->assertStringContainsString('Items will appear here once customers leave reviews', $storePage);
        $this->assertStringContainsString('tio-shopping-cart-outlined', $storePage);
    }
}
