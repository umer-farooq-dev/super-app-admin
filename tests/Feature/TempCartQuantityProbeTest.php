<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use App\Models\OrderDetail;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempCartQuantityProbeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_probe(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('probe');
        }
        $panel = getenv('PANEL') ?: 'admin';
        ini_set('zend.exception_ignore_args', '1');
        \Illuminate\Support\Carbon::setTestNow('2026-11-17 12:00:00');
        $this->withoutMiddleware(ActivationCheckMiddleware::class);
        $admin = Admin::where('role_id', 1)->first();
        $lines = [];
        $cases = [];
        foreach ([1, 2, 3, 4, 13] as $m) {
            $orders = DB::table('orders')->where('module_id', $m)->whereExists(fn ($q) => $q->select(DB::raw(1))->from('order_details')->whereColumn('order_details.order_id', 'orders.id'))->orderBy('id')->limit(3)->pluck('id')->all();
            foreach ($orders as $oid) { $cases[] = ['pre', $oid, $m]; }
            $items = array_merge(
                DB::table('items')->where('module_id', $m)->where('status', 1)->where('variations', '!=', '[]')->orderBy('id')->limit(2)->get(['id', 'store_id', 'variations', 'stock', 'maximum_cart_quantity'])->all(),
                DB::table('items')->where('module_id', $m)->where('status', 1)->where('variations', '[]')->orderBy('id')->limit(2)->get(['id', 'store_id', 'variations', 'stock', 'maximum_cart_quantity'])->all(),
                DB::table('items')->where('module_id', $m)->where('status', 1)->where('maximum_cart_quantity', '>', 0)->orderBy('id')->limit(2)->get(['id', 'store_id', 'variations', 'stock', 'maximum_cart_quantity'])->all(),
            );
            foreach ($items as $it) { $cases[] = ['new', $it, $m]; }
            if ($items) { $cases[] = ['bogo', $items[0], $m]; $cases[] = ['bundle', $items[0], $m]; }
        }
        $cases[] = ['nokey', null, 1]; $cases[] = ['noitem', null, 1]; $cases[] = ['ghost', null, 1];
        $vendor = null;
        foreach ($cases as [$kind, $subject, $m]) {
            $qtys = $kind === 'new' ? [1, 2, 7, 500, 0, -3] : [1, 3, 99999];
            foreach ($qtys as $q) {
                $capture = function () use ($admin, $kind, $subject, $m, $q, $panel) {
                    $this->flushSession();
                    DB::beginTransaction();
                    $oid = null; $cart = [];
                    if ($kind === 'pre') { $oid = $subject; $cart = OrderDetail::where('order_id', $oid)->get()->all(); }
                    if ($kind === 'new') {
                        $oid = DB::table('orders')->where('store_id', $subject->store_id)->value('id');
                        $vars = json_decode($subject->variations, true) ?: [];
                        $variation = $vars ? [['type' => $vars[0]['type'] ?? 'x']] : [];
                        $cart = [['item_id' => $subject->id, 'order_id' => $oid, 'quantity' => 1, 'variation' => $q % 2 ? json_encode($variation) : $variation, 'price' => 10]];
                    }
                    if ($kind === 'bogo' || $kind === 'bundle') {
                        $oid = DB::table('orders')->where('store_id', $subject->store_id)->value('id');
                        $g = $kind === 'bogo' ? 'bogo_group_id' : 'bundle_group_id';
                        $cart = [[ 'item_id' => $subject->id, 'order_id' => $oid, 'quantity' => 2, $g => 'g1', 'bogo_unit_quantity' => 2, 'bundle_unit_quantity' => 2, 'price' => 5], ['item_id' => $subject->id, 'order_id' => $oid, 'quantity' => 4, $g => 'g1', 'bogo_unit_quantity' => 4, 'price' => 5], ['item_id' => $subject->id, 'quantity' => 1, 'price' => 5]];
                    }
                    if ($kind === 'noitem') { $cart = [['item_id' => null, 'quantity' => 1]]; }
                    if ($kind === 'ghost') { $cart = [['item_id' => 99999999, 'order_id' => 1, 'quantity' => 1]]; }
                    $key = $kind === 'nokey' ? 7 : 0;
                    $sess = $panel === 'admin'
                        ? ['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $m, 'order_cart' => collect($cart)]
                        : ['login_remember_token' => $this->vendorFor($subject, $oid)?->login_remember_token, 'order_cart' => collect($cart)];
                    DB::flushQueryLog(); DB::enableQueryLog();
                    $actor = $panel === 'admin' ? $admin : $this->vendorFor($subject, $oid);
                    $url = $panel === 'admin' ? 'admin/order/update-cart-quantity' : 'vendor-panel/order/update-cart-quantity';
                    $res = $this->actingAs($actor, $panel)->withSession($sess)->postJson($url, ['key' => $key, 'quantity' => $q]);
                    $sql = [];
                    foreach (DB::getQueryLog() as $qq) { $sql[] = $qq['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($qq['bindings'])); }
                    $norm = fn ($v) => $this->norm($v);
                    $keep = collect(session()->all())->except(['_token', '_previous', '_flash', 'login_remember_token'])->map(fn ($v) => $norm($v))->all();
                    ksort($keep);
                    DB::rollBack();
                    $body = $res->getStatusCode() === 500 && isset($res->exception) ? get_class($res->exception).'::'.$res->exception->getMessage() : $res->getContent();
                    return $res->getStatusCode().'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.md5(json_encode($keep)).'|'.substr($body, 0, 50);
                };
                try { $capture(); } catch (\Throwable $e) {}
                $tag = $kind.'|'.(is_object($subject) ? $subject->id : $subject).'|'.$m.'|'.$q;
                try { $lines[] = $tag.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $tag.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }

    private function norm($v)
    {
        if ($v instanceof \Illuminate\Support\Collection) { $v = $v->all(); }
        if (is_array($v)) { return array_map(fn ($x) => $this->norm($x), $v); }
        if (is_object($v) && method_exists($v, 'toArray')) { return $v->toArray(); }

        return $v;
    }

    private function vendorFor($subject, $oid)
    {
        $storeId = is_object($subject) ? $subject->store_id : ($oid ? DB::table('orders')->where('id', $oid)->value('store_id') : DB::table('orders')->where('module_id', 1)->value('store_id'));

        return Vendor::find(DB::table('stores')->where('id', $storeId)->value('vendor_id'));
    }
}
