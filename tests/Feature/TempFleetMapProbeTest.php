<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempFleetMapProbeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_probe(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('probe');
        }
        ini_set('zend.exception_ignore_args', '1');
        \Illuminate\Support\Carbon::setTestNow('2026-11-17 18:00:00');
        $this->withoutMiddleware(ActivationCheckMiddleware::class);
        $admin = Admin::where('role_id', 1)->first();
        $zones = DB::table('zones')->orderBy('id')->limit(2)->pluck('id')->all();
        $driverIds = DB::table('user_last_locations')->where('type', 'rider')->pluck('user_id')->unique()->values()->all();
        $someDriver = $driverIds[0] ?? 1;
        $customerIds = DB::table('user_last_locations')->where('type', 'customer')->pluck('user_id')->unique()->values()->all();
        $someCustomer = $customerIds[0] ?? 1;
        $types = ['all-driver', 'driver-on-trip', 'driver-idle', 'all-customer', 'bogus', null];
        $extras = [[], ['search' => 'a'], ['search' => 'zzzzqq'], ['search' => ''], ['driver_id' => $someDriver], ['customer_id' => $someCustomer], ['driver_id' => 99999999]];
        $modes = ['base', 'rich', 'busy', 'alerts'];
        $cases = [];
        foreach ($modes as $mode) {
            foreach (array_merge([null], $zones) as $z) {
                foreach ($types as $t) {
                    foreach ($extras as $ex) {
                        if ($mode !== 'base' && count($ex) > 1) { continue; }
                        $q = array_filter(['zone_id' => $z] + $ex, fn ($v) => $v !== null);
                        $cases[] = ['fleet-map/'.($t ?? ''), $q, $mode, $z];
                        $cases[] = ['fleet-map-driver-list/'.($t ?? ''), $q, $mode, $z];
                        $cases[] = ['fleet-map-customer-list/'.($t ?? ''), $q, $mode, $z];
                        $cases[] = ['fleet-map-view-using-ajax', ['type' => $t] + $q, $mode, $z];
                    }
                }
            }
        }
        $lines = [];
        foreach ($cases as [$route, $q, $mode, $z]) {
            $path = 'admin/ride-share/'.rtrim($route, '/').($q ? '?'.http_build_query($q) : '');
            $capture = function () use ($admin, $path, $mode, $z, $zones) {
                $this->flushSession();
                DB::beginTransaction();
                $zone = $z ?? ($zones[0] ?? 1);
                if ($mode !== 'base') {
                    DB::table('user_last_locations')->update(['zone_id' => $zone]);
                    DB::table('rider_details')->update(['is_online' => 1]);
                    DB::table('delivery_men')->update(['status' => 1, 'application_status' => 'approved']);
                }
                if ($mode === 'busy') {
                    DB::table('ride_requests')->orderBy('id')->limit(6)->update(['current_status' => 'ongoing', 'type' => 'ride_request']);
                }
                if ($mode === 'alerts') {
                    DB::table('ride_safety_alerts')->update(['status' => 'pending']);
                }
                DB::flushQueryLog(); DB::enableQueryLog();
                $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 1])->get($path);
                $sql = [];
                foreach (DB::getQueryLog() as $qq) { $sql[] = $qq['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($qq['bindings'])); }
                DB::rollBack();
                $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body).'|'.($res->getStatusCode() === 500 ? substr($body, 0, 90) : '');
            };
            try { $capture(); } catch (\Throwable $e) {}
            try { $lines[] = $path.'|'.$mode.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $path.'|'.$mode.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
