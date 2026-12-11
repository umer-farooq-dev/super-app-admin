<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempAnalyticScriptProbeTest extends TestCase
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
        $lines = [];

        // the catalog itself: old private method (when the old controller is loaded) or the new service method
        $c = new \App\Http\Controllers\Admin\Marketing\AnalyticScriptController();
        if (! method_exists($c, 'dataArray')) {
            $arr = app(\App\Services\System\AnalyticScriptService::class)->toolCatalog();
        } else {
            $m = new \ReflectionMethod($c, 'dataArray');
            $m->setAccessible(true);
            $arr = $m->invoke($c);
        }
        $lines[] = 'catalog|'.count($arr).'|'.md5(var_export($arr, true));

        $types = ['meta_pixel', 'linkedin_insight', 'tiktok_tag', 'snapchat_tag', 'twitter_tag', 'pinterest_tag', 'google_tag_manager', 'google_analytics'];
        $states = [
            'as_is' => fn () => null,
            'empty' => fn () => DB::table('analytic_scripts')->delete(),
            'all_on' => function () use ($types) {
                DB::table('analytic_scripts')->delete();
                foreach ($types as $i => $t) { DB::table('analytic_scripts')->insert(['name' => ucwords($t), 'type' => $t, 'script_id' => 'ID'.$i, 'is_active' => 1, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']); }
            },
            'half' => function () use ($types) {
                DB::table('analytic_scripts')->delete();
                foreach ($types as $i => $t) { if ($i % 2) { continue; } DB::table('analytic_scripts')->insert(['name' => ucwords($t), 'type' => $t, 'script_id' => 'ID'.$i, 'is_active' => $i % 4 ? 0 : 1, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']); }
            },
        ];
        foreach ($states as $name => $setup) {
            DB::beginTransaction();
            $setup();
            foreach (['admin/business-settings/marketing/analytic-setup', 'admin/business-settings/marketing/analytic-test'] as $path) {
                $capture = function () use ($admin, $path) {
                    $this->flushSession();
                    DB::flushQueryLog(); DB::enableQueryLog();
                    $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 1])->get($path);
                    $sql = [];
                    foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                    $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                    if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                    return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body).'|'.preg_replace('/\s+/', ' ', substr($body, 0, 50));
                };
                try { $capture(); } catch (\Throwable $e) {}
                try { $lines[] = $name.' '.$path.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $name.' '.$path.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
            }
            DB::rollBack();
        }
        // the test-run route: Http is faked, so nothing leaves the machine
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('{"macros":[1]} __set_product_settings', 200)]);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $valid = ['meta_pixel' => '123456789012345', 'linkedin_insight' => '1234567', 'tiktok_tag' => 'C4ABCDEFGHIJKLMNOPQR', 'snapchat_tag' => '00000000-0000-0000-0000-000000000000', 'twitter_tag' => 'o1234', 'pinterest_tag' => '2612345678901', 'google_tag_manager' => 'GTM-ABCD12', 'google_analytics' => 'G-ABCDEF1234'];
        $runStates = [
            'run_empty' => fn () => DB::table('analytic_scripts')->delete(),
            'run_valid' => function () use ($valid) { DB::table('analytic_scripts')->delete(); foreach ($valid as $t => $id) { DB::table('analytic_scripts')->insert(['name' => $t, 'type' => $t, 'script_id' => $id, 'is_active' => 1, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']); } },
            'run_one_pixel' => function () { DB::table('analytic_scripts')->delete(); DB::table('analytic_scripts')->insert(['name' => 'm', 'type' => 'meta_pixel', 'script_id' => 'bad', 'is_active' => 0, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']); },
            'run_mixed' => function () use ($valid) { DB::table('analytic_scripts')->delete(); foreach ($valid as $t => $id) { DB::table('analytic_scripts')->insert(['name' => $t, 'type' => $t, 'script_id' => $t === 'google_analytics' ? ' '.$id : ($t === 'meta_pixel' ? '<script>' : $id), 'is_active' => $t === 'tiktok_tag' ? 0 : 1, 'created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']); } },
        ];
        foreach ($runStates as $name => $setup) {
            DB::beginTransaction();
            $setup();
            $capture = function () use ($admin) {
                $this->flushSession();
                DB::flushQueryLog(); DB::enableQueryLog();
                $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 1])->post('admin/business-settings/marketing/analytic-test-run');
                $sql = [];
                foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].json_encode($q['bindings']); }
                $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                return $res->getStatusCode().'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body).'|'.substr(preg_replace('/\s+/', ' ', $body), 0, 70);
            };
            try { $capture(); } catch (\Throwable $e) {}
            try { $lines[] = $name.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $name.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
            DB::rollBack();
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
