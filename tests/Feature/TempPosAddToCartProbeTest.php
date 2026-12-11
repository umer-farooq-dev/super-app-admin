<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempPosAddToCartProbeTest extends TestCase
{
    use DatabaseTransactions;

    private function items(): array
    {
        $q = fn ($m) => DB::table('items')->where('module_id', $m)->where('status', 1);
        $ids = [];
        foreach ($q(4)->where('food_variations', '!=', '[]')->orderBy('id')->limit(10)->pluck('id') as $i) { $ids[] = $i; }
        foreach ($q(4)->where(fn ($w) => $w->whereNull('food_variations')->orWhere('food_variations', '[]'))->orderBy('id')->limit(3)->pluck('id') as $i) { $ids[] = $i; }
        foreach ([1, 2, 3] as $m) {
            foreach ($q($m)->where('choice_options', '!=', '[]')->orderBy('id')->limit(4)->pluck('id') as $i) { $ids[] = $i; }
            foreach ($q($m)->where('choice_options', '[]')->orderBy('id')->limit(2)->pluck('id') as $i) { $ids[] = $i; }
            foreach ($q($m)->where('maximum_cart_quantity', '>', 0)->orderBy('id')->limit(2)->pluck('id') as $i) { $ids[] = $i; }
            foreach ($q($m)->where('maximum_cart_quantity', 1)->orderBy('id')->limit(2)->pluck('id') as $i) { $ids[] = $i; }
        }
        foreach ($q(4)->where('choice_options', '!=', '[]')->orderBy('id')->limit(2)->pluck('id') as $i) { $ids[] = $i; }
        return array_values(array_unique($ids));
    }

    public function test_probe(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('probe');
        }
        \Illuminate\Support\Carbon::setTestNow('2026-11-16 12:00:00');
        $this->withoutMiddleware(ActivationCheckMiddleware::class);
        $admin = Admin::where('role_id', 1)->first();
        $lines = [];
        $ids = $this->items();
        if (getenv('PROBE_STEP')) { $ids = array_values(array_filter($ids, fn ($k) => $k % (int) getenv('PROBE_STEP') === 0, ARRAY_FILTER_USE_KEY)); }
        if (getenv('PROBE_N')) { $ids = array_slice($ids, 0, (int) getenv('PROBE_N')); }
        foreach ($ids as $id) {
            $it = DB::table('items')->where('id', $id)->first();
            $mod = DB::table('modules')->where('id', $it->module_id)->first();
            $food = $mod->module_type === 'food';
            $base = ['id' => $id, 'quantity' => 2];
            $scen = [];
            if ($food) {
                $fv = json_decode($it->food_variations ?: '[]', true) ?: [];
                $maxEq = []; $minEq = []; $good = []; $reqNoVal = []; $minBad = []; $maxBad = [];
                foreach ($fv as $k => $v) {
                    $labels = array_column($v['values'] ?? [], 'label');
                    $good[$k] = ['name' => $v['name'], 'required' => $v['required'] ?? 'off', 'min' => $v['min'] ?? 0, 'max' => $v['max'] ?? 0, 'values' => ['label' => array_slice($labels, 0, max(1, (int) ($v['min'] ?? 1)))]];
                    $maxEq[$k] = ['name' => $v['name'], 'required' => 'off', 'min' => 0, 'max' => 1, 'values' => ['label' => array_slice($labels, 0, 1)]];
                    $minEq[$k] = ['name' => $v['name'], 'required' => 'off', 'min' => 1, 'max' => 0, 'values' => ['label' => array_slice($labels, 0, 1)]];
                    $reqNoVal[$k] = ['name' => $v['name'], 'required' => 'on', 'min' => 0, 'max' => 0];
                    $minBad[$k] = ['name' => $v['name'], 'required' => 'off', 'min' => 5, 'max' => 0, 'values' => ['label' => array_slice($labels, 0, 1)]];
                    $maxBad[$k] = ['name' => $v['name'], 'required' => 'off', 'min' => 0, 'max' => 1, 'values' => ['label' => array_slice($labels, 0, 2) + [1 => 'zz']]];
                }
                $scen['plain'] = $base;
                if ($fv) {
                    $scen['good'] = $base + ['variations' => $good];
                    $scen['reqnoval'] = $base + ['variations' => $reqNoVal];
                    $scen['minbad'] = $base + ['variations' => $minBad];
                    $scen['maxeq'] = $base + ['variations' => $maxEq];
                    $scen['mineq'] = $base + ['variations' => $minEq];
                    $scen['maxbad'] = $base + ['variations' => $maxBad];
                    $scen['goodaddon'] = $base + ['variations' => $good, 'addon_id' => [11, 12], 'addon-price11' => 5, 'addon-quantity11' => 2, 'addon-price12' => 1.5, 'addon-quantity12' => 3];
                }
                $scen['addon'] = $base + ['addon_id' => [7], 'addon-price7' => 4, 'addon-quantity7' => 1];
                $scen['edit'] = $base + ['cart_item_key' => 0];
            } else {
                $co = json_decode($it->choice_options ?: '[]', true) ?: [];
                $sel = []; $bad = [];
                foreach ($co as $c) { $sel[$c['name']] = $c['options'][0] ?? ''; $bad[$c['name']] = 'zzz'; }
                $scen['plain'] = $base + $sel;
                $scen['bigqty'] = ['quantity' => 500] + $base + $sel;
                $scen['qty1'] = ['quantity' => 1] + $base + $sel;
                if ($co) { $scen['badvariant'] = $base + $bad; $scen['badbig'] = ['quantity' => 500] + $base + $bad; $scen['badone'] = ['quantity' => 1] + $base + $bad; }
                $scen['addon'] = $base + $sel + ['addon_id' => [7, 8], 'addon-price7' => 4, 'addon-quantity7' => 1, 'addon-price8' => 2, 'addon-quantity8' => 2];
                $scen['edit'] = $base + $sel + ['cart_item_key' => 0];
            }
            foreach ($scen as $sname => $params) {
                foreach (['none', 'same', 'other', 'dup', 'junkids', 'nostore', 'diff', 'diffid'] as $cartMode) {
                    $capture = function () use ($admin, $it, $params, $cartMode, $food) {
                        $sess = ['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $it->module_id, 'pos_store_id' => $it->store_id];
                        $line = ['id' => $it->id, 'variant' => $food ? '' : implode('-', array_map(fn ($x) => str_replace(' ', '', $x), array_filter($params, fn ($v, $k) => str_starts_with($k, 'choice_'), ARRAY_FILTER_USE_BOTH))), 'quantity' => 1, 'price' => 10, 'discount' => 0, 'add_ons' => [], 'add_on_qtys' => [], 'addon_price' => 0, 'variations' => [], 'variation_price' => 0];
                        if ($cartMode === 'same') { $sess['cart'] = collect([$line, 'store_id' => $it->store_id]); $sess['cart_product_ids'] = [999 => 3]; }
                        if ($cartMode === 'dup') { $line['variant'] = $line['variant']; $sess['cart'] = collect([['id' => $it->id, 'variant' => $line['variant'], 'quantity' => 1, 'price' => 10, 'discount' => 0, 'add_ons' => [], 'add_on_qtys' => [], 'addon_price' => 0, 'variations' => [], 'variation_price' => 0], 'store_id' => $it->store_id]); }
                        if ($cartMode === 'nostore') { $sess['cart'] = collect([$line]); }
                        if ($cartMode === 'diff') { $sess['cart'] = collect([['id' => -9, 'variant' => 'x-y', 'quantity' => 1], 'store_id' => $it->store_id]); }
                        if ($cartMode === 'diffid') { $sess['cart'] = collect([['id' => -9, 'variant' => $line['variant'], 'quantity' => 1], 'store_id' => $it->store_id]); }
                        if ($cartMode === 'other') { $sess['cart'] = collect([$line, 'store_id' => -4]); }
                        if ($cartMode === 'junkids') { $sess['cart_product_ids'] = [5 => 1, $it->id => 9]; }
                        $this->flushSession();
                        DB::flushQueryLog(); DB::enableQueryLog();
                        $res = $this->actingAs($admin, 'admin')->withSession($sess)->postJson('admin/pos/add-to-cart', $params);
                        $sql = [];
                        foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                        if (getenv('PROBE_SQL')) { file_put_contents(getenv('PROBE_SQL'), implode("\n", $sql)."\n=====\n", FILE_APPEND); }
                        $body = $res->getStatusCode() === 500 && isset($res->exception) ? get_class($res->exception).'::'.$res->exception->getMessage() : $res->getContent();
                        $keep = collect(session()->all())->except(['_token', '_previous', '_flash', 'login_remember_token'])->map(fn ($v) => $v instanceof \Illuminate\Support\Collection ? $v->toArray() : $v)->all();
                        ksort($keep);
                        if (getenv('PROBE_DUMP')) { file_put_contents(getenv('PROBE_DUMP'), json_encode($keep, JSON_PRETTY_PRINT)."\n=====\n", FILE_APPEND); }
                        return $res->getStatusCode().'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.md5(json_encode($keep)).'|'.substr($body, 0, 40);
                    };
                    try { $capture(); } catch (\Throwable $e) {}
                    try { $lines[] = $it->id.'|'.$sname.'|'.$cartMode.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $it->id.'|'.$sname.'|'.$cartMode.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
                }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
