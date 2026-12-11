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
class TempPosGoldenTest extends TestCase
{
    use DatabaseTransactions;

    private array $volatile = ['id', 'order_id', 'created_at', 'updated_at', 'schedule_at', 'otp', 'eta_snapshot', 'transaction_id'];

    public function test_golden(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('set PROBE_OUT');
        }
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
        $restore = [
            'cod_over_max' => fn () => $svc->saveValue('max_cod_order_amount', 0),
            'wallet_disabled' => fn () => $svc->saveValue('wallet_status', 1),
            'unsubscribed' => fn () => DB::table('stores')->where('id', $store->id)->update(['store_business_model' => 'commission']),
        ];

        foreach ($scenarios as $name => [$cartData, $addr, $body, $setup]) {
            if ($setup) {
                $setup();
            }
            $beforeOrder = (int) DB::table('orders')->max('id');
            $beforeWallet = (int) DB::table('wallet_transactions')->max('id');
            $session = ['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $store->module_id, 'cart' => $cartData];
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
            $lines[] = 'session_last_order '.(session()->has('last_order') ? 'set' : 'none').' cart_kept '.(session()->has('cart') ? 'yes' : 'no');
            foreach (DB::table('orders')->where('id', '>', $beforeOrder)->orderBy('id')->get() as $o) {
                $lines[] = 'order '.json_encode($this->clean($o));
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
            $lines[] = 'store_total_order '.DB::table('stores')->where('id', $store->id)->value('total_order');
            $lines[] = 'user_wallet '.DB::table('users')->where('id', $customer->id)->value('wallet_balance');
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
