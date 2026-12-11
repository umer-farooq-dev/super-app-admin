<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempRentalDashboardProbeTest extends TestCase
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
        $admin = Admin::where('role_id', 1)->first();
        $periods = [null, 'all', 'today', 'this_week', 'this_month', 'this_year', 'zzz'];
        $combos = [];
        foreach ([null, 'all', 7, 14, 13, 99999] as $zone) {
            foreach ($periods as $p) {
                $combos[] = ['zone_id' => $zone, 'statistics_type' => $p, 'statistics_chart_type' => $p === 'today' ? 'all' : $p, 'trip_overview' => $p, 'trip_driven_by' => $p === 'this_week' ? 'self' : null, 'commission_overview' => $p];
            }
        }
        $combos[] = ['module_id' => 6, 'zone_id' => 7, 'commission_overview' => 'this_year'];
        $combos[] = ['trip_driven_by' => 'driver', 'trip_overview' => 'this_year'];
        $combos[] = ['trip_driven_by' => 'self', 'trip_overview' => 'this_month', 'zone_id' => 14];
        $lines = [];
        $routes = ['admin/rental', 'admin/rental/dashboard-stats/commission-overview', 'admin/rental/dashboard-stats/trip-by-trip-type'];
        foreach ($routes as $route) {
            foreach ([false, true] as $ajax) {
                if ($ajax === false && $route !== 'admin/rental') { continue; }
                foreach ($combos as $c) {
                    $path = $route.'?'.http_build_query(array_filter($c, fn ($v) => $v !== null));
                    $capture = function () use ($admin, $path, $ajax) {
                        $this->flushSession();
                        DB::flushQueryLog(); DB::enableQueryLog();
                        $r = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 6]);
                        $res = $ajax ? $r->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($path) : $r->get($path);
                        $sql = [];
                        foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                        $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                        if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                        return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body).'|'.preg_replace('/\s+/', ' ', substr($body, 0, 40));
                    };
                    try { $capture(); } catch (\Throwable $e) {}
                    try { $lines[] = ($ajax ? 'ajax ' : 'page ').$path.'|'.$capture(); } catch (\Throwable $e) { $lines[] = ($ajax ? 'ajax ' : 'page ').$path.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
                }
            }
        }
        // the controller called directly, so the module type can be set: settings redirects, others pick a view
        foreach (['settings', 'rental', 'food', 'zzz'] as $type) {
            foreach ([false, true] as $ajax) {
                config(['module.current_module_type' => $type]);
                $req = Request::create('/admin/rental', 'GET', ['zone_id' => 7, 'statistics_type' => 'this_year']);
                if ($ajax) { $req->headers->set('X-Requested-With', 'XMLHttpRequest'); }
                try {
                    $this->actingAs($admin, 'admin');
                    $res = app(\Modules\Rental\Http\Controllers\Web\Admin\DashboardController::class)->dashboard($req);
                    $body = $res instanceof \Illuminate\Http\RedirectResponse ? 'redirect:'.$res->getTargetUrl() : ($res instanceof \Illuminate\Http\JsonResponse ? $res->getContent() : $res->render());
                    $lines[] = 'direct '.$type.' '.($ajax ? 'ajax' : 'page').'|'.get_class($res).'|'.md5(preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/', '/value="[A-Za-z0-9]{5}"/'], '', $body)).'|'.strlen($body);
                } catch (\Throwable $e) {
                    $lines[] = 'direct '.$type.' '.($ajax ? 'ajax' : 'page').'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 100);
                }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
