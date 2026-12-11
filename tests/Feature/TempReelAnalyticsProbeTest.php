<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempReelAnalyticsProbeTest extends TestCase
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
        $store = DB::table('stores')->whereNotNull('module_id')->orderBy('id')->first(['id', 'module_id']);
        $moduleId = (int) $store->module_id;
        $moduleType = DB::table('modules')->where('id', $moduleId)->value('module_type');

        $nextId = (int) DB::table('reels')->max('id');
        $makeReel = function (string $d, int $status = 1) use ($store, $moduleId, $moduleType, $admin, &$nextId) {
            return DB::table('reels')->insertGetId([
                'id' => ++$nextId,
                'store_id' => $store->id, 'module_id' => $moduleId, 'module_type' => $moduleType,
                'description' => $d, 'thumbnail' => 't.png', 'video' => 'v.mp4',
                'is_always_visible' => 1, 'status' => $status, 'total_views' => 0, 'total_likes' => 0,
                'total_store_visits' => 0, 'order_count' => 0, 'total_sale_amount' => 0,
                'created_by_id' => $admin->id, 'created_by_type' => 'admin',
                'created_at' => '2026-11-01 10:00:00', 'updated_at' => '2026-11-01 10:00:00',
            ]);
        };
        $g = 0;
        $eng = function (int $reel, string $type, string $at, $amount = null) use (&$g) {
            DB::table('reel_engagements')->insert(['reel_id' => $reel, 'guest_id' => 'g'.(++$g), 'type' => $type, 'amount' => $amount, 'created_at' => $at, 'updated_at' => $at]);
        };
        // [type, created_at, amount]
        $sets = [
            'none' => [],
            'cur_only' => [['view', '2026-11-16 00:00:00', null], ['view', '2026-11-17 09:00:00', null], ['like', '2026-11-17 10:00:00', null], ['order', '2026-11-17 11:00:00', 40.5], ['visit', '2026-11-22 23:59:59', null]],
            'prev_only' => [['view', '2026-11-09 00:00:00', null], ['like', '2026-11-15 23:59:59', null], ['order', '2026-11-12 08:00:00', 10], ['visit', '2026-11-10 08:00:00', null], ['order', '2026-11-13 08:00:00', 20.25]],
            'growth' => [['view', '2026-11-10 08:00:00', null], ['view', '2026-11-16 08:00:00', null], ['view', '2026-11-17 08:00:00', null], ['order', '2026-11-10 08:00:00', 100], ['order', '2026-11-16 08:00:00', 50], ['like', '2026-11-10 08:00:00', null], ['like', '2026-11-11 08:00:00', null], ['like', '2026-11-16 08:00:00', null], ['visit', '2026-11-12 08:00:00', null], ['visit', '2026-11-18 08:00:00', null], ['visit', '2026-11-19 08:00:00', null]],
            'old_months' => [['view', '2025-12-31 23:59:59', null], ['view', '2026-01-01 00:00:00', null], ['view', '2025-11-30 12:00:00', null], ['like', '2025-12-01 00:00:00', null], ['visit', '2026-06-15 12:00:00', null], ['order', '2026-06-20 12:00:00', 7.5], ['view', '2026-11-30 23:59:59', null], ['like', '2026-12-05 00:00:00', null], ['view', '2024-02-29 12:00:00', null]],
            'mixed' => [['view', '2026-11-17 08:00:00', null], ['view', '2026-11-09 08:00:00', null], ['view', '2026-10-17 08:00:00', null], ['like', '2026-09-17 08:00:00', null], ['order', '2026-08-17 08:00:00', 12], ['order', '2026-11-17 08:00:00', 3], ['visit', '2026-07-17 08:00:00', null], ['visit', '2026-11-16 08:00:00', null], ['order', '2026-11-08 23:59:59', 99], ['order', '2026-11-09 00:00:00', 1.5]],
        ];
        $queries = ['', '?search=PROBEA', '?search=PROBEB', '?search=zzzNoMatchXyz', '?status_filter=active', '?status_filter=inactive', '?store_id='.$store->id, '?store_id=99999', '?reel_status[]=active', '?search=PROBEA&store_id='.$store->id, '?page=2', '?sort=most_viewed', '?start_date=2026-11-01&end_date=2026-11-30'];
        $lines = [];
        foreach ($sets as $name => $rows) {
            DB::beginTransaction();
            $nextId = (int) DB::table('reels')->max('id');
            $a = $makeReel('PROBEA'); $b = $makeReel('PROBEB', 0);
            foreach ($rows as $i => [$t, $at, $am]) { $eng($i % 2 ? $a : $b, $t, $at, $am); }
            foreach ($queries as $qs) {
                $path = 'admin/reels'.$qs;
                $capture = function () use ($admin, $path, $moduleId, $a, $b, $name) {
                    $mask = fn ($t) => $t;
                    $this->flushSession();
                    DB::flushQueryLog(); DB::enableQueryLog();
                    $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $moduleId])->get($path);
                    $sql = [];
                    foreach (DB::getQueryLog() as $q) { $sql[] = $mask($q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings']))); }
                    $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                    $body = $mask($body);
                    if (getenv('BODY_DIR') && $path === 'admin/reels') { file_put_contents(getenv('BODY_DIR').'/'.$name.'.html', $body); }
                    if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                    return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body).'|'.preg_replace('/\s+/', ' ', substr($body, 0, 60));
                };
                try { $capture(); } catch (\Throwable $e) {}
                try { $lines[] = $name.' '.$path.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $name.' '.$path.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
            }
            DB::rollBack();
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
