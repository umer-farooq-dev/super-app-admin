<?php

namespace Tests\Feature;

use App\Events\Order\OrderPlaced;
use App\Models\Admin;
use App\Models\Store;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * TEMPORARY characterization harness (doc section 149): POS place_order scenarios, snapshotting every row they write, so a run on the
 * old POSController can be diffed against a run on the refactored one. PROBE_OUT=<file>. Not part of the suite.
 */
class TempPosPlaceOrderGoldenTest extends TestCase
{
    use DatabaseTransactions;

    private array $volatile = ['id', 'order_id', 'created_at', 'updated_at', 'schedule_at', 'otp', 'eta_snapshot', 'transaction_id', 'subscription_id', 'dm_vehicle_id'];

    public function test_golden(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('set PROBE_OUT');
        }
        ini_set('zend.exception_ignore_args', '1');
        Event::fake([OrderPlaced::class, \App\Events\Order\PosOrderPaidFromWallet::class]);

        $item = DB::table('items')->where('status', 1)->whereNotNull('store_id')->where('module_id', '!=', 2)->orderBy('id')->first();
        $this->assertNotNull($item);
        DB::table('items')->where('id', $item->id)->update(['status' => 1, 'is_approved' => 1, 'maximum_cart_quantity' => null, 'available_time_starts' => null,
            'available_time_ends' => null, 'stock' => 500, 'variations' => '[]', 'food_variations' => '[]', 'price' => 100, 'discount' => 0, 'tax' => 0]);
        DB::table('stores')->where('id', $item->store_id)->update(['store_business_model' => 'commission', 'status' => 1, 'active' => 1]);
        $store = Store::withoutGlobalScopes()->find($item->store_id);
        $other = Store::withoutGlobalScopes()->where('id', '!=', $store->id)->first();
        $customer = DB::table('users')->orderBy('id')->first();
        DB::table('users')->where('id', $customer->id)->update(['pro_status' => 0]);

        $admin = Admin::where('role_id', 1)->first();
        $lines = [];
        $svc = app(BusinessSettingService::class);

        $cart = fn (int $qty = 1) => collect([[
            'id' => $item->id, 'item_id' => $item->id, 'item_type' => 'App\\Models\\Item', 'variations' => [], 'variant' => '', 'variation_price' => 0, 'quantity' => $qty, 'price' => 100,
            'name' => 'x', 'discount' => 0, 'image' => 'x.png', 'image_full_url' => '', 'storage' => [], 'add_ons' => [], 'add_on_qtys' => [],
            'maximum_cart_quantity' => null, 'stock_quantity' => null, 'addon_price' => 0,
        ], 'store_id' => $item->store_id]);
        $address = ['distance' => 2, 'delivery_fee' => 10, 'contact_person_name' => 'T', 'contact_person_number' => '1', 'address_type' => 'home', 'address' => 'x', 'latitude' => '1', 'longitude' => '1'];
        $post = ['user_id' => $customer->id, 'type' => 'cash', 'store_id' => $store->id, 'amount' => 500];

        $scenarios = [
            'cod_basic' => [$cart(1), $address, $post, null],
            'cod_qty3' => [$cart(3), $address, $post, null],
            'wallet_ok' => [$cart(2), $address, ['type' => 'wallet'] + $post, fn () => DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 100000])],
            'wallet_short' => [$cart(2), $address, ['type' => 'wallet'] + $post, fn () => DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 0])],
            'no_user' => [$cart(), $address, ['user_id' => null] + $post, null],
            'no_type' => [$cart(), $address, ['type' => null] + $post, null],
            'cart_empty' => [collect([['x' => 1]]), $address, $post, null],
            'no_address' => [$cart(), null, $post, null],
            'bad_store' => [$cart(), $address, ['store_id' => 0] + $post, null],
            'cod_over_max' => [$cart(), $address, $post, function () use ($svc) { $svc->saveValue('max_cod_order_amount', 1); }],
            'wallet_disabled' => [$cart(), $address, ['type' => 'wallet'] + $post, function () use ($svc) { $svc->saveValue('wallet_status', 0); }],
            'unsubscribed' => [$cart(), $address, $post, fn () => DB::table('stores')->where('id', $store->id)->update(['store_business_model' => 'unsubscribed'])],
            'pro_cod' => [$cart(2), $address, $post, fn () => DB::table('users')->where('id', $customer->id)->update(['pro_status' => 1])],
            'pro_wallet' => [$cart(1), $address, ['type' => 'wallet'] + $post, fn () => DB::table('users')->where('id', $customer->id)->update(['pro_status' => 1, 'wallet_balance' => 100000])],
            'item_of_other_store' => [$cart(), $address, ['store_id' => $other->id] + $post, null],
        ];

        $subWith = function (string $max, int $self) use ($store) {
            return function () use ($store, $max, $self) {
                DB::table('stores')->where('id', $store->id)->update(['store_business_model' => 'subscription']);
                DB::table('store_subscriptions')->where('store_id', $store->id)->delete();
                DB::table('store_subscriptions')->insert(['package_id' => 1, 'store_id' => $store->id, 'expiry_date' => '2030-01-01', 'validity' => 30, 'max_order' => $max, 'max_product' => 'unlimited',
                    'pos' => 1, 'mobile_app' => 1, 'chat' => 1, 'review' => 1, 'self_delivery' => $self, 'status' => 1, 'is_trial' => 0, 'total_package_renewed' => 0, 'is_canceled' => 0, 'created_at' => now(), 'updated_at' => now()]);
            };
        };
        $addon = DB::table('add_ons')->where('store_id', $store->id)->first() ?: DB::table('add_ons')->first();
        $cartAddon = fn () => collect([[
            'id' => $item->id, 'item_id' => $item->id, 'item_type' => 'App\\Models\\Item', 'variations' => [], 'variant' => '', 'variation_price' => 0, 'quantity' => 2, 'price' => 100,
            'name' => 'x', 'discount' => 0, 'image' => 'x.png', 'image_full_url' => '', 'storage' => [], 'add_ons' => [$addon->id], 'add_on_qtys' => [2],
            'maximum_cart_quantity' => null, 'stock_quantity' => null, 'addon_price' => 0,
        ], 'store_id' => $item->store_id]);
        $scenarios += [
            'sub_unlimited' => [$cart(2), $address, $post, $subWith('unlimited', 0)],
            'sub_unlimited_self' => [$cart(2), $address, $post, $subWith('unlimited', 1)],
            'sub_exhausted' => [$cart(2), $address, $post, $subWith('0', 0)],
            'sub_limited' => [$cart(2), $address, $post, $subWith('3', 1)],
            'sub_limited_wallet' => [$cart(2), $address, ['type' => 'wallet'] + $post, function () use ($subWith, $customer) { $subWith('3', 0)(); DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 100000]); }],
            'self_delivery_store' => [$cart(2), $address, $post, fn () => DB::table('stores')->where('id', $store->id)->update(['self_delivery_system' => 1])],
            'addons' => [$cartAddon(), $address, $post, null],
            'discount_item' => [$cart(2), $address, $post, fn () => DB::table('items')->where('id', $item->id)->update(['discount' => 10])],
            'tax_item' => [$cart(2), $address, $post, fn () => DB::table('items')->where('id', $item->id)->update(['tax' => 10])],
            'qty_over_stock' => [$cart(9999), $address, $post, null],
            'addr_no_fee' => [$cart(2), ['distance' => 2] + array_diff_key($address, ['delivery_fee' => 1]), $post, null],
            'addr_no_distance' => [$cart(2), array_diff_key($address, ['distance' => 1]), $post, null],
            'amount_less' => [$cart(2), $address, ['amount' => 1] + $post, null],
            'wallet_exact' => [$cart(1), $address, ['type' => 'wallet'] + $post, fn () => DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 210])],
            'cart_one_entry' => [collect(['store_id' => $item->store_id]), $address, $post, null],
            'no_cart_session' => [null, $address, $post, null],
            'amount_huge' => [$cart(2), $address, ['amount' => 1.0E+30] + $post, null],
            'amount_huge_wallet' => [$cart(2), $address, ['amount' => 1.0E+30, 'type' => 'wallet'] + $post, fn () => DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 100000])],
            'ghost_user' => [$cart(2), $address, ['user_id' => 987654321] + $post, null],
            'ghost_user_wallet' => [$cart(2), $address, ['user_id' => 987654321, 'type' => 'wallet'] + $post, null],
            'wallet_boundary_eq' => [$cart(1), $address, ['type' => 'wallet'] + $post, fn () => DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 155])],
            'wallet_boundary_below' => [$cart(1), $address, ['type' => 'wallet'] + $post, fn () => DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 154.99])],
            'cod_max_eq' => [$cart(1), $address, $post, function () use ($svc) { $svc->saveValue('max_cod_order_amount', 155); }],
            'cod_max_below' => [$cart(1), $address, $post, function () use ($svc) { $svc->saveValue('max_cod_order_amount', 154.99); }],
            'zero_user' => [$cart(), $address, ['user_id' => 0] + $post, null],
            'wallet_no_status_row' => [$cart(1), $address, ['type' => 'wallet'] + $post, fn () => DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 100000])],
        ];

        $proSub = fn (string $mode) => function () use ($customer, $mode) {
            DB::table('users')->where('id', $customer->id)->update(['pro_status' => 1, 'wallet_balance' => 100000]);
            DB::table('pro_customer_subscriptions')->where('user_id', $customer->id)->delete();
            DB::table('pro_customer_subscriptions')->insert(['user_id' => $customer->id, 'plan_id' => 1, 'plan_name' => 'p', 'plan_type' => 'monthly', 'plan_price' => 10, 'start_at' => now()->subDay(), 'end_at' => now()->addDays(30), 'status' => 'active', 'auto_renew' => 0, 'created_at' => now(), 'updated_at' => now()]);
            foreach (['discount_status', 'delivery_fee_status', 'coupon_status'] as $k) {
                DB::table('data_settings')->updateOrInsert(['type' => 'pro_customer_benefits', 'key' => $k], ['value' => $k === $mode.'_status' ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
            }
            \Illuminate\Support\Facades\Cache::flush();
        };
        $taxStub = function () {
            app()->instance(\App\Services\Order\OrderFinalTaxService::class, new class extends \App\Services\Order\OrderFinalTaxService {
                public function calculate($details_data, $additionalCharges, $totalDiscount, $price, $storeId, $storeData = true)
                {
                    return ['tax_amount' => 12.5, 'tax_status' => 'excluded', 'taxMap' => [], 'taxData' => ['orderTaxIds' => []], 'taxType' => 'order_wise'];
                }
            });
        };
        $scenarios += [
            'pro_delivery_cod' => [$cart(6), $address, $post, $proSub('delivery_fee')],
            'pro_delivery_wallet' => [$cart(6), $address, ['type' => 'wallet'] + $post, $proSub('delivery_fee')],
            'pro_discount_cod' => [$cart(2), $address, $post, $proSub('discount')],
            'tax_stub_cod' => [$cart(2), $address, $post, $taxStub],
            'tax_stub_wallet' => [$cart(2), $address, ['type' => 'wallet'] + $post, function () use ($taxStub, $customer) { $taxStub(); DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 100000]); }],
            'extra_packaging' => [$cart(2), $address, $post, function () use ($svc, $store) {
                $svc->saveValue('extra_packaging_data', json_encode([$store->module->module_type => '1']));
                DB::table('store_configs')->updateOrInsert(['store_id' => $store->id], ['extra_packaging_status' => 1, 'extra_packaging_amount' => 7, 'created_at' => now(), 'updated_at' => now()]);
                \Illuminate\Support\Facades\Cache::flush();
            }],
            'flash_sale' => [$cart(2), $address, $post, function () use ($store, $item) {
                DB::table('flash_sales')->insert(['module_id' => $store->module_id, 'title' => 't', 'is_publish' => 1, 'admin_discount_percentage' => 10, 'vendor_discount_percentage' => 5, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
                $fid = DB::getPdo()->lastInsertId();
                DB::table('flash_sale_items')->insert(['flash_sale_id' => $fid, 'item_id' => $item->id, 'stock' => 100, 'sold' => 0, 'available_stock' => 100, 'discount_type' => 'percent', 'discount' => 20, 'discount_amount' => 0, 'price' => 100, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }],
            'far_distance' => [$cart(2), ['distance' => 50] + $address, $post, function () {
                DB::table('d_m_vehicles')->update(['status' => 0]);
                DB::table('d_m_vehicles')->insert([['type' => 'a', 'starting_coverage_area' => 0, 'maximum_coverage_area' => 1, 'max_weight' => 5, 'extra_charges' => 1, 'status' => 1, 'name' => 'A', 'created_at' => now(), 'updated_at' => now()],
                    ['type' => 'b', 'starting_coverage_area' => 10, 'maximum_coverage_area' => 100, 'max_weight' => 5, 'extra_charges' => 9, 'status' => 1, 'name' => 'B', 'created_at' => now(), 'updated_at' => now()]]);
            }],
        ];
        $restore = [
            'tax_stub_cod' => fn () => app()->forgetInstance(\App\Services\Order\OrderFinalTaxService::class),
            'tax_stub_wallet' => fn () => app()->forgetInstance(\App\Services\Order\OrderFinalTaxService::class),
            'extra_packaging' => fn () => $svc->saveValue('extra_packaging_data', ''),
            'cod_over_max' => fn () => $svc->saveValue('max_cod_order_amount', 0),
            'wallet_disabled' => fn () => $svc->saveValue('wallet_status', 1),
            'cod_max_eq' => fn () => $svc->saveValue('max_cod_order_amount', 0),
            'cod_max_below' => fn () => $svc->saveValue('max_cod_order_amount', 0),
            'unsubscribed' => fn () => DB::table('stores')->where('id', $store->id)->update(['store_business_model' => 'commission']),
        ];

        if (getenv('SCEN')) { $scenarios = array_intersect_key($scenarios, array_flip(explode(',', getenv('SCEN')))); }
        foreach ($scenarios as $name => [$cartData, $addr, $body, $setup]) {
            DB::beginTransaction();
            \Illuminate\Support\Facades\Cache::flush();
            $evBefore = [Event::dispatched(OrderPlaced::class)->count(), Event::dispatched(\App\Events\Order\PosOrderPaidFromWallet::class)->count()];
            $beforePro = (int) DB::table('order_pro_discounts')->max('id');
            if ($setup) {
                $setup();
            }
            $beforeOrder = (int) DB::table('orders')->max('id');
            $beforeWallet = (int) DB::table('wallet_transactions')->max('id');
            $session = ['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $store->module_id];
            if ($cartData !== null) { $session['cart'] = $cartData; }
            if ($addr) {
                $session['address'] = $addr;
            }
            app()->forgetInstance('toastr');
            \Brian2694\Toastr\Facades\Toastr::clearResolvedInstance('toastr');
            $this->flushSession();
            $this->actingAs($admin, 'admin')->withSession($session);
            $r = $this->post('admin/pos/order', $body);
            if ($r->getStatusCode() === 500 && getenv('SHOW500')) {
                fwrite(STDERR, "\n500 in $name: ".($r->exception ? get_class($r->exception).': '.$r->exception->getMessage().' @ '.$r->exception->getFile().':'.$r->exception->getLine() : 'no exception')."\n");
            }
            if (getenv('SHOWKEYS')) { fwrite(STDERR, "\nkeys $name: ".json_encode(array_keys(session()->all()))."\n"); }
            $flash = collect(session('toastr::messages', []))->map(fn ($n) => ($n['type'] ?? '').':'.($n['message'] ?? ''))->values()->all();
            $lines[] = "== $name";
            $lines[] = 'response '.$r->getStatusCode().' '.($r->headers->get('Location') ? 'redirect' : '').' '.substr((string) $r->getContent(), 0, 0);
            $lines[] = 'json '.($r->headers->get('content-type') && str_contains($r->headers->get('content-type'), 'json') ? $r->getContent() : '-');
            $lines[] = 'flash '.json_encode($flash);
            $lines[] = 'back '.json_encode([data_get(session('customer'), 'id'), session()->getOldInput('store_id'), session()->getOldInput('type')]);
            $lines[] = 'session_last_order '.(session()->has('last_order') ? 'set' : 'none').' cart_kept '.(session()->has('cart') ? 'yes' : 'no');
            foreach (DB::table('orders')->where('id', '>', $beforeOrder)->orderBy('id')->get() as $o) {
                $lines[] = 'order '.json_encode($this->clean($o));
                $lines[] = 'vehicle_type '.($o->dm_vehicle_id ? (DB::table('d_m_vehicles')->where('id', $o->dm_vehicle_id)->value('type') ?? 'gone').'/'.DB::table('d_m_vehicles')->where('id', $o->dm_vehicle_id)->value('starting_coverage_area') : 'none');
                foreach (DB::table('order_details')->where('order_id', $o->id)->orderBy('id')->get() as $d) {
                    $lines[] = 'detail '.json_encode($this->clean($d));
                }
                foreach (DB::table('order_references')->where('order_id', $o->id)->get() as $ref) {
                    $lines[] = 'reference rows';
                }
            }
            foreach (DB::table('wallet_transactions')->where('id', '>', $beforeWallet)->orderBy('id')->get() as $w) {
                $lines[] = 'wallet_tx '.json_encode($this->clean($w));
            }
            $lines[] = 'item_stock '.DB::table('items')->where('id', $item->id)->value('stock').' item_order_count '.DB::table('items')->where('id', $item->id)->value('order_count');
            $lines[] = 'events '.json_encode([Event::dispatched(OrderPlaced::class)->count() - $evBefore[0], Event::dispatched(\App\Events\Order\PosOrderPaidFromWallet::class)->count() - $evBefore[1]]);
            foreach (DB::table('order_pro_discounts')->where('id', '>', $beforePro)->orderBy('id')->get() as $pd) { $lines[] = 'pro_discount '.json_encode($this->clean($pd)); }
            $lines[] = 'store_sub '.json_encode(DB::table('store_subscriptions')->where('store_id', $store->id)->orderBy('id')->get(['max_order', 'status', 'self_delivery'])->all());
            $lines[] = 'store_total_order '.DB::table('stores')->where('id', $store->id)->value('total_order');
            $lines[] = 'user_wallet '.DB::table('users')->where('id', $customer->id)->value('wallet_balance');
            DB::rollBack();
            \Illuminate\Support\Facades\Cache::flush();
            if (isset($restore[$name])) {
                $restore[$name]();
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertNotEmpty($lines);
    }

    private function clean(object $row): array
    {
        $a = collect((array) $row)->except($this->volatile)->all();
        foreach ($a as $k => $v) {
            if (is_string($v)) {
                $a[$k] = preg_replace('/"(updated_at|created_at)":"[^"]*"/', '"$1":"X"', $v);
            }
        }
        if (($a['transaction_type'] ?? null) === 'order_place') {
            $a['reference'] = 'ORDER';
        }

        return $a;
    }
}
