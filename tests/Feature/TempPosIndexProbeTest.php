<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempPosIndexProbeTest extends TestCase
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
        $stores = DB::table('stores')->where('status', 1)->selectRaw('min(id) id, module_id')->groupBy('module_id')->get();
        $extra = DB::table('stores')->orderBy('id')->limit(6)->get(['id', 'module_id']);
        $cat = DB::table('categories')->orderBy('id')->value('id');
        $targets = [];
        foreach ($stores as $s) { $targets[] = [$s->id, $s->module_id]; }
        foreach ($extra as $s) { $targets[] = [$s->id, $s->module_id]; }
        $targets[] = [99999999, $stores[0]->module_id];
        $targets[] = [null, $stores[0]->module_id];
        $cust = DB::table('users')->orderBy('id')->value('id');
        if (getenv('PROBE_FIRST')) { $targets = array_slice($targets, 0, (int) getenv('PROBE_FIRST')); }
        $lines = [];
        foreach ($targets as [$sid, $mod]) {
            foreach ([
                '', '?category_id='.$cat, '?search=a+b', '?page=2', '?category_id='.$cat.'&search=a&page=1',
            ] as $qs0) {
                $qs = ($sid === null ? '' : 'store_id='.$sid.'&').ltrim($qs0, '?');
                $path = 'admin/pos'.($qs === '' ? '' : '?'.$qs);
                foreach (['none', 'same', 'other', 'emptycart', 'junk', 'cust', 'one'] as $mode) {
                    $sess = ['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $mod];
                    if ($mode === 'same') { $sess['cart'] = ['store_id' => (string) $sid, 'x' => 1]; $sess['tax_amount'] = 5; $sess['customer_id'] = $cust; }
                    if ($mode === 'other') { $sess['cart'] = ['store_id' => '-3']; $sess['tax_amount'] = 5; $sess['customer_id'] = $cust; $sess['address'] = ['a' => 1]; }
                    if ($mode === 'emptycart') { $sess['cart'] = []; $sess['tax_amount'] = 5; $sess['tax_included'] = 1; $sess['pos_pro_benefit_type'] = 'x'; $sess['delivery_type_charge'] = 2; $sess['pos_pro_discount'] = 3; $sess['delivery_type'] = 'x'; }
                    if ($mode === 'one') { $sess['cart'] = ['store_id' => (string) $sid]; $sess['tax_amount'] = 5; $sess['tax_included'] = 1; }
                    if ($mode === 'junk') { $sess['tax_amount'] = 5; $sess['tax_included'] = 1; $sess['cart_product_ids'] = [1]; $sess['pos_pro_min_order_status'] = 1; }
                    if ($mode === 'cust') { $sess['customer_id'] = $cust; $sess['address'] = ['contact_person_name' => 'x', 'contact_person_number' => '1', 'address' => 'y', 'address_type' => 'home', 'road' => 'r', 'house' => 'h', 'floor' => 'f', 'latitude' => '1', 'longitude' => '1', 'contact_person_email' => 'a@b.c', 'delivery_fee' => 10, 'distance' => 2, 'zone_id' => 1]; }
                    $capture = function () use ($admin, $sess, $path) {
                        DB::flushQueryLog(); DB::enableQueryLog();
                        $res = $this->actingAs($admin, 'admin')->withSession($sess)->get($path);
                        $sql = [];
                        foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].json_encode($q['bindings']); }
                        $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/value="[A-Za-z0-9]{5}"/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                        if (getenv('PROBE_BODY')) { file_put_contents(getenv('PROBE_BODY').'/'.md5($path.json_encode($sess)).'.html', $body); }
                        if ($res->getStatusCode() === 500) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); if (getenv('PROBE_SHOW')) { echo "\n".substr($body, 0, 300).' @ '.$res->exception->getFile().':'.$res->exception->getLine(); } }
                        $keep = collect(session()->all())->except(['_token', '_previous', '_flash', 'login_remember_token'])->all();
                        ksort($keep);
                        return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.md5(json_encode($keep));
                    };
                    try { $capture(); } catch (\Throwable $e) {}
                    try { $lines[] = $path.'|'.$mode.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $path.'|'.$mode.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
                }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
