<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempRentalProviderDetailsProbeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_probe(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('probe');
        }
        ini_set('zend.exception_ignore_args', '1');
        \Illuminate\Support\Carbon::setTestNow('2026-11-18 10:00:00');
        $this->withoutMiddleware(ActivationCheckMiddleware::class);
        $super = Admin::where('role_id', 1)->first();
        DB::table('admin_roles')->insert(['id' => 9001, 'name' => 'probe-limited', 'modules' => json_encode(['dashboard', 'provider']), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_roles')->insert(['id' => 9002, 'name' => 'probe-sales', 'modules' => json_encode(['provider', 'sales_report']), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($role, $tag) => Admin::forceCreate(['f_name' => 'P', 'l_name' => $tag, 'email' => 'probe-'.$tag.'@example.com', 'password' => bcrypt('x'), 'role_id' => $role, 'is_logged_in' => 1, 'login_remember_token' => 'tok'.$tag]);
        $admins = ['super' => $super, 'limited' => $mk(9001, 'lim'), 'sales' => $mk(9002, 'sal')];
        $tabs = ['', 'settings', 'driver', 'vehicle', 'order', 'discount', 'transaction', 'transaction/cash', 'transaction/digital', 'transaction/withdraw', 'transaction/zzz', 'reviews', 'reviews/all', 'reviews/cash', 'conversations', 'conversations/cash', 'meta-data', 'disbursements', 'business_plan', 'zzz'];
        $stores = [60, 62, 64, 66, 999999];
        $lines = [];
        $nw = getenv('NW');
        if ($nw) { $stores = [(int) $nw]; $tabs = [getenv('NWTAB') === 'root' ? '' : getenv('NWTAB')]; $admins = ['super' => $super]; }
        foreach ($nw ? ['nowallet'] : ['wallet', 'nowallet'] as $mode) {
            foreach ($stores as $sid) {
                foreach ($tabs as $tab) {
                    foreach ($admins as $aname => $admin) {
                        if ($aname !== 'super' && ! in_array($tab, ['', 'transaction', 'transaction/digital', 'discount'], true)) { continue; }
                        foreach (['', '?search=a%20b&filter=today'] as $qs) {
                            if ($qs && ! in_array($tab, ['driver', 'vehicle', 'order', 'disbursements', 'transaction'], true)) { continue; }
                            $path = 'admin/rental/provider/details/'.$sid.($tab === '' ? '' : '/'.$tab).$qs;
                            $capture = function () use ($admin, $path, $sid, $mode) {
                                $this->flushSession();
                                DB::beginTransaction();
                                if ($mode === 'nowallet') {
                                    $vid = DB::table('stores')->where('id', $sid)->value('vendor_id');
                                    if ($vid) { DB::table('store_wallets')->where('vendor_id', $vid)->delete(); }
                                }
                                DB::flushQueryLog(); DB::enableQueryLog();
                                $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 6])->get($path);
                                $sql = [];
                                foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                                $vid = DB::table('stores')->where('id', $sid)->value('vendor_id');
                                $w = $vid ? DB::table('store_wallets')->where('vendor_id', $vid)->get()->map(fn ($r) => collect((array) $r)->except('id')->all())->all() : null;
                                if (getenv('WDBG') && $mode === 'nowallet' && $sid === 62 && $path === 'admin/rental/provider/details/62' && $res->getStatusCode() === 200) { file_put_contents(getenv('WDBG'), json_encode([$vid, $w, $res->getStatusCode(), array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($x) => str_contains($x, 'store_wallets')))], JSON_PRETTY_PRINT)); }
                                $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                                $toast = json_encode(session('toastr::notifications'));
                                if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                                DB::rollBack();
                                return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body).'|'.md5(json_encode($w)).'|'.md5($toast).'|'.preg_replace('/\s+/', ' ', substr($body, 0, 40));
                            };
                            if ($mode === 'wallet') { try { $capture(); } catch (\Throwable $e) { try { DB::rollBack(); } catch (\Throwable $e2) {} } }
                            try { $lines[] = $mode.' '.$aname.' '.$path.'|'.$capture(); } catch (\Throwable $e) { try { DB::rollBack(); } catch (\Throwable $e2) {} $lines[] = $mode.' '.$aname.' '.$path.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
                        }
                    }
                }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
