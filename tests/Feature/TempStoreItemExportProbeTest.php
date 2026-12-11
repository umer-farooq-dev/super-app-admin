<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempStoreItemExportProbeTest extends TestCase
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
        $stores = getenv('SMALL') ? [46, 12, 99999] : [46, 12, 334, 8, 14, 99999, null];
        foreach ($stores as $sid) {
            $module = $sid ? (DB::table('stores')->where('id', $sid)->value('module_id') ?: 1) : 1;
            foreach ([null, 'TempProduct', 'Item', 'zzz'] as $table) {
                foreach ([null, 'active-items', 'inactive-items', 'pending-items', 'rejected-items', 'zzz'] as $sub) {
                    foreach ([null, 'a', 'a b', 'zzzxx'] as $search) {
                        foreach (['csv', 'xlsx'] as $type) {
                            if ($type === 'xlsx' && ($search === 'a b' || $table === 'zzz')) { continue; }
                            if (getenv('SMALL') && ($type === 'xlsx' || $table === 'zzz' || $search === 'zzzxx' || $sub === 'zzz')) { continue; }
                            $q = array_filter(['store_id' => $sid, 'table' => $table, 'sub_tab' => $sub, 'search' => $search, 'type' => $type], fn ($v) => $v !== null);
                            $path = 'admin/item/store-item-export?'.http_build_query($q);
                            $capture = function () use ($admin, $path, $module) {
                                $this->flushSession();
                                DB::flushQueryLog(); DB::enableQueryLog();
                                $res = $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $module])->get($path);
                                $sql = [];
                                foreach (DB::getQueryLog() as $q) { $sql[] = $q['query'].preg_replace('/"\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"/', '"TS"', json_encode($q['bindings'])); }
                                $body = $res->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? file_get_contents($res->baseResponse->getFile()->getPathname()) : $res->getContent();
                                if (str_contains($path, 'type=xlsx') && $res->getStatusCode() === 200) {
                                    $zip = new \ZipArchive();
                                    $tmp = tempnam(sys_get_temp_dir(), 'x'); file_put_contents($tmp, $body);
                                    $parts = [];
                                    if ($zip->open($tmp) === true) { for ($i = 0; $i < $zip->numFiles; $i++) { $n = $zip->getNameIndex($i); if (str_contains($n, 'sheet') || str_contains($n, 'sharedStrings')) { $parts[$n] = md5($zip->getFromIndex($i)); } } ksort($parts); $zip->close(); }
                                    @unlink($tmp);
                                    $body = json_encode($parts);
                                }
                                else { $body = preg_replace(['/name="_token" value="[^"]*"/', '/content="[A-Za-z0-9]{40}"/'], '', $body); }
                                if ($res->getStatusCode() === 500 && isset($res->exception)) { $body = get_class($res->exception).'::'.$res->exception->getMessage(); }
                                return $res->getStatusCode().'|'.$res->headers->get('Location').'|'.($res->headers->get('content-disposition') ?? '').'|'.md5($body).'|'.md5(implode("\n", $sql)).'|'.count($sql).'|'.strlen($body);
                            };
                            try { $capture(); } catch (\Throwable $e) {}
                            try { $lines[] = $path.'|'.$capture(); } catch (\Throwable $e) { $lines[] = $path.'|EXC '.get_class($e).' '.substr($e->getMessage(), 0, 80); }
                        }
                    }
                }
            }
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertTrue(true);
    }
}
