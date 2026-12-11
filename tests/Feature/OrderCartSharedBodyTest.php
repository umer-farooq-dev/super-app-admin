<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Item;
use App\Models\Order;
use App\Models\Store;
use App\Models\Vendor;
use App\Traits\Order\OrderFromCartTrait;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionMethod;
use Tests\TestCase;

/**
 * `add_to_cart` is one body shared by both order panels (doc section 119).
 *
 * It used to be 264 lines duplicated in `Admin\OrderController` and `Vendor\OrderController`. The
 * copies had drifted, but only in the product lookup; the remaining 255 lines were identical once
 * whitespace was normalised. The shared body now lives in `OrderFromCartTrait::add_to_cart()` and
 * each panel supplies its own `resolveCartProduct()`.
 *
 * Two things have to keep holding, and they pull in opposite directions:
 *
 * 1. the shared body must behave the same on both panels, and
 * 2. the lookup must stay different -- the admin reaches any store's item, the vendor is pinned to
 *    its own store.
 *
 * A merge that got (2) wrong would still pass a test that only checked (1), so both are asserted.
 */
class OrderCartSharedBodyTest extends TestCase
{
    use DatabaseTransactions;

    private ?Order $order = null;

    private function fixture(): array
    {
        $order = Order::whereHas('details')->where('order_type', '!=', 'parcel')->first();
        if (! $order) {
            $this->markTestSkipped('no order with details');
        }
        $item = Item::withoutGlobalScopes()->where('store_id', $order->store_id)->first();
        if (! $item) {
            $this->markTestSkipped('no item in that order\'s store');
        }

        return [$order, $item];
    }

    private function postAsAdmin(array $payload)
    {
        $admin = Admin::where('role_id', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('no admin');
        }
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token]);

        return $this->post('admin/order/add-to-cart', $payload, ['X-Requested-With' => 'XMLHttpRequest']);
    }

    private function postAsVendorOf(Order $order, array $payload)
    {
        $store = Store::withoutGlobalScopes()->find($order->store_id);
        $vendor = $store ? Vendor::find($store->vendor_id) : null;
        if (! $vendor) {
            $this->markTestSkipped('no vendor owns that order\'s store');
        }
        $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token]);

        return $this->post('vendor-panel/order/add-to-cart', $payload, ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /** The merge itself: neither controller may carry its own copy again. */
    public function test_the_body_lives_in_the_trait_not_in_either_controller(): void
    {
        $this->assertTrue(method_exists(OrderFromCartTrait::class, 'add_to_cart'),
            'the shared body belongs to the trait');

        foreach ([
            'app/Http/Controllers/Admin/OrderController.php',
            'app/Http/Controllers/Vendor/OrderController.php',
        ] as $file) {
            $this->assertStringNotContainsString(
                'function add_to_cart',
                file_get_contents(base_path($file)),
                "{$file} must not declare add_to_cart again -- a class method silently overrides the trait's"
            );
            $this->assertStringContainsString('function resolveCartProduct', file_get_contents(base_path($file)),
                "{$file} must supply its own product lookup");
        }

        $this->assertTrue((new ReflectionMethod(OrderFromCartTrait::class, 'resolveCartProduct'))->isAbstract(),
            'the lookup is the hook, so the trait must not provide a default');
    }

    /** The shared body: the same stock refusal on both panels, from one source. */
    public function test_both_panels_refuse_an_over_stock_quantity_the_same_way(): void
    {
        [$order, $item] = $this->fixture();
        $payload = ['item_type' => 'item', 'id' => $item->id, 'order_id' => $order->id, 'quantity' => 3];

        $admin = $this->postAsAdmin($payload)->assertOk()->json();
        $vendor = $this->postAsVendorOf($order, $payload)->assertOk()->json();

        $this->assertSame('stock_error', $admin['data'] ?? null);

        // The message itself is pinned, not just the agreement between the panels. A regression in
        // the shared body changes both panels equally, so `assertSame($admin, $vendor)` alone stays
        // green through it -- that gap was found by mutating this very message and watching the
        // test pass.
        $this->assertSame(translate('messages.Requested quantity exceeds stock'), $admin['message'] ?? null,
            'the refusal text comes from the shared body and is part of its contract');

        $this->assertSame($admin, $vendor, 'one body, so both panels must answer identically');
    }

    /** And a line that is accepted is accepted on both. */
    public function test_both_panels_accept_a_plain_item(): void
    {
        [$order, $item] = $this->fixture();
        $payload = ['item_type' => 'item', 'id' => $item->id, 'order_id' => $order->id, 'quantity' => 1];

        $admin = $this->postAsAdmin($payload)->assertOk()->json();
        $vendor = $this->postAsVendorOf($order, $payload)->assertOk()->json();

        $this->assertSame($admin, $vendor);
        $this->assertSame(0, $admin['data'] ?? null,
            'the shared body answers data=0 for an accepted line; pinned so a change to it is visible');
    }

    /**
     * The difference the merge had to preserve.
     *
     * The admin may put another store's item on the order; the vendor may not, because its lookup
     * is scoped to its own store. If a future change points both panels at one lookup, this fails.
     */
    public function test_only_the_admin_can_add_an_item_from_another_store(): void
    {
        [$order, ] = $this->fixture();
        $foreign = Item::withoutGlobalScopes()->where('store_id', '!=', $order->store_id)->first();
        if (! $foreign) {
            $this->markTestSkipped('dataset has no item outside that store');
        }

        $payload = ['item_type' => 'item', 'id' => $foreign->id, 'order_id' => $order->id, 'quantity' => 1];

        $this->assertNotSame('variation_error',
            $this->postAsAdmin($payload)->assertOk()->json()['data'] ?? null,
            'the admin lookup reaches any store');

        $this->assertSame('variation_error',
            $this->postAsVendorOf($order, $payload)->assertOk()->json()['data'] ?? null,
            'the vendor lookup is pinned to its own store');
    }
}
