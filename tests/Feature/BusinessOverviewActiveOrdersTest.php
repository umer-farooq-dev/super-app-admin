<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Vendor;
use App\Services\Vendor\BusinessOverviewService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The Business overview's order status box (settled 2026-11-12): one block per kind of sale
 * (orders; rental trips; service bookings), one tile for every status, and each block's tiles add
 * up to its total exactly. The Orders card is every order, trip and booking: the blocks added up.
 * Same numbers on the panel and in the app's analytics and profile.
 */
class BusinessOverviewActiveOrdersTest extends TestCase
{
    use DatabaseTransactions;

    public function test_every_status_has_a_tile_and_the_tiles_add_up_to_the_orders_card(): void
    {
        // A food / grocery-style store with orders in several statuses, canceled or failed among them.
        $storeId = DB::table('orders')
            ->join('stores', 'stores.id', '=', 'orders.store_id')
            ->join('modules', 'modules.id', '=', 'stores.module_id')
            ->whereNotIn('modules.module_type', ['rental', 'service'])
            ->whereIn('orders.order_status', ['canceled', 'failed'])
            ->value('orders.store_id')
            ?? $this->markTestSkipped('dataset needs a store with a canceled or failed order');

        $vendor = Vendor::forceCreate([
            'f_name' => 'Orders', 'l_name' => 'Card', 'email' => 'orders-card-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'auth_token' => Str::random(40),
            'login_remember_token' => Str::random(40),
        ]);
        DB::table('stores')->where('id', $storeId)->update(['vendor_id' => $vendor->id]);

        $everyOrder = Order::withoutGlobalScopes()->withoutRepeatContainer()->where('store_id', $storeId)->count();
        $byStatus = Order::withoutGlobalScopes()->withoutRepeatContainer()->where('store_id', $storeId)
            ->selectRaw('order_status, COUNT(*) as c')->groupBy('order_status')->pluck('c', 'order_status');

        $counters = app(BusinessOverviewService::class)->counters($vendor, 'overall');
        $orders = $counters['sections']['order'];

        // Only an orders block: the store sells no trips or bookings.
        $this->assertSame(['order'], array_keys($counters['sections']));
        $this->assertSame($everyOrder, $orders['total']);
        $this->assertSame($everyOrder, $counters['orders']);
        $this->assertSame($orders['total'], array_sum($orders['statuses']));

        // The left-out statuses each have their own tile.
        $this->assertSame((int) ($byStatus['canceled'] ?? 0), $orders['statuses']['canceled']);
        $this->assertSame((int) ($byStatus['failed'] ?? 0), $orders['statuses']['failed']);
        $this->assertSame((int) ($byStatus['delivered'] ?? 0), $orders['statuses']['delivered']);
        // Pending is split: waiting for an offline / digital payment, or not.
        $this->assertSame((int) ($byStatus['pending'] ?? 0), $orders['statuses']['pending'] + $orders['statuses']['awaiting_payment']);

        // The grouped figures older app versions read add up to the same total.
        $this->assertSame($everyOrder, array_sum(collect($counters)->only(['pending', 'ongoing', 'delivered', 'canceled', 'refunded'])->all()));

        $this->assertSame($everyOrder, app(BusinessOverviewService::class)->profileCounters($vendor)['orders']);

        $headers = ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
        $this->getJson('/api/v1/vendor/business/analytics', $headers)->assertOk()
            ->assertJsonPath('content.total_orders', $everyOrder)
            ->assertJsonPath('content.status_sections.0.key', 'order')
            ->assertJsonPath('content.status_sections.0.total', $everyOrder)
            ->assertJsonCount(1, 'content.status_sections');
        // The app gets the panel's blocks: the same statuses, in order, with label and share.
        $section = $this->getJson('/api/v1/vendor/business/analytics', $headers)->json('content.status_sections.0');
        $this->assertSame(array_keys($orders['statuses']), array_column($section['statuses'], 'key'));
        $this->assertSame($everyOrder, array_sum(array_column($section['statuses'], 'count')));
        $this->assertSame('Failed', collect($section['statuses'])->firstWhere('key', 'failed')['label']);
        $this->assertSame(['key', 'label', 'tone', 'count', 'share'], array_keys($section['statuses'][0]));
        $this->getJson('/api/v1/vendor/business/profile', $headers)->assertOk()->assertJsonPath('content.counters.orders', $everyOrder);

        // The panel shows one tile per status, with the block total on its label.
        $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            \App\Support\Vendor\StoreContext::SESSION_KEY => \App\Support\Vendor\StoreContext::BUSINESS,
        ])->get(route('vendor.business.dashboard'))->assertOk()
            ->assertSee('Awaiting payment')->assertSee('Refund rejected')->assertSee('Failed')
            ->assertDontSee('Rental trips');
    }
}
