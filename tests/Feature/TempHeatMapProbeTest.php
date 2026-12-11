<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempHeatMapProbeTest extends TestCase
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
        $zones = DB::table('zones')->orderBy('id')->limit(5)->pluck('id')->all();
        $ranges = [null, '11/17/2026 - 11/17/2026', '11/16/2026 - 11/17/2026', '11/10/2026 - 11/17/2026', '10/01/2026 - 11/05/2026', '09/28/2026 - 11/17/2026', '09/15/2026 - 12/20/2026',
            '01/01/2026 - 12/31/2026', '01/01/2025 - 12/31/2026', '06/15/2025 - 10/20/2026', '01/01/2024 - 12/31/2027', '05/05/2026 - 05/05/2026', '01/01/2026 - 12/31/2027', '01/01/2026 - 11/05/2026', '09/01/2026 - 12/20/2026', '10/10/2025 - 10/20/2026', '03/01/2026 - 11/30/2026', '10/14/2026 - 10/14/2026', 'garbage'];
        $lines = [];
        $cases = [];
        foreach (array_merge([null], $zones, [99999]) as $z) {
            foreach ($ranges as $r) { $cases[] = [$z, $r]; }
        }
        foreach ($cases as [$z, $r]) {
            $qs = http_build_query(array_filter(['zone_id' => $z, 'date_range' => $r], fn ($v) => $v !== null));
            $path = 'admin/ride-share/heat-map-compare'.($qs ? '?'.$qs : '');
            $capture = function () use ($admin, $path) {
                $this->flushSession();
                DB::flushQueryLog(); DB::enableQueryLog();
                $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 1])->get($path);
                $sql = [];
                foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body).'|'.preg_replace('/\s+/', ' ', substr($body, 0, 60));
            };
            try { $capture(); } catch (\Throwable $e) {}
            try { $lines[] = $path.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $path.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
