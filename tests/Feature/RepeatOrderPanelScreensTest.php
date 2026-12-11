<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Order;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The three repeat-order panel screens, on both surfaces. They had no test, and all six looked
 * the order up inline -- the vendor three with a store filter, the admin three without -- which
 * is now one pair of finders on RepeatOrderService.
 *
 * The guard case is the point of the pair: a vendor asking for another store's repeat order must
 * get "no data", not that order's customer, address and whole delivery series.
 */
class RepeatOrderPanelScreensTest extends TestCase
{
    use DatabaseTransactions;

    private Order $order;

    private Vendor $vendor;

    private Store $foreignStore;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $order = Order::withoutGlobalScopes()
            ->whereNotNull('store_id')
            ->whereHas('details')
            ->whereHas('store', fn ($store) => $store->whereHas('vendor'))
            ->latest('id')
            ->first();

        $admin = Admin::where('role_id', 1)->first();

        if (! $order || ! $admin) {
            $this->markTestSkipped('dataset has no order with details, or no admin');
        }

        $foreign = Store::withoutGlobalScopes()
            ->where('id', '!=', $order->store_id)
            ->whereNotNull('vendor_id')
            ->first();

        if (! $foreign) {
            $this->markTestSkipped('dataset has no second store');
        }

        // The dataset carries no repeat order, so make this one a weekly series of itself.
        DB::table('orders')->where('id', $order->id)->update(['repeat_type' => 'weekly', 'parent_order_id' => null]);

        $this->order = $order->fresh();
        $this->vendor = Vendor::findOrFail($order->store->vendor_id);
        $this->foreignStore = $foreign;
        $this->admin = $admin;
    }

    public function test_the_vendor_sees_its_own_repeat_order(): void
    {
        $this->asVendor()->get(route('vendor.order.repeat', $this->order->id))->assertOk();
        $this->asVendor()->get(route('vendor.order.repeat-invoice', $this->order->id))->assertOk();
    }

    public function test_the_admin_sees_the_repeat_order(): void
    {
        $this->asAdmin()->get(route('admin.order.repeat', $this->order->id))->assertOk();
        $this->asAdmin()->get(route('admin.order.repeat-invoice', $this->order->id))->assertOk();
    }

    public function test_a_vendor_of_another_store_gets_no_data(): void
    {
        $foreignVendor = Vendor::findOrFail($this->foreignStore->vendor_id);

        foreach (['vendor.order.repeat', 'vendor.order.repeat-invoice'] as $route) {
            $response = $this->actingAs($foreignVendor, 'vendor')
                ->withSession(['login_remember_token' => $foreignVendor->login_remember_token])
                ->get(route($route, $this->order->id));

            // "No data found" is a Toastr warning plus a redirect back, not a 404.
            $response->assertRedirect();
            $this->assertStringNotContainsString(
                (string) $this->order->order_amount,
                (string) $response->getContent(),
                $route.' leaked a foreign order'
            );
        }
    }

    public function test_an_order_that_is_not_a_repeat_order_is_no_data(): void
    {
        DB::table('orders')->where('id', $this->order->id)->update(['repeat_type' => null]);

        $this->asVendor()->get(route('vendor.order.repeat', $this->order->id))->assertRedirect();
        $this->asAdmin()->get(route('admin.order.repeat', $this->order->id))->assertRedirect();
    }

    public function test_cancel_refuses_a_foreign_store_and_a_missing_id(): void
    {
        $foreignVendor = Vendor::findOrFail($this->foreignStore->vendor_id);

        $this->actingAs($foreignVendor, 'vendor')
            ->withSession(['login_remember_token' => $foreignVendor->login_remember_token])
            ->post(route('vendor.order.repeat-cancel', $this->order->id), ['reason' => 'nope'])
            ->assertRedirect();

        $this->assertNull($this->order->fresh()->canceled);

        $this->asVendor()
            ->post(route('vendor.order.repeat-cancel', 99999999), ['reason' => 'nope'])
            ->assertRedirect();
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token]);
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token]);
    }
}
