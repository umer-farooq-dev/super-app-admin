<?php

namespace Tests\Feature;

use App\Builder\OrderProvider;
use App\Builder\ReviewProvider;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Builder\Services\StorefrontContext;
use Modules\Builder\ValueObjects\StorefrontScope;
use Tests\TestCase;

/**
 * An order line whose item has since been deleted cannot be reviewed, so the order must not
 * wait for it. Runs against the shared demo database inside a transaction.
 */
class BuilderStorefrontReviewDeletedItemTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_line_for_a_deleted_item_does_not_leave_the_order_reviewable(): void
    {
        $source = Order::withoutGlobalScopes()
            ->where('order_status', 'delivered')->where('order_type', '!=', 'parcel')
            ->whereHas('module', fn ($m) => $m->whereIn('module_type', ['grocery', 'ecommerce', 'food']))
            ->whereHas('details', fn ($d) => $d->whereHas('item'))
            ->with('module:id,module_type')->first() ?? $this->markTestSkipped('a delivered non-pharmacy order must exist');
        $store = Store::withoutGlobalScopes()->findOrFail($source->store_id);
        $user = User::withoutGlobalScopes()->forceCreate(['f_name' => 'Storefront', 'l_name' => 'Reviewer', 'email' => 'builder-review-deleted-'.uniqid().'@example.com',
            'phone' => '+88018'.random_int(10000000, 99999999), 'password' => bcrypt('x'), 'tenant_id' => $store->vendor_id, 'sub_tenant_id' => $store->id]);
        $row = (array) DB::table('orders')->where('id', $source->id)->first();
        unset($row['id']);
        $orderId = DB::table('orders')->insertGetId(['user_id' => $user->id, 'is_guest' => 0, 'delivery_man_id' => null] + $row);
        $detail = (array) DB::table('order_details')->where('order_id', $source->id)->where('item_id', '>', 0)->first();
        unset($detail['id']);
        $ghostItem = (int) DB::table('items')->max('id') + 100000;   // an item since deleted
        DB::table('order_details')->insert(['order_id' => $orderId, 'item_id' => $ghostItem] + $detail);

        $scope = new StorefrontScope(tenantId: $store->vendor_id, subTenantId: $store->id, moduleId: $store->module_id, regionId: $store->zone_id, moduleType: $source->module->module_type);
        app(StorefrontContext::class)->setScope($scope);
        $provider = app(ReviewProvider::class);

        $ctx = $provider->reviewContext($scope, $orderId, $user->id);
        $this->assertCount(0, $ctx['items'], 'no card for an item that no longer exists');
        $this->assertTrue($ctx['allReviewed']);
        $res = $provider->submitItemReview($scope, $orderId, $user->id, $ghostItem, 4, null);
        $this->assertFalse($res['success'], 'deleted item cannot be reviewed: '.json_encode($res));
        $this->assertFalse(app(OrderProvider::class)->customerOrderDetails($scope, $user->id, $orderId)['reviewable'], 'nothing left that can be reviewed');
    }
}
