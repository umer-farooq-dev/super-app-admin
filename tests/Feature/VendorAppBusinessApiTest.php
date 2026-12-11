<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 7 of the multi-store plan: the vendor app's Business level (no storeId header) and its
 * store level (the header), on the same token.
 */
class VendorAppBusinessApiTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $template;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->approved()->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved grocery/food/pharmacy store');
        }

        $this->template = $template;
        $this->vendor = Vendor::forceCreate([
            'f_name' => 'App', 'l_name' => 'Owner', 'email' => 'app-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $template->zone_id,
            'auth_token' => Str::random(40),
        ]);
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_an_approved_vendor_with_no_store_signs_in_to_the_business_level(): void
    {
        $response = $this->postJson('/api/v1/auth/vendor/login', ['email' => $this->vendor->email, 'password' => 'Secret#12345', 'vendor_type' => 'owner'])
            ->assertOk();

        $this->assertSame('business', $response->json('content.level'));
        $token = $response->json('content.token');

        $this->getJson('/api/v1/vendor/business/analytics', $this->headers($token))->assertOk()
            ->assertJsonPath('content.total_stores', 0)->assertJsonPath('content.has_store', false);
        // A store endpoint has no store to work in.
        $this->getJson('/api/v1/vendor/current-orders', $this->headers($token))->assertForbidden();
    }

    public function test_a_pending_vendor_is_still_refused(): void
    {
        $this->vendor->forceFill(['approval_status' => Vendor::APPROVAL_PENDING, 'status' => 0])->save();

        $this->postJson('/api/v1/auth/vendor/login', ['email' => $this->vendor->email, 'password' => 'Secret#12345', 'vendor_type' => 'owner'])
            ->assertForbidden();
    }

    public function test_the_overview_chart_and_item_rails_cover_the_vendors_stores_only(): void
    {
        $first = $this->copyStore();
        $second = $this->copyStore();
        $template = (array) DB::table('items')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an item to copy');
        }

        unset($template['id']);
        $item = fn (Store $store, array $values) => DB::table('items')->insertGetId(array_merge($template, ['store_id' => $store->id, 'slug' => 'rail-'.Str::random(8)], $values));
        $seller = $item($first, ['order_count' => 9000, 'avg_rating' => 0]);
        $rated = $item($second, ['order_count' => 0, 'avg_rating' => 4.5, 'rating_count' => 2]);
        $item($first, ['order_count' => 0, 'avg_rating' => 0]);

        $selling = $this->getJson('/api/v1/vendor/business/top-selling-items', $this->headers())->assertOk()->json('content.items');
        $this->assertSame([[$seller, 9000, $first->id]], array_map(fn ($i) => [$i['id'], $i['order_count'], $i['store']['id']], $selling));

        $topRated = $this->getJson('/api/v1/vendor/business/top-rated-items', $this->headers())->assertOk()->json('content.items');
        $this->assertSame([[$rated, 4.5, 2, $second->id]], array_map(fn ($i) => [$i['id'], $i['avg_rating'], $i['rating_count'], $i['store']['id']], $topRated));

        // A new vendor has no transactions; the chart is all zeroes, one per month by default.
        $chart = $this->getJson('/api/v1/vendor/business/earning-chart', $this->headers())->assertOk()->json('content');
        $this->assertSame(['this_year', 12, 0], [$chart['period'], count($chart['labels']), (int) array_sum($chart['values'])]);
        $this->assertCount(7, $this->getJson('/api/v1/vendor/business/earning-chart?period=this_week', $this->headers())->json('content.values'));
        $this->assertSame('this_year', $this->getJson('/api/v1/vendor/business/earning-chart?period=bogus', $this->headers())->json('content.period'));
    }

    public function test_every_business_endpoint_answers(): void
    {
        $approved = $this->copyStore();
        $pending = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0, 'store_business_model' => 'none']);

        foreach ([
            '/api/v1/vendor/business/analytics?period=today',
            '/api/v1/vendor/business/earning-chart?period=this_month',
            '/api/v1/vendor/business/top-selling-items',
            '/api/v1/vendor/business/top-rated-items',
            '/api/v1/vendor/business/profile',
            '/api/v1/vendor/business/my-stores',
            '/api/v1/vendor/business/orders?status=pending&order_type=regular',
            '/api/v1/vendor/business/stores',
            '/api/v1/vendor/business/stores?type=requested',
            '/api/v1/vendor/business/stores/details?store_id='.$approved->id,
            '/api/v1/vendor/business/stores/form-data',
            '/api/v1/vendor/business/stores/plan?store_id='.$pending->id,
            '/api/v1/vendor/business/store-wallet?store_id='.$approved->id,
            '/api/v1/vendor/business/config',
            '/api/v1/vendor/business/config/notifications',
            '/api/v1/vendor/notifications',
            '/api/v1/vendor/earning-report',
            '/api/v1/vendor/get-disbursement-report',
        ] as $url) {
            $this->getJson($url, $this->headers())->assertOk();
        }

        // My Stores lists every store, whatever its review state, and carries each one's status.
        $myStores = collect($this->getJson('/api/v1/vendor/business/my-stores', $this->headers())->json('content.stores'))->keyBy('id');
        $this->assertSame(['approved', 1], [$myStores[$approved->id]['approval_status'], $myStores[$approved->id]['status']]);
        $this->assertSame(['pending', 0], [$myStores[$pending->id]['approval_status'], $myStores[$pending->id]['status']]);

        $this->assertSame([$approved->id], array_column($this->getJson('/api/v1/vendor/business/stores', $this->headers())->json('content.stores'), 'id'));
        $requested = $this->getJson('/api/v1/vendor/business/stores?type=requested', $this->headers())->json('content.stores');
        $this->assertSame([[$pending->id, 'pending', true, false]], array_map(fn ($s) => [$s['id'], $s['approval_status'], $s['needs_plan'], $s['can_toggle_active']], $requested));

        $this->getJson('/api/v1/vendor/business/stores/details?store_id='.$this->template->id, $this->headers())->assertNotFound();
    }

    /** The app's add-store payload, minus the business model. */
    private function storePayload(): array
    {
        return [
            'name' => 'App Mart', 'address' => '1 App Road',
            'latitude' => $this->template->latitude, 'longitude' => $this->template->longitude,
            'zone_id' => $this->template->zone_id, 'module_id' => $this->template->module_id,
            'email' => 'app-mart-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'logo' => UploadedFile::fake()->image('logo.png'),
            'cover_photo' => UploadedFile::fake()->image('cover.png'),
            // Str::random can come back without a digit, which the TIN rule refuses.
            'tin' => 'TIN-'.random_int(100000, 999999), 'tin_expire_date' => now()->addYear()->toDateString(),
        ];
    }

    public function test_the_app_cannot_add_a_store_without_a_business_model(): void
    {
        Storage::fake('public');

        $before = DB::table('stores')->where('vendor_id', $this->vendor->id)->count();

        $this->post('/api/v1/vendor/business/stores', $this->storePayload(), $this->headers())
            ->assertStatus(400)
            ->assertJsonPath('errors.0.code', 'business_plan');

        $this->assertSame($before, DB::table('stores')->where('vendor_id', $this->vendor->id)->count(),
            'a refused plan must not leave a store behind');
    }

    public function test_a_store_added_from_the_app_waits_with_its_plan(): void
    {
        Storage::fake('public');

        // The model travels with the details now: one call, not two.
        $created = $this->post('/api/v1/vendor/business/stores',
            $this->storePayload() + ['business_plan' => 'commission'], $this->headers())->assertStatus(201);

        $storeId = $created->json('content.store_id');
        $this->assertSame('pending', $created->json('content.approval_status'));
        $this->assertSame('commission', $created->json('content.store_business_model'));

        $this->putJson('/api/v1/vendor/business/stores/active', ['store_id' => $storeId], $this->headers())
            ->assertForbidden()->assertJsonPath('errors.0.code', 'store_under_review');

        // The store level refuses a store under review.
        $this->getJson('/api/v1/vendor/current-orders', $this->headers() + [StoreContext::HEADER => $storeId])
            ->assertForbidden()->assertJsonPath('errors.0.code', 'store_under_review');

        $this->deleteJson('/api/v1/vendor/business/stores', ['store_id' => $storeId], $this->headers())->assertOk();
        $this->assertNull(DB::table('stores')->where('id', $storeId)->first());
    }

    public function test_the_store_level_lists_only_the_header_stores_orders(): void
    {
        $first = $this->copyStore();
        $second = $this->copyStore();
        $order = DB::table('orders')->whereNotNull('store_id')->where('order_status', 'pending')->first();

        if (! $order) {
            $this->markTestSkipped('no pending order to borrow');
        }

        DB::table('orders')->where('id', $order->id)->update(['store_id' => $second->id]);

        $ids = fn ($storeId) => array_column($this->getJson('/api/v1/vendor/current-orders', $this->headers() + [StoreContext::HEADER => $storeId])->assertOk()->json('content.data') ?? [], 'id');
        $this->assertContains($order->id, $ids($second->id));
        $this->assertNotContains($order->id, $ids($first->id));

        $business = $this->getJson('/api/v1/vendor/business/orders', $this->headers())->assertOk();
        $this->assertContains($order->id, array_column($business->json('content.orders'), 'id'));
        $this->assertGreaterThanOrEqual(1, $business->json('content.counts.pending'));
    }

    public function test_the_store_home_has_its_own_analytics_and_running_order_counts(): void
    {
        $store = $this->copyStore();
        $order = DB::table('orders')->whereNotNull('store_id')->where('order_status', 'confirmed')->first();

        if (! $order) {
            $this->markTestSkipped('no confirmed order to borrow');
        }

        DB::table('orders')->where('id', $order->id)->update(['store_id' => $store->id]);
        $headers = $this->headers() + [StoreContext::HEADER => $store->id];

        $this->getJson('/api/v1/vendor/store-analytics?period=overall', $headers)->assertOk()
            ->assertJsonPath('content.store_id', $store->id)->assertJsonPath('content.total_orders', 1);

        $all = $this->getJson('/api/v1/vendor/current-orders', $headers)->assertOk();
        $this->assertSame(1, $all->json('content.counts.all'));
        $this->assertSame(1, $all->json('content.counts.confirmed'));

        $this->assertCount(1, $this->getJson('/api/v1/vendor/current-orders?status=confirmed', $headers)->json('content.data'));
        $this->assertCount(0, $this->getJson('/api/v1/vendor/current-orders?status=pending', $headers)->json('content.data'));
        $this->assertSame(0, $this->getJson('/api/v1/vendor/current-orders?campaign_only=1', $headers)->json('content.counts.all'));
    }

    public function test_business_config_edits_the_vendor_level_settings(): void
    {
        $store = $this->copyStore(['follows_vendor_schedule' => 1]);

        $this->postJson('/api/v1/vendor/business/config/schedule', ['day' => 2, 'opening_time' => '09:00:00', 'closing_time' => '18:00:00'], $this->headers())
            ->assertOk()->assertJsonCount(1, 'content.schedules');
        $this->assertSame([2], DB::table('store_schedule')->where('store_id', $store->id)->pluck('day')->map(fn ($d) => (int) $d)->all());

        $this->putJson('/api/v1/vendor/business/config', ['store_specific_hours' => 1], $this->headers())
            ->assertOk()->assertJsonPath('content.store_specific_hours', true);
    }

    /**
     * MS_31 — the Ongoing Orders Subscription tab (decision #31, settled as A1): the customer's
     * own Pro subscription, not a recurring order, which 6amMart does not have. Regular stays
     * every order, Pro ones included. Written from the case list in Part 1 C.
     */
    public function test_the_subscription_tab_is_the_orders_of_pro_customers(): void
    {
        $store = $this->copyStore();
        // Two different customers: one order each, or the Pro row would cover both.
        $orders = DB::table('orders')->whereNotNull('store_id')->whereNotNull('user_id')
            ->where('order_status', 'confirmed')->get(['id', 'user_id'])->unique('user_id')->values();

        if ($orders->count() < 2) {
            $this->markTestSkipped('needs confirmed orders from two different customers');
        }

        [$pro, $plain] = [$orders[0], $orders[1]];
        DB::table('orders')->whereIn('id', [$pro->id, $plain->id])->update(['store_id' => $store->id]);

        // One of the two customers holds a Pro subscription, the other does not.
        DB::table('pro_customer_subscriptions')->where('user_id', $plain->user_id)->delete();
        DB::table('pro_customer_subscriptions')->where('user_id', $pro->user_id)->delete();
        DB::table('pro_customer_subscriptions')->insert([
            'user_id' => $pro->user_id, 'plan_id' => 0, 'plan_name' => 'Probe', 'plan_type' => 'paid',
            'plan_price' => 0, 'start_at' => now()->subDay(), 'end_at' => now()->addYear(),
            'status' => 'active', 'auto_renew' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $headers = $this->headers();

        $regular = $this->getJson('/api/v1/vendor/business/orders?order_type=regular', $headers)->assertOk();
        $this->assertSame('regular', $regular->json('content.order_type'));
        $this->assertSame(2, $regular->json('content.counts.all'), 'Regular is every order');

        $subscription = $this->getJson('/api/v1/vendor/business/orders?order_type=subscription', $headers)->assertOk();
        $this->assertSame('subscription', $subscription->json('content.order_type'));
        $this->assertSame(1, $subscription->json('content.counts.all'), 'only the Pro customer\'s');
        $this->assertSame([$pro->id], array_column($subscription->json('content.orders'), 'id'));
    }

    private function headers(?string $token = null): array
    {
        return ['Authorization' => 'Bearer '.($token ?? $this->vendor->auth_token), 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }

    private function copyStore(array $overrides = []): Store
    {
        $raw = (array) DB::table('stores')->where('id', $this->template->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'App store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'app-store-'.Str::random(6).'@example.test',
            'slug' => 'app-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
