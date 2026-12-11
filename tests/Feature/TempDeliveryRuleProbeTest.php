<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempDeliveryRuleProbeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_probe(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('probe');
        }
        ini_set('zend.exception_ignore_args', '1');
        \Illuminate\Support\Carbon::setTestNow('2026-11-16 12:00:00');
        $this->withoutMiddleware(ActivationCheckMiddleware::class);
        $admin = Admin::where('role_id', 1)->first();
        $rules = DB::table('delivery_rules')->orderBy('id')->get(['id', 'zone_id']);
        $zones = DB::table('zones')->orderBy('id')->limit(4)->pluck('id')->all();
        $mods = DB::table('modules')->orderBy('id')->limit(3)->pluck('id')->all();
        $base = 'admin/delivery-management/delivery-rule';
        $cases = [];
        foreach ($rules as $r) {
            $cases[] = ["$base/{$r->id}", [], null];
            $cases[] = ["$base/edit/{$r->id}", [], null];
            $cases[] = ["$base/edit/{$r->id}", ['_old_input' => ['zone_id' => $zones[1] ?? 1, 'module_ids' => array_map('strval', $mods), 'pricing_method' => 'fixed_amount', 'weight_charge_status' => 1, 'dimension_charge_status' => 1]], null];
            $cases[] = ["$base/{$r->id}", [], 'off'];
            foreach (['zeromax', 'mixflags', 'trim', 'noband'] as $m) {
                $cases[] = ["$base/{$r->id}", [], $m];
                $cases[] = ["$base/edit/{$r->id}", [], $m];
            }
        }
        $cases[] = ["$base/99999999", [], null];
        $cases[] = ["$base/edit/99999999", [], null];
        $cases[] = ["$base/create", [], null];
        foreach ($zones as $z) {
            $cases[] = ["$base/create?zone_id=$z", [], null];
            $cases[] = ["$base/create?zone_id=$z&module_ids[]=".($mods[0] ?? 1), [], null];
            $cases[] = ["$base/create", ['_old_input' => ['zone_id' => $z, 'module_ids' => [(string) ($mods[1] ?? 2)], 'pricing_method' => 'zip_code_wise', 'weight_charge_status' => '1', 'dimension_charge_status' => '0']], null];
        }
        $lines = [];
        foreach ($cases as [$path, $flash, $mode]) {
            $capture = function () use ($admin, $path, $flash, $mode) {
                $this->flushSession();
                DB::beginTransaction();
                $rid = (int) basename($path);
                if ($mode === 'zeromax') { DB::table('delivery_rules')->where('id', $rid)->update(['maximum_delivery_charge' => 0]); }
                if ($mode === 'mixflags') { DB::table('delivery_rules')->where('id', $rid)->update(['weight_charge_status' => 1, 'dimension_charge_status' => 0]); }
                if ($mode === 'trim') { DB::table('delivery_rule_weight_charges')->where('delivery_rule_id', $rid)->orderBy('id')->limit(1)->delete(); }
                if ($mode === 'noband') { DB::table('weights')->update(['status' => 0]); DB::table('dimensions')->update(['status' => 0]); }
                if ($mode === 'off') {
                    DB::table('delivery_rules')->where('id', (int) basename($path))->update(['status' => 0]);
                }
                DB::flushQueryLog(); DB::enableQueryLog();
                $sess = ['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token] + $flash;
                $res = $this->actingAs($admin, 'admin')->withSession($sess)->get($path);
                $sql = [];
                foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                DB::rollBack();
                $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/', '/\'X-CSRF-TOKEN\': \'[^\']*\'/', '/data-csrf="[^"]*"/', '/_token: \'[^\']*\'/'], '', $res->getContent());
                if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body);
            };
            try { $capture(); } catch (\Throwable $e) {}
            try { $lines[] = $path.'|'.json_encode(array_keys($flash)).'|'.$mode.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $path.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
