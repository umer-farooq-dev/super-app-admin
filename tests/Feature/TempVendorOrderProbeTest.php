<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\OrderDetail;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempVendorOrderProbeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_probe(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('probe');
        }
        ini_set('zend.exception_ignore_args', '1');
        \Illuminate\Support\Carbon::setTestNow('2026-11-17 12:00:00');
        $this->withoutMiddleware(ActivationCheckMiddleware::class);
        $targets = [];
        foreach (DB::table('stores')->selectRaw('module_id, min(id) id')->groupBy('module_id')->get() as $st) {
            $store = DB::table('stores')->where('id', $st->id)->first();
            $orders = DB::table('orders')->where('store_id', $store->id)->selectRaw('min(id) id, payment_method, order_status, order_type')->groupBy('payment_method', 'order_status', 'order_type')->limit(14)->pluck('id')->all();
            if (! $orders) { continue; }
            $targets[] = [$store, $orders];
        }
        $lines = [];
        foreach ($targets as [$store, $orders]) {
            $vendor = Vendor::find($store->vendor_id);
            if (! $vendor) { continue; }
            $foreign = DB::table('orders')->where('store_id', '!=', $store->id)->orderBy('id')->value('id');
            $orders[] = $foreign; $orders[] = 99999999;
            foreach ($orders as $oid) {
                foreach (['details', 'edit'] as $page) {
                    $path = $page === 'details' ? 'vendor-panel/order/details/'.$oid : 'vendor-panel/order/edit-order/'.$oid;
                    $variants = [['none', ''], ['other', ''], ['mine', ''], ['mine_open', ''], ['empty_details', ''], ['norefund', '']];
                    if ($page === 'edit') { $variants[] = ['mine', '?cancle=1']; $variants[] = ['none', '?cancle=1']; }
                    foreach ($variants as [$mode, $qs]) {
                        $capture = function () use ($vendor, $path, $qs, $mode, $oid) {
                            $this->flushSession();
                            DB::beginTransaction();
                            $sess = ['login_remember_token' => $vendor->login_remember_token];
                            if ($mode === 'other') { $sess['order_cart'] = [(object) ['order_id' => -5]]; }
                            if ($mode === 'mine' || $mode === 'mine_open') { $sess['order_cart'] = OrderDetail::where('order_id', $oid)->get()->all(); }
                            if ($mode === 'mine_open') { $sess['open_edit_offcanvas'] = true; }
                            if ($mode === 'empty_details') { DB::table('order_details')->where('order_id', $oid)->delete(); }
                            if ($mode === 'norefund') { DB::table('business_settings')->where('key', 'can_vendor_edit_order')->update(['value' => 1]); }
                            DB::flushQueryLog(); DB::enableQueryLog();
                            $res = $this->actingAs($vendor, 'vendor')->withSession($sess)->get($path.$qs);
                            $sql = [];
                            foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                            $keep = collect(session()->all())->except(['_token', '_previous', '_flash', 'login_remember_token'])->map(fn ($v) => is_array($v) ? array_map(fn ($x) => is_object($x) ? (method_exists($x, 'toArray') ? $x->toArray() : (array) $x) : $x, $v) : (is_object($v) && method_exists($v, 'toArray') ? $v->toArray() : $v))->all();
                            ksort($keep);
                            DB::rollBack();
                            $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/', '/value="[A-Za-z0-9]{5}"/'], '', $res->getContent());
                            if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                            return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.md5(json_encode($keep));
                        };
                        try { $capture(); } catch (\Throwable $e) {}
                        try { $lines[] = $path.$qs.'|'.$mode.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $path.$qs.'|'.$mode.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
                    }
                }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
