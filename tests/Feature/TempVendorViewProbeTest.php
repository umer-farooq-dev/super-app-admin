<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempVendorViewProbeTest extends TestCase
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
        $admin = Admin::where('role_id', 1)->first();
        $stores = DB::table('stores')->selectRaw('min(id) id, module_id')->groupBy('module_id')->get();
        $ids = $stores->pluck('id')->all();
        $noWallet = DB::table('stores')->whereIn('vendor_id', DB::table('vendors')->whereNotIn('id', DB::table('store_wallets')->pluck('vendor_id'))->pluck('id'))->orderBy('id')->limit(2)->pluck('id')->all();
        $withWallet = DB::table('stores')->whereIn('vendor_id', DB::table('store_wallets')->pluck('vendor_id'))->orderByDesc('id')->limit(2)->pluck('id')->all();
        $subStores = DB::table('store_subscriptions')->where('status', 1)->orderBy('id')->limit(3)->pluck('store_id')->all();
        $ids = array_values(array_unique(array_merge($ids, $noWallet, $withWallet, $subStores)));
        if (getenv('PROBE_ONE')) { $ids = [(int) getenv('PROBE_ONE')]; $tabs0 = true; }
        $tabs = [[null, null], ['settings', null], ['order', null], ['item', null], ['discount', null], ['transaction', null], ['transaction', 'cash'], ['transaction', 'digital'], ['transaction', 'withdraw'], ['transaction', 'bogus'],
            ['reviews', null], ['reels', null], ['conversations', null], ['meta-data', null], ['disbursements', null], ['business_plan', null], ['unknown', null]];
        $lines = [];
        $cases = [];
        if (getenv('PROBE_ONE')) { $tabs = [[null, null]]; }
        foreach ($ids as $id) {
            foreach ($tabs as [$t, $sub]) { $cases[] = [$id, $t, $sub, null]; }
            $cases[] = [$id, null, null, 'nowallet'];
            $cases[] = [$id, 'transaction', 'cash', 'nowallet'];
            $cases[] = [$id, null, null, 'package'];
            if (in_array($id, $subStores)) { $cases[] = [$id, null, null, 'pkgmatch']; $cases[] = [$id, null, null, 'pkgother']; }
        }
        $cases[] = [99999999, null, null, null];
        foreach ($cases as [$id, $t, $sub, $mode]) {
            $path = 'admin/store/view/'.$id.($t ? '/'.$t : '').($sub ? '/'.$sub : '');
            $capture = function () use ($admin, $path, $id, $mode) {
                $this->flushSession();
                DB::beginTransaction();
                $st = DB::table('stores')->where('id', $id)->first();
                if ($mode === 'nowallet' && $st) { DB::table('store_wallets')->where('vendor_id', $st->vendor_id)->delete(); }
                if ($mode === 'pkgmatch' && $st) { DB::table('stores')->where('id', $id)->update(['package_id' => DB::table('store_subscriptions')->where('store_id', $id)->where('status', 1)->orderByDesc('id')->value('package_id'), 'store_business_model' => 'subscription']); }
                if ($mode === 'pkgother' && $st) { DB::table('stores')->where('id', $id)->update(['package_id' => DB::table('subscription_packages')->where('id', '!=', DB::table('store_subscriptions')->where('store_id', $id)->where('status', 1)->value('package_id'))->value('id'), 'store_business_model' => 'subscription']); }
                if ($mode === 'package' && $st) { DB::table('stores')->where('id', $id)->update(['package_id' => DB::table('subscription_packages')->orderBy('id')->value('id')]); }
                DB::flushQueryLog(); DB::enableQueryLog();
                $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $st->module_id ?? 1])->get($path);
                $sql = [];
                foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                if (getenv('PROBE_SQL')) { file_put_contents(getenv('PROBE_SQL'), $path.' '.$mode."\n".implode("\n", $sql)."\n=====\n", FILE_APPEND); }
                $walletRows = $st ? DB::table('store_wallets')->where('vendor_id', $st->vendor_id)->get(['total_earning', 'total_withdrawn', 'pending_withdraw'])->toJson() : '-';
                DB::rollBack();
                $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/', '/value="[A-Za-z0-9]{5}"/'], '', $res->getContent());
                if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.md5($walletRows);
            };
            try { $capture(); } catch (\Throwable $e) {}
            try { $lines[] = $path.'|'.$mode.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $path.'|'.$mode.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
