<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempOrderDetailsProbeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_probe(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('probe');
        }
        \Illuminate\Support\Carbon::setTestNow('2026-11-16 12:00:00');
        $this->withoutMiddleware(ActivationCheckMiddleware::class);
        $admin = Admin::where('role_id', 1)->first();
        $ids = [];
        foreach (DB::table('orders')->selectRaw('payment_method,order_status,order_type,min(id) id')->groupBy('payment_method', 'order_status', 'order_type')->get() as $r) {
            $ids[$r->id] = true;
        }
        foreach (DB::table('orders')->whereIn('payment_method', ['partial_payment', 'offline_payment'])->whereIn('order_status', ['pending', 'failed'])->orderBy('id')->limit(30)->pluck('id') as $i) {
            $ids[$i] = true;
        }
        $rep = DB::table('orders')->whereNotNull('id')->where('order_type', 'delivery')->orderByDesc('id')->limit(3)->pluck('id');
        foreach ($rep as $i) { $ids[$i] = true; }
        $ids[99999999] = true;
        if (getenv('PROBE_PARCEL')) { $ids = DB::table('orders')->where('order_type', 'parcel')->selectRaw('min(id) id')->groupBy('payment_method', 'order_status')->pluck('id', 'id')->map(fn () => true)->all(); }
        if (getenv('PROBE_FAST')) {
            $ids = [];
            foreach (DB::table('orders')->whereIn('order_status', ['pending', 'failed'])->where('order_type', '!=', 'parcel')->selectRaw('min(id) id')->groupBy('payment_method', 'order_status', 'module_id')->pluck('id') as $i) { $ids[$i] = true; }
            foreach (DB::table('order_payments')->where('payment_status', 'unpaid')->whereNotIn('payment_method', ['cash_on_delivery', 'wallet'])->limit(3)->pluck('order_id') as $i) { $ids[$i] = true; }
            foreach (DB::table('order_payments')->where('payment_status', 'unpaid')->whereIn('payment_method', ['cash_on_delivery'])->limit(3)->pluck('order_id') as $i) { $ids[$i] = true; }
            foreach (DB::table('orders')->where('payment_method', 'offline_payment')->whereIn('order_status', ['pending', 'failed'])->orderBy('id')->limit(20)->pluck('id') as $i) { $ids[$i] = true; }
        }
        if (getenv('PROBE_ONLY')) { $ids = [getenv('PROBE_ONLY') => true]; }
        $cat = DB::table('categories')->orderBy('id')->value('id');
        $lines = [];
        foreach (array_keys($ids) as $id) {
            $mod = DB::table('orders')->where('id', $id)->value('module_id');
            foreach ([
                ['admin/order/details/'.$id, ''], ['admin/order/details/'.$id, '?category_id='.$cat.'&keyword=a+b'],
                ['admin/order/all-details/'.$id, ''], ['admin/order/all-details/'.$id, '?category_id='.$cat],
                ['admin/parcel/details/'.$id, ''], ['admin/transactions/parcel/order/details/'.$id, ''],
            ] as [$path, $qs]) {
                foreach (['none', 'other', 'mine'] as $cartMode) {
                    if (getenv('PROBE_PARCEL') && ! str_contains($path, 'parcel')) { continue; }
                    if (getenv('PROBE_FAST') && $cartMode !== 'none') { continue; }
                    if ($cartMode === 'mine' && ! str_contains($path, 'details/')) { continue; }
                    $capture = function () use ($admin, $mod, $path, $qs, $cartMode, $id) {
                        $sess = ['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $mod];
                        if ($cartMode === 'other') { $sess['order_cart'] = [(object) ['order_id' => -5]]; }
                        if ($cartMode === 'mine') { $sess['order_cart'] = \App\Models\OrderDetail::where('order_id', $id)->get()->all(); }
                        DB::flushQueryLog(); DB::enableQueryLog();
                        $res = $this->actingAs($admin, 'admin')->withSession($sess)->get($path.$qs);
                        $sql = [];
                        foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].json_encode($q['bindings']); }
                        $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/value="[A-Za-z0-9]{5}"/'], '', $res->getContent());
                        if (getenv('PROBE_BODY')) { file_put_contents(getenv('PROBE_BODY').'/'.md5($path.$qs.$cartMode).'.html', $body); }
                        $sess2 = session('order_cart');
                        return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|cart='.(is_null($sess2) ? 'null' : 'set');
                    };
                    try { $capture(); } catch (\Throwable $e) {}
                    try { $lines[] = $path.$qs.'|'.$cartMode.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $path.$qs.'|'.$cartMode.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
                }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
