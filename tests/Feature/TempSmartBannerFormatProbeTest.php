<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use App\Models\SmartBanner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempSmartBannerFormatProbeTest extends TestCase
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

        // synthetic banners
        $rentalModule = DB::table('modules')->where('module_type', 'rental')->value('id');
        $mk = fn (array $o) => DB::table('smart_banners')->insertGetId($o + ['zone_id' => 1, 'module_id' => 4, 'active_days' => 'everyday', 'start_date' => null, 'end_date' => null, 'start_time' => null, 'end_time' => null, 'position' => 'top', 'redirect_type' => 'module_home', 'redirect_target_id' => null, 'image' => 'x.webp', 'status' => 1, 'created_by' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $tr = fn (int $id, string $key, string $locale, ?string $value) => DB::table('translations')->insert(['translationable_type' => 'App\\Models\\SmartBanner', 'translationable_id' => $id, 'locale' => $locale, 'key' => $key, 'value' => $value]);
        $cases = [];
        $times = [[null, null], ['08:00:00', null], ['08:00:00', '17:30:00'], ['00:00:00', '23:59:00'], [null, '17:30:00']];
        $dates = [[null, null], ['2026-11-01', null], ['2026-11-01', '2026-12-31']];
        $redirects = [['category', 5], ['module_home', null], ['store_page', 46], ['offer_page', null], ['zzz', 3]];
        $textSets = [
            'none' => [],
            'en_title' => [['title', 'en', 'Hello']],
            'en_both' => [['title', 'en', 'Hello'], ['subtitle', 'en', 'World']],
            'default_and_en' => [['title', 'default', 'Dflt'], ['subtitle', 'default', 'DfltS'], ['title', 'en', 'Hello'], ['subtitle', 'en', 'World']],
            'default_null' => [['title', 'default', null], ['title', 'bn', 'Bangla'], ['subtitle', 'default', null], ['subtitle', 'ar', 'Arabic']],
            'other_key_only' => [['description', 'en', 'Nope']],
            'subtitle_only' => [['subtitle', 'bn', 'Sub']],
            'many' => [['title', 'bn', 'B'], ['title', 'ar', 'A'], ['title', 'en-IN', 'I'], ['subtitle', 'en-IN', 'SI'], ['title', 'en', 'E']],
        ];
        $i = 0;
        foreach ($textSets as $tname => $rows) {
            foreach ([0, 1, 2, 3, 4] as $k) {
                $time = $times[$k];
                $date = $dates[$k % 3];
                [$rt, $rid] = $redirects[($i++) % 5];
                $mod = ($i % 3 === 0 && $rentalModule) ? $rentalModule : 4;
                $id = $mk(['start_time' => $time[0], 'end_time' => $time[1], 'start_date' => $date[0], 'end_date' => $date[1], 'redirect_type' => $rt, 'redirect_target_id' => $rid, 'module_id' => $mod, 'status' => $i % 2]);
                foreach ($rows as [$key, $locale, $value]) { $tr($id, $key, $locale, $value); }
                $cases[$tname.'#'.$k.'#'.$i] = $id;
            }
        }
        $real = DB::table('smart_banners')->whereIn('id', [1, 2])->pluck('id')->all();
        foreach ($real as $id) { $cases['real#'.$id] = $id; }
        $ctl = app(\App\Http\Controllers\Admin\SmartBannerController::class);
        $m = new \ReflectionMethod($ctl, 'formatForJson');
        $m->setAccessible(true);
        foreach (['en', 'bn', 'ar', 'en-IN', 'zzz'] as $loc) {
            app()->setLocale($loc);
            foreach ($cases as $label => $id) {
                foreach ([false, true] as $forEdit) {
                    foreach ([false, true] as $withAttr) {
                        foreach ([false, true] as $allLocales) {
                        try {
                            $q = SmartBanner::query();
                            if ($allLocales) { $q->withoutGlobalScope('translate')->with('translations'); }
                            if ($withAttr) { $q->selectRaw('smart_banners.*, "AttrTitle" as title, "AttrSub" as subtitle'); }
                            $banner = $q->findOrFail($id);
                            $r = $m->invoke($ctl, $banner, $forEdit);
                            $r['id'] = 'ID';
                            $lines[] = $loc.'|'.$label.'|'.(int) $forEdit.(int) $withAttr.(int) $allLocales.'|'.md5(json_encode($r)).'|'.substr(json_encode([$r['title'], $r['subtitle'], $r['time_range_formatted'], $r['redirect_type_label']]), 0, 90);
                        } catch (\Throwable $e) {
                            $lines[] = $loc.'|'.$label.'|'.(int) $forEdit.(int) $withAttr.(int) $allLocales.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80);
                        }
                        }
                    }
                }
            }
        }
        // the HTTP endpoints that use it
        app()->setLocale('en');
        foreach ([1, 2, 99999] as $id) {
            foreach (['view', 'edit'] as $verb) {
                $path = 'admin/business-settings/zone/smart-banner/'.$verb.'/'.$id;
                $capture = function () use ($admin, $path) {
                    $this->flushSession();
                    DB::flushQueryLog(); DB::enableQueryLog();
                    $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 1])->get($path);
                    $sql = [];
                    foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].json_encode($q['bindings']); }
                    $body = $res->getContent();
                    if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                    return $res->getStatusCode().'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.substr($body, 0, 60);
                };
                try { $capture(); } catch (\Throwable $e) {}
                try { $lines[] = 'http '.$path.'|'.$capture(); } catch (\Throwable $e) { $lines[] = 'http '.$path.'|EXC '.get_class($e); }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
