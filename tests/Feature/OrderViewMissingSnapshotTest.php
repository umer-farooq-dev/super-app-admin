<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An order line whose item_details snapshot is missing used to 500 the admin order page
 * ("Trying to access array offset on null" at $itemSnapshot['id']). The page now falls back
 * to the live item. The line is blanked inside a transaction that is rolled back.
 */
class OrderViewMissingSnapshotTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_order_page_renders_when_a_line_has_no_snapshot(): void
    {
        $line = DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->join('items', 'items.id', '=', 'order_details.item_id')
            ->where('orders.order_type', '!=', 'parcel')
            ->whereNull('order_details.bundle_group_id')
            ->orderByDesc('order_details.id')
            ->select('order_details.id', 'order_details.order_id', 'orders.module_id', 'items.name')
            ->first();

        $admin = Admin::find(1);

        if (! $line || ! $admin) {
            $this->markTestSkipped('needs admin id 1 and an order line for an existing item');
        }

        DB::table('order_details')->where('id', $line->id)->update(['item_details' => null]);

        $this->actingAs($admin, 'admin')
            ->withSession(['login_remember_token' => $admin->login_remember_token, 'current_module' => $line->module_id])
            ->get(route('admin.order.details', [$line->order_id]))
            ->assertOk()
            ->assertSee($line->name);
    }
}
