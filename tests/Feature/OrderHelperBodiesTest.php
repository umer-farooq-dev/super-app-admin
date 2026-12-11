<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Order;
use App\Models\Store;
use App\Services\Item\VariationService;
use App\Services\Order\DeliveryVerificationOtpService;
use App\Services\Store\StoreOrderQuotaService;
use App\Support\Notification\NotificationGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

/**
 * The six helper bodies lifted for `Admin\OrderController` (doc section 123).
 *
 * They are tested directly, not through the order screens, because the routes that reach them are the
 * state-changing ones (`order/status`, `add-delivery-man`, order creation) and those can notify real
 * people. The dev database has a live SMS gateway and SMS leaves through raw `curl_*`, which no fake
 * can intercept. The probe for this slice therefore excluded every one of those routes on purpose.
 */
class OrderHelperBodiesTest extends TestCase
{
    use DatabaseTransactions;

    private function svc(): VariationService
    {
        return app(VariationService::class);
    }

    private function product(): array
    {
        return ['variations' => json_encode([
            ['type' => 'Small', 'price' => 10, 'stock' => 3],
            ['type' => 'Large', 'price' => 20, 'stock' => 0],
        ])];
    }

    // ---- the variation cluster ------------------------------------------------------------------------

    public function test_a_chosen_variation_resolves_to_its_price_and_stock(): void
    {
        $this->assertSame(['price' => 20, 'stock' => 0], $this->svc()->variationPrice($this->product(), json_encode([['type' => 'Large']])));
        $this->assertSame(['price' => 10, 'stock' => 3], $this->svc()->variationPrice($this->product(), json_encode([['type' => 'Small']])));
    }

    public function test_nothing_matching_gives_zeros_never_null(): void
    {
        $zero = ['price' => 0, 'stock' => 0];

        $this->assertSame($zero, $this->svc()->variationPrice($this->product(), json_encode([['type' => 'Huge']])));
        $this->assertSame($zero, $this->svc()->variationPrice($this->product(), null));
        $this->assertSame($zero, $this->svc()->variationPrice($this->product(), 'not json'));
        $this->assertSame($zero, $this->svc()->variationPrice(['variations' => null], json_encode([['type' => 'Small']])));
    }

    /** The two lookups differ in what they read: the first entry of the list, or the decoded value whole. */
    public function test_the_cart_lookup_reads_the_first_entry_and_the_pos_lookup_reads_the_whole_value(): void
    {
        $product = $this->product();

        // a list: the cart lookup takes element 0, the POS lookup sees a list with no `type` key
        $list = json_encode([['type' => 'Small'], ['type' => 'Large']]);
        $this->assertSame(['price' => 10, 'stock' => 3], $this->svc()->variationPrice($product, $list));
        $this->assertSame(['price' => 0, 'stock' => 0], $this->svc()->posVariationPrice($product, $list));

        // a bare object: the POS lookup reads it, the cart lookup looks for element 0 and finds nothing
        $object = json_encode(['type' => 'Large']);
        $this->assertSame(['price' => 20, 'stock' => 0], $this->svc()->posVariationPrice($product, $object));
        $this->assertSame(['price' => 0, 'stock' => 0], $this->svc()->variationPrice($product, $object));
    }

    /** When two stored variations share a type, the later one wins. */
    public function test_the_last_of_several_matching_variations_wins(): void
    {
        $product = ['variations' => json_encode([
            ['type' => 'Large', 'price' => 20, 'stock' => 1],
            ['type' => 'Large', 'price' => 25, 'stock' => 9],
        ])];

        $this->assertSame(['price' => 25, 'stock' => 9], $this->svc()->variationPrice($product, json_encode([['type' => 'Large']])));
    }

    /**
     * A line with no variation chosen must not pick up a variation that has no name.
     *
     * The matcher compares with `==`, and in PHP `'' == null` is true, so without the early return on a
     * null type an unnamed stored variation (`type` of `''`) would be "matched" by a cart line that chose
     * nothing and its price would be charged. Found by mutation: removing the guard changed nothing in
     * the first version of this file, because no fixture had an unnamed variation.
     */
    public function test_a_line_that_chose_nothing_does_not_match_an_unnamed_variation(): void
    {
        $product = ['variations' => json_encode([['type' => '', 'price' => 99, 'stock' => 9]])];

        $this->assertSame(['price' => 0, 'stock' => 0], $this->svc()->variationPrice($product, json_encode([[]])));
        $this->assertSame(['price' => 0, 'stock' => 0], $this->svc()->posVariationPrice($product, json_encode([])));
    }

    public function test_a_food_shaped_variation_resolves_through_its_label(): void
    {
        $food = json_encode([['name' => 'variation', 'values' => ['label' => ['Large']]]]);

        $this->assertSame(['price' => 20, 'stock' => 0], $this->svc()->variationPrice($this->product(), $food));
    }

    public function test_variation_type_shapes(): void
    {
        $svc = $this->svc();

        $this->assertSame('Large', $svc->variationType(['type' => 'Large']));
        $this->assertSame('Half-Full', $svc->variationType(['values' => ['label' => ['Half', 'Full']]]), 'several labels join with a dash');
        $this->assertNull($svc->variationType(['type' => '']), 'an empty type is null');
        $this->assertNull($svc->variationType(['values' => ['label' => []]]));
        $this->assertNull($svc->variationType('nonsense'), 'not an array');
        $this->assertNull($svc->variationType(null));
    }

    /**
     * A `type` held as an array THROWS today, and the moved method must keep throwing.
     *
     * `?string` is the return type, so `['type' => ['200gm']]` is a TypeError. `VariationLabelFlatteningTest`
     * fails on exactly this today: it documents flattening that the code does not do. If a future change
     * makes this return '200gm', that is a deliberate fix and this test should be updated with it; if it
     * starts passing because the return type was dropped during a move, that is a behaviour change nobody
     * asked for.
     */
    public function test_a_type_held_as_an_array_still_throws_through_the_service_and_the_helper(): void
    {
        foreach ([fn () => $this->svc()->variationType(['type' => ['200gm']]),
                  fn () => Helpers::variationType(['type' => ['200gm']])] as $call) {
            try {
                $call();
                $this->fail('expected a TypeError');
            } catch (\TypeError $e) {
                $this->assertStringContainsString('Return value must be of type ?string', $e->getMessage());
            }
        }
    }

    public function test_the_variation_helpers_are_pure_delegates_with_the_same_signatures(): void
    {
        $product = $this->product();
        $json = json_encode([['type' => 'Small']]);

        $this->assertSame($this->svc()->variationPrice($product, $json), Helpers::variation_price($product, $json));
        $this->assertSame($this->svc()->posVariationPrice($product, json_encode(['type' => 'Small'])), Helpers::pos_variation_price($product, json_encode(['type' => 'Small'])));
        $this->assertSame($this->svc()->variationType(['type' => 'Small']), Helpers::variationType(['type' => 'Small']));

        // the signature, not only the body: a dropped return type would change what a bad shape does
        foreach ([[Helpers::class, 'variationType'], [VariationService::class, 'variationType']] as [$class, $method]) {
            $type = (new ReflectionMethod($class, $method))->getReturnType();
            $this->assertNotNull($type, "$class::$method must keep its return type");
            $this->assertSame('string', $type->getName());
            $this->assertTrue($type->allowsNull());
        }
    }

    // ---- the order quota ----------------------------------------------------------------------------

    /** A store whose newest subscription row is the active one, so `store_sub` resolves. */
    private function subscribedStore(): array
    {
        $row = DB::selectOne("select s.id as store_id, ss.id as sub_id from stores s
            join store_subscriptions ss on ss.store_id = s.id
            where ss.status = 1 and ss.id = (select max(id) from store_subscriptions where store_id = s.id)
            limit 1");
        if (! $row) {
            $this->markTestSkipped('no store whose newest subscription row is active');
        }

        return [(int) $row->store_id, (int) $row->sub_id];
    }

    private function quota(int $subId): string
    {
        return (string) DB::table('store_subscriptions')->where('id', $subId)->value('max_order');
    }

    public function test_a_subscription_store_with_a_numeric_quota_is_counted_one_up(): void
    {
        [$storeId, $subId] = $this->subscribedStore();
        DB::table('stores')->where('id', $storeId)->update(['store_business_model' => 'subscription']);
        DB::table('store_subscriptions')->where('id', $subId)->update(['max_order' => '10']);

        // a FRESH instance: `store_sub` is a latestOfMany with a where, and a stale model keeps old relations
        $store = Store::withoutGlobalScopes()->find($storeId);

        $this->assertTrue(app(StoreOrderQuotaService::class)->increment($store));
        $this->assertSame('11', $this->quota($subId));
    }

    public function test_an_unlimited_quota_is_left_alone(): void
    {
        [$storeId, $subId] = $this->subscribedStore();
        DB::table('stores')->where('id', $storeId)->update(['store_business_model' => 'subscription']);
        DB::table('store_subscriptions')->where('id', $subId)->update(['max_order' => 'unlimited']);

        $this->assertTrue(app(StoreOrderQuotaService::class)->increment(Store::withoutGlobalScopes()->find($storeId)));
        $this->assertSame('unlimited', $this->quota($subId));
    }

    public function test_a_commission_store_is_never_counted_even_with_a_subscription_row(): void
    {
        [$storeId, $subId] = $this->subscribedStore();
        DB::table('stores')->where('id', $storeId)->update(['store_business_model' => 'commission']);
        DB::table('store_subscriptions')->where('id', $subId)->update(['max_order' => '10']);

        $this->assertTrue(app(StoreOrderQuotaService::class)->increment(Store::withoutGlobalScopes()->find($storeId)));
        $this->assertSame('10', $this->quota($subId));
    }

    /** A store whose newest subscription is inactive has a null `store_sub` (doc section 121); nothing is counted and nothing errors. */
    public function test_a_store_with_no_active_subscription_is_skipped_without_error(): void
    {
        [$storeId, $subId] = $this->subscribedStore();
        DB::table('stores')->where('id', $storeId)->update(['store_business_model' => 'subscription']);
        DB::table('store_subscriptions')->where('id', $subId)->update(['max_order' => '10', 'status' => 0]);

        $store = Store::withoutGlobalScopes()->find($storeId);
        $this->assertNull($store->store_sub, 'the fixture must really leave store_sub null');

        $this->assertTrue(app(StoreOrderQuotaService::class)->increment($store));
        $this->assertSame('10', $this->quota($subId));
    }

    public function test_the_quota_helper_remains_a_pure_delegate(): void
    {
        [$storeId, $subId] = $this->subscribedStore();
        DB::table('stores')->where('id', $storeId)->update(['store_business_model' => 'subscription']);
        DB::table('store_subscriptions')->where('id', $subId)->update(['max_order' => '5']);

        $this->assertTrue(Helpers::increment_order_count(Store::withoutGlobalScopes()->find($storeId)));
        $this->assertSame('6', $this->quota($subId), 'the helper must reach the same body');
    }

    // ---- the delivery OTP: closed gate ONLY --------------------------------------------------------

    /**
     * NEVER call the sender with the gate open.
     *
     * `Sms::deliver()` goes out through raw `curl_*`, which `Http::fake()` does not intercept, and the
     * gateway config is cached in a process-wide static, so deactivating a gateway inside a test is not
     * seen once anything has loaded it. On the dev database `2factor` was active in live mode. So this
     * test does not try to make the open branch safe: it refuses to run unless the gate is closed, and
     * the open branch is covered only by byte-identity of the moved body (doc section 123).
     */
    public function test_with_the_gate_closed_nothing_is_sent_and_null_comes_back(): void
    {
        if (NotificationGate::allows('customer', 'customer_delivery_verification_otp', 'sms_status')) {
            $this->markTestSkipped('the delivery-OTP gate is OPEN in this database: calling the sender would text a real number');
        }

        $order = new Order();

        $this->assertNull(app(DeliveryVerificationOtpService::class)->send($order));
        $this->assertNull(Helpers::sendOrderDeliveryVerificationOtp($order), 'and the helper reaches the same body');
    }

    public function test_the_otp_service_keeps_the_single_order_parameter(): void
    {
        $params = (new ReflectionMethod(DeliveryVerificationOtpService::class, 'send'))->getParameters();

        $this->assertCount(1, $params);
        $this->assertSame('order', $params[0]->getName());
    }
}
