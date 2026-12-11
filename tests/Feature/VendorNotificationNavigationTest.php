<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Vendor;
use App\Support\Notification\NotificationPayload;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QA Vendor-49, checked rather than fixed: following an order notification has to land on that
 * order, and on a vendor with several stores it has to move the panel to the right one first.
 *
 * At the Business overview the feed carries every reachable store's rows, and every other vendor
 * screen answers for one store at a time — so opening a row without switching would show another
 * store's data. `NotificationController::open()` switches, then redirects.
 *
 * The same journey on the phone is the app's to make, so this also pins the two things the backend
 * owes it: the row it serves and the push it sends both have to name the store and the order.
 */
class VendorNotificationNavigationTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{0: Vendor, 1: Order, 2: int} vendor, one of its orders, a notification id */
    private function fixture(): ?array
    {
        $vendorId = DB::table('stores')->select('vendor_id')->whereNotNull('vendor_id')
            ->groupBy('vendor_id')->havingRaw('COUNT(*) > 1')->value('vendor_id');

        if (! $vendorId) {
            return null;
        }

        $storeIds = DB::table('stores')->where('vendor_id', $vendorId)->pluck('id')->all();
        $order = Order::withoutGlobalScopes()->whereIn('store_id', $storeIds)->latest('id')->first();

        if (! $order) {
            return null;
        }

        $vendor = Vendor::findOrFail($vendorId);
        $vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        $id = DB::table('user_notifications')->insertGetId([
            'vendor_id' => $vendorId,
            'store_id' => $order->store_id,
            'data' => json_encode([
                'title' => 'Order notification', 'description' => 'New order alert',
                'order_id' => $order->id, 'type' => 'new_order',
                'module_id' => $order->module_id, 'store_id' => $order->store_id,
                'store_name' => 'Probe store',
            ]),
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$vendor, $order, $id];
    }

    public function test_opening_an_order_notification_switches_store_and_lands_on_the_order(): void
    {
        if (! ($fixture = $this->fixture())) {
            $this->markTestSkipped('dataset needs a vendor with two stores and an order');
        }

        [$vendor, $order, $notificationId] = $fixture;

        StoreContext::forget();
        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            // Standing at the Business overview, where rows from every store are shown.
            StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ])->get(route('vendor.notification.open', ['id' => $notificationId]));

        $response->assertRedirect(route('vendor.order.details', ['id' => $order->id]));

        $this->assertSame($order->store_id, session(StoreContext::SESSION_KEY),
            'the panel must move to the store the notification is about, or the order page shows another store');
    }

    public function test_the_business_feed_carries_rows_from_the_vendors_stores(): void
    {
        if (! ($fixture = $this->fixture())) {
            $this->markTestSkipped('dataset needs a vendor with two stores and an order');
        }

        [$vendor, , $notificationId] = $fixture;

        StoreContext::forget();
        $this->app['auth']->forgetGuards();

        $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ])->get(route('vendor.notification.list'))
            ->assertOk()
            ->assertSee(route('vendor.notification.open', ['id' => $notificationId]), false);
    }

    /**
     * The backfill's rule, and the guard that limits it.
     *
     * `store_id` arrived with multi-store and was first written on 14 Oct 2026; older order rows
     * have none, so `open()` read them as vendor-wide and sent the vendor to the Business
     * dashboard instead of the order. `2026_11_03_000001_backfill_store_id_on_vendor_notifications`
     * recovers the store from `data.order_id` -- but only when that order's store still belongs to
     * the vendor the row was sent to. A store can change hands, and pointing someone at a store
     * they no longer own would have `open()` refuse them outright, which is worse than the
     * dashboard. On the live data that guard held 259 rows back.
     */
    public function test_the_backfill_claims_the_vendors_own_rows_and_leaves_the_rest(): void
    {
        if (! ($fixture = $this->fixture())) {
            $this->markTestSkipped('dataset needs a vendor with two stores and an order');
        }

        [$vendor, $order, ] = $fixture;

        $foreignOrder = Order::withoutGlobalScopes()
            ->whereHas('store', fn ($store) => $store->where('vendor_id', '!=', $vendor->id))
            ->latest('id')->first();

        if (! $foreignOrder) {
            $this->markTestSkipped('dataset needs an order belonging to another vendor');
        }

        $mine = $this->legacyRow($vendor->id, ['type' => 'new_order', 'order_id' => $order->id]);
        $theirs = $this->legacyRow($vendor->id, ['type' => 'new_order', 'order_id' => $foreignOrder->id]);
        $notAnOrder = $this->legacyRow($vendor->id, ['type' => 'subscription', 'order_id' => '']);

        require_once database_path('migrations/2026_11_03_000001_backfill_store_id_on_vendor_notifications.php');
        (require database_path('migrations/2026_11_03_000001_backfill_store_id_on_vendor_notifications.php'))->up();

        $storeOf = fn (int $id) => DB::table('user_notifications')->where('id', $id)->value('store_id');

        $this->assertSame((int) $order->store_id, (int) $storeOf($mine),
            "the vendor's own order row gets its store back");
        $this->assertNull($storeOf($theirs),
            'an order belonging to another vendor must not be written in, or open() would 403');
        $this->assertNull($storeOf($notAnOrder),
            'a subscription notice belongs to no store and stays at the Business level');
    }

    /** A row shaped the way they were written before `store_id` existed. */
    private function legacyRow(mixed $vendorId, array $data): int
    {
        return DB::table('user_notifications')->insertGetId([
            'vendor_id' => $vendorId,
            'store_id' => null,
            'data' => json_encode($data + ['title' => 'Legacy', 'description' => 'Legacy row']),
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** What the phone needs to make the same journey: the store to switch to and the order to open. */
    public function test_the_push_payload_names_the_store_and_the_order(): void
    {
        $payload = NotificationPayload::data([
            'title' => 'Order notification', 'description' => 'New order alert',
            'order_id' => 4321, 'type' => 'new_order', 'store_id' => 77, 'store_name' => 'Probe store',
        ], NotificationPayload::FIREBASE, '99');

        $this->assertSame('77', $payload['store_id'], 'without it the app cannot know which store to open');
        $this->assertSame('Probe store', $payload['store_name']);
        $this->assertSame('4321', $payload['order_id']);
        $this->assertSame('new_order', $payload['type']);
    }
}
