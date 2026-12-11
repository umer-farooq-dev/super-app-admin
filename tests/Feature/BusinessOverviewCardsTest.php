<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Order;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\Vendor\BusinessOverviewService;
use App\Services\Vendor\VendorLayoutService;
use App\Services\Vendor\VendorManagementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * The Business overview's cards, the store switcher and the admin's vendor page agree: items,
 * services and vehicles add up to the switcher's per-store counts, orders are every order, trip
 * and booking, and the Services / Vehicles cards and the trip / booking blocks appear only for a
 * vendor with a Service / Rental provider -- in the panel, the app and the admin page.
 */
class BusinessOverviewCardsTest extends TestCase
{
    use BuildsVendorRoleFixtures;
    use DatabaseTransactions;

    public function test_the_catalogue_cards_add_up_to_the_store_switcher(): void
    {
        $vendor = $this->vendorWithMostKinds();
        $stores = Store::withoutGlobalScopes()->with('module')->where('vendor_id', $vendor->id)->get();
        $switcher = app(VendorLayoutService::class)->catalogueCounts($stores);
        $cards = $this->cards($vendor);

        $catalogue = ($cards['items']['total'] ?? 0) + ($cards['services']['total'] ?? 0) + ($cards['vehicles']['total'] ?? 0);

        // The listed rows only: pending requests are not in the count.
        $this->assertSame(array_sum(array_column($switcher, 'count')), $catalogue);
    }

    public function test_the_app_and_the_admin_page_show_the_same_cards(): void
    {
        $vendor = $this->vendorWithMostKinds();
        $admin = app(VendorManagementService::class)->overview($vendor);

        $vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();
        $response = $this->getJson('/api/v1/vendor/business/analytics?period=overall', [
            'Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner',
        ])->assertOk();
        $cards = $response->json('content.overview_cards');

        // Stores: approved, with the pending ones under them -- the admin's own figures.
        $this->assertSame(['total' => $admin['stores']['approved'], 'pending' => $admin['stores']['pending']], $cards['stores']);
        $this->assertSame($admin['stores']['approved'], $admin['kpis'][0]['value']);
        $this->assertSame(['total' => $admin['orders']['total'], 'ongoing' => $admin['orders']['running']], $cards['orders']);
        $this->assertSame($response->json('content.total_orders'), $cards['orders']['total']);

        foreach (['items', 'services', 'vehicles'] as $kind) {
            $this->assertSame($admin[$kind] ?? null, $cards[$kind] ?? null, "the {$kind} card");
        }

        $this->assertSame(array_keys($cards), array_column($admin['kpis'], 'key'), 'the same cards on the admin page');
    }

    public function test_services_vehicles_and_their_order_blocks_need_a_provider(): void
    {
        $overview = app(BusinessOverviewService::class);
        $without = Vendor::whereHas('stores', fn ($q) => $q->withoutGlobalScopes())
            ->whereDoesntHave('stores', fn ($q) => $q->withoutGlobalScopes()->whereHas('module', fn ($m) => $m->whereIn('module_type', ['rental', 'service'])))
            ->first() ?? $this->markTestSkipped('needs a vendor with no Rental or Service provider');

        $this->assertSame(['stores', 'items', 'orders'], array_keys($this->cards($without)));
        $this->assertSame(['order'], array_keys($overview->counters($without, 'overall')['sections']));

        $with = $this->vendorWithMostKinds();
        $types = Store::withoutGlobalScopes()->with('module')->where('vendor_id', $with->id)->get()->map(fn ($s) => $s->module?->module_type);
        $kinds = $overview->kinds($types);
        $cards = $this->cards($with);
        $sections = array_keys($overview->counters($with, 'overall')['sections']);

        $this->assertSame($kinds['service'], isset($cards['services']));
        $this->assertSame($kinds['rental'], isset($cards['vehicles']));
        $this->assertSame($kinds['service'], in_array('service', $sections, true));
        $this->assertSame($kinds['rental'], in_array('rental', $sections, true));
    }

    /** For plain orders, "not finished yet" is the admin's running statuses exactly. */
    public function test_the_ongoing_part_of_plain_orders_is_the_admins_running_orders(): void
    {
        $vendor = $this->vendorWithMostKinds();
        $overview = app(BusinessOverviewService::class);
        $order = $overview->counters($vendor, 'overall')['sections']['order'] ?? $this->markTestSkipped('the vendor runs no store that takes orders');

        $unfinished = array_sum(array_intersect_key($order['statuses'], array_flip(['pending', 'awaiting_payment', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'])));
        $running = Order::withoutGlobalScopes()->withoutRepeatContainer()->whereIn('store_id', $overview->storeIds($vendor))
            ->whereIn('order_status', VendorManagementService::RUNNING_ORDER_STATUSES)->count();

        $this->assertSame($running, $unfinished);
    }

    public function test_both_panels_draw_the_same_cards_with_pending_only(): void
    {
        $vendor = $this->vendorWithMostKinds();

        // One pending request on an ordinary store, read at the Business level, where no store
        // is selected for the panel's StoreScope.
        $storeId = DB::table('stores')->join('modules', 'modules.id', '=', 'stores.module_id')
            ->where('stores.vendor_id', $vendor->id)->whereNotIn('modules.module_type', ['rental', 'service'])->value('stores.id');
        $template = (array) (DB::table('temp_products')->first() ?? $this->markTestSkipped('needs a temp_products row to copy'));

        if ($storeId) {
            unset($template['id']);
            DB::table('temp_products')->insert(['store_id' => $storeId, 'is_rejected' => 0] + $template);
        }

        $cards = $this->cards($vendor);
        $panel = $this->asVendor($vendor)->get(route('vendor.business.dashboard'))->assertOk()->getContent();
        $this->flushSession();
        $adminPage = $this->asAdmin()->get(route('admin.users.vendor.view', $vendor->id))->assertOk()->getContent();

        foreach ([$panel, $adminPage] as $html) {
            $this->assertStringNotContainsString('Active:', $this->section($html), 'no active line on any card');
            $this->assertSame(count($cards), substr_count($this->section($html), 'class="mdb-kpi mdb-tone--'));

            foreach (['stores' => 'Stores', 'items' => 'Items', 'services' => 'Services', 'vehicles' => 'Vehicles', 'orders' => 'Orders'] as $key => $label) {
                if (isset($cards[$key])) {
                    $this->assertStringContainsString('>'.number_format($cards[$key]['total']).'<', $this->card($html, $label), "{$label} total");
                }
            }

            if ($storeId) {
                $this->assertStringContainsString('>'.number_format($cards['items']['pending']).'<', $this->card($html, 'Items'));
                $this->assertGreaterThan(0, $cards['items']['pending']);
            }
        }
    }

    private function cards(Vendor $vendor): array
    {
        $overview = app(BusinessOverviewService::class);

        return $overview->overviewCards($vendor, $overview->counters($vendor, 'overall'));
    }

    private function asAdmin(): static
    {
        $admin = Admin::where('role_id', 1)->first() ?? $this->markTestSkipped('needs a master admin');
        $token = $admin->login_remember_token ?: Str::random(40);
        $admin->forceFill(['is_logged_in' => 1, 'login_remember_token' => $token])->save();

        return $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $token]);
    }

    /** The card row only: both pages carry other mdb-kpi rows (the admin's wallet) below it. */
    private function section(string $html): string
    {
        $start = strpos($html, 'mdb-kpis mdb-kpis--fit');
        $this->assertNotFalse($start, 'the card row is drawn');

        $end = strpos($html, 'mdb-kpis', $start + 30) ?: (strpos($html, 'mdb-status-group', $start) ?: strlen($html));

        return substr($html, $start, $end - $start);
    }

    /** One card's markup, by its label. */
    private function card(string $html, string $label): string
    {
        $row = $this->section($html);
        $start = strpos($row, '<span class="mdb-kpi__label">'.$label.'</span>');
        $this->assertNotFalse($start, "a {$label} card is drawn");
        $end = strpos($row, 'mdb-kpi mdb-tone--', $start) ?: strlen($row);

        return substr($row, $start, $end - $start);
    }

    /** The vendor running the most kinds of store (ordinary, rental, service) in this dataset. */
    private function vendorWithMostKinds(): Vendor
    {
        $vendorId = DB::table('stores')->join('modules', 'modules.id', '=', 'stores.module_id')
            ->join('vendors', 'vendors.id', '=', 'stores.vendor_id')->where('vendors.status', 1)
            ->selectRaw("stores.vendor_id, COUNT(DISTINCT CASE WHEN modules.module_type IN ('rental','service') THEN modules.module_type ELSE 'item' END) AS kinds")
            ->groupBy('stores.vendor_id')->orderByDesc('kinds')->orderBy('stores.vendor_id')->value('stores.vendor_id');

        return $vendorId ? Vendor::findOrFail($vendorId) : $this->markTestSkipped('needs a vendor with a store');
    }
}
