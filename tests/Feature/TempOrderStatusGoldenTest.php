<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Order\DeliveryVerificationOtpService;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * TEMPORARY characterization harness (doc section 162): admin OrderController::status scenarios. Each scenario runs inside a savepoint that
 * is rolled back; every table the scenario changed is diffed row by row. A run on the old controller is compared with a run on the new
 * one. PROBE_OUT=<file>. DISCOVER=1 prints the event names instead. Not part of the suite.
 */
class TempOrderStatusGoldenTest extends TestCase
{
    use DatabaseTransactions;

    /** Tables never worth diffing (high churn, no business meaning). */
    private array $skipTables = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations', 'telescope_entries', 'telescope_entries_tags', 'telescope_monitoring', 'translations', 'activity_log', 'logs'];

    public static array $otpCalls = [];

    public function test_golden(): void
    {
        $out = getenv('PROBE_OUT');
        if (! $out) {
            $this->markTestSkipped('set PROBE_OUT');
        }
        Carbon::setTestNow('2026-11-16 10:00:00');

        $events = ['App\Events\Order\OrderStatusChanged', 'App\Events\Order\OrderRefundRequestReviewed', 'App\Events\Wallet\LoyaltyPointsEarned', 'App\Events\Account\DeliveryManLoyaltyPointsChanged'];
        $extra = getenv('FAKE_EVENTS') ? explode(',', getenv('FAKE_EVENTS')) : [];
        if (getenv('DISCOVER')) {
            Event::fake();
        } else {
            Event::fake(array_merge($events, $extra));
        }

        self::$otpCalls = [];
        $this->app->instance(DeliveryVerificationOtpService::class, new class extends DeliveryVerificationOtpService {
            public function send($order)
            {
                TempOrderStatusGoldenTest::$otpCalls[] = $order->id;
            }
        });

        $ids = ['A' => 100028, 'B' => 100022, 'C' => 100038, 'D' => 100005, 'E' => 101529, 'F' => 100076, 'T' => 100009];
        foreach ($ids as $k => $id) {
            $this->assertTrue(DB::table('orders')->where('id', $id)->exists(), "fixture $k");
        }
        $svc = app(BusinessSettingService::class);
        $admin = Admin::where('role_id', 1)->first();
        $set = fn (string $key, $value) => fn () => $svc->saveValue($key, $value);
        $upd = fn (int $id, array $v) => fn () => DB::table('orders')->where('id', $id)->update($v);
        $both = fn (callable ...$fns) => function () use ($fns) {
            foreach ($fns as $f) {
                $f();
            }
        };
        $noTxn = fn (int $id) => fn () => DB::table('order_transactions')->where('order_id', $id)->delete();
        $cod = ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'transaction_reference' => null];

        $A = $ids['A'];
        $B = $ids['B'];
        $C = $ids['C'];
        $D = $ids['D'];
        $E = $ids['E'];
        $F = $ids['F'];
        $T = $ids['T'];

        // name => [order id, query, setup]
        $scenarios = [
            'unknown_id' => [999999999, ['order_status' => 'confirmed'], null],
            'cancel_without_reason' => [$A, ['order_status' => 'canceled'], null],
            'no_store_not_parcel' => [$A, ['order_status' => 'confirmed'], $upd($A, ['store_id' => 999999999])],
            'already_refunded' => [$A, ['order_status' => 'canceled', 'reason' => 'r'], $upd($A, ['order_status' => 'refunded'])],
            'refund_requested_refund_inactive' => [$A, ['order_status' => 'confirmed'], $both($upd($A, ['order_status' => 'refund_requested']), $set('refund_active_status', 0))],
            'refund_requested_refund_active' => [$A, ['order_status' => 'refunded'], $both($upd($A, ['order_status' => 'refund_requested', 'payment_status' => 'paid']), $set('refund_active_status', 1))],
            'out_for_delivery_no_dm' => [$B, ['order_status' => 'out_for_delivery'], null],
            'out_for_delivery_dm' => [$A, ['order_status' => 'out_for_delivery'], $upd($A, ['order_status' => 'handover'])],
            'delivered_digital_no_ref' => [$A, ['order_status' => 'delivered'], $upd($A, ['payment_method' => 'ssl_commerz_payment', 'transaction_reference' => null, 'order_status' => 'handover'])],
            'delivered_cod_dm' => [$A, ['order_status' => 'delivered'], $both($upd($A, $cod + ['order_status' => 'picked_up']), $noTxn($A))],
            'delivered_cod_no_dm_user' => [$A, ['order_status' => 'delivered'], $both($upd($A, $cod + ['order_status' => 'picked_up', 'delivery_man_id' => null]), $noTxn($A))],
            'delivered_cod_takeaway' => [$C, ['order_status' => 'delivered'], $both($upd($C, $cod + ['order_status' => 'handover']), $noTxn($C))],
            'delivered_cod_guest_dm' => [$E, ['order_status' => 'delivered'], $both($upd($E, $cod + ['order_status' => 'picked_up']), $noTxn($E))],
            'delivered_cod_parcel' => [$D, ['order_status' => 'delivered'], $both($upd($D, $cod + ['order_status' => 'picked_up']), $noTxn($D))],
            'delivered_digital_with_ref' => [$A, ['order_status' => 'delivered'], $both($upd($A, ['payment_method' => 'ssl_commerz_payment', 'transaction_reference' => 'REF1', 'payment_status' => 'paid', 'order_status' => 'picked_up']), $noTxn($A))],
            'delivered_wallet' => [$A, ['order_status' => 'delivered'], $both($upd($A, ['payment_method' => 'wallet', 'payment_status' => 'paid', 'order_status' => 'picked_up']), $noTxn($A))],
            'delivered_existing_txn' => [$T, ['order_status' => 'delivered'], $upd($T, ['order_status' => 'picked_up'])],
            'refunded_unpaid' => [$A, ['order_status' => 'refunded'], $both($upd($A, ['payment_status' => 'unpaid', 'order_status' => 'delivered']), $set('refund_active_status', 1))],
            'refunded_paid_wallet_on' => [$A, ['order_status' => 'refunded', 'refund_method' => 'wallet', 'admin_note' => 'n'], $both($upd($A, ['payment_status' => 'paid', 'order_status' => 'refund_requested']), $set('refund_active_status', 1), $set('wallet_status', 1), $set('wallet_add_refund', 1))],
            'refunded_paid_wallet_on_delivered_ts' => [$A, ['order_status' => 'refunded'], $both($upd($A, ['payment_status' => 'paid', 'order_status' => 'refund_requested', 'delivered' => '2026-11-01 10:00:00']), $set('refund_active_status', 1), $set('wallet_status', 1), $set('wallet_add_refund', 1))],
            'refunded_paid_wallet_off' => [$A, ['order_status' => 'refunded'], $both($upd($A, ['payment_status' => 'paid', 'order_status' => 'refund_requested']), $set('refund_active_status', 1), $set('wallet_add_refund', 0))],
            'refunded_paid_wallet_status_off' => [$A, ['order_status' => 'refunded', 'refund_method' => 'bank'], $both($upd($A, ['payment_status' => 'paid', 'order_status' => 'refund_requested']), $set('refund_active_status', 1), $set('wallet_status', 0), $set('wallet_add_refund', 1))],
            'refunded_takeaway_paid' => [$C, ['order_status' => 'refunded'], $both($upd($C, ['payment_status' => 'paid', 'order_status' => 'refund_requested']), $set('refund_active_status', 1), $set('wallet_status', 1), $set('wallet_add_refund', 1))],
            'refunded_with_dm' => [$T, ['order_status' => 'refunded'], $both($upd($T, ['payment_status' => 'paid', 'order_status' => 'refund_requested', 'delivered' => '2026-11-01 10:00:00']), $set('refund_active_status', 1), $set('wallet_status', 1), $set('wallet_add_refund', 1))],
            'refunded_wallet_with_charges' => [$A, ['order_status' => 'refunded'], $both($upd($A, ['payment_status' => 'paid', 'order_status' => 'refund_requested', 'order_amount' => 250.55, 'delivery_charge' => 20, 'delivery_type_charge' => 3, 'dm_tips' => 5]), $set('refund_active_status', 1), $set('wallet_status', 1), $set('wallet_add_refund', 1))],
            'cancel_paid_digital_nonguest' => [$A, ['order_status' => 'canceled', 'reason' => 'why'], $upd($A, ['payment_status' => 'paid', 'payment_method' => 'ssl_commerz_payment', 'order_status' => 'confirmed', 'order_amount' => 180.25, 'delivery_charge' => 20, 'dm_tips' => 5])],
            'cancel_partially_paid' => [$A, ['order_status' => 'canceled', 'reason' => 'why'], $upd($A, ['payment_status' => 'partially_paid', 'partially_paid_amount' => 40, 'order_status' => 'confirmed', 'order_amount' => 180.25])],
            'refunded_refund_inactive' => [$A, ['order_status' => 'refunded'], $both($upd($A, ['order_status' => 'delivered']), $set('refund_active_status', 0))],
            'cancel_completed' => [$A, ['order_status' => 'canceled', 'reason' => 'r'], $upd($A, ['order_status' => 'delivered'])],
            'cancel_stock_module' => [$A, ['order_status' => 'canceled', 'reason' => 'why'], $upd($A, ['order_status' => 'pending'])],
            'cancel_flash_discount' => [$F, ['order_status' => 'canceled', 'reason' => 'why'], $upd($F, ['order_status' => 'pending'])],
            'cancel_guest' => [$E, ['order_status' => 'canceled', 'reason' => 'why'], $upd($E, ['order_status' => 'pending'])],
            'cancel_food_no_dm' => [$B, ['order_status' => 'canceled', 'reason' => 'why'], $upd($B, ['order_status' => 'pending'])],
            'cancel_parcel' => [$D, ['order_status' => 'canceled', 'reason' => 'why'], $upd($D, ['order_status' => 'pending'])],
            'cancel_takeaway' => [$C, ['order_status' => 'canceled', 'reason' => 'why'], $upd($C, ['order_status' => 'pending'])],
            'picked_up_delivery' => [$A, ['order_status' => 'picked_up'], $upd($A, ['order_status' => 'handover'])],
            'picked_up_parcel' => [$D, ['order_status' => 'picked_up'], $upd($D, ['order_status' => 'handover'])],
            'processing_with_time' => [$B, ['order_status' => 'processing', 'processing_time' => 25], $upd($B, ['order_status' => 'confirmed'])],
            'processing_default_time' => [$B, ['order_status' => 'processing'], $upd($B, ['order_status' => 'confirmed'])],
            'confirmed' => [$B, ['order_status' => 'confirmed'], $upd($B, ['order_status' => 'pending'])],
            'handover' => [$A, ['order_status' => 'handover'], $upd($A, ['order_status' => 'processing'])],
            'accepted' => [$C, ['order_status' => 'accepted'], $upd($C, ['order_status' => 'pending'])],
            'failed' => [$A, ['order_status' => 'failed'], $upd($A, ['order_status' => 'pending'])],
        ];

        $tables = collect(DB::select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0])->reject(fn ($t) => in_array($t, $this->skipTables, true))->values()->all();
        $lines = [];
        $seenEvents = [];

        foreach ($scenarios as $name => [$orderId, $query, $setup]) {
            DB::beginTransaction();
            \App\Support\Cache\ApiCache::bustAll();
            if ($setup) {
                $setup();
            }
            \App\Support\Cache\ApiCache::bustAll();
            $module = DB::table('orders')->where('id', $orderId)->value('module_id') ?? DB::table('modules')->orderBy('id')->value('id');
            $before = $this->checksums($tables);

            app()->forgetInstance('toastr');
            \Brian2694\Toastr\Facades\Toastr::clearResolvedInstance('toastr');
            $this->flushSession();
            self::$otpCalls = [];
            $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token, 'current_module' => $module]);
            $r = $this->get('/admin/order/status?'.http_build_query(['id' => $orderId] + $query));

            $flash = collect(session('toastr::messages', []))->map(fn ($n) => ($n['type'] ?? '').':'.($n['message'] ?? ''))->values()->all();
            $errors = session('errors') ? session('errors')->getBag('default')->all() : [];
            $dispatched = $this->dispatchedEvents();
            $seenEvents = array_unique(array_merge($seenEvents, array_keys($dispatched)));
            $after = $this->checksums($tables);
            $changed = array_keys(array_filter($after, fn ($v, $t) => ($before[$t] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));

            $afterRows = [];
            foreach ($changed as $t) {
                $afterRows[$t] = $this->rows($t);
            }
            DB::rollBack();
            \App\Support\Cache\ApiCache::bustAll();

            $lines[] = "== $name";
            $lines[] = 'response '.$r->getStatusCode().' '.($r->headers->get('Location') ?: '-');
            $lines[] = 'flash '.json_encode($flash).' errors '.json_encode($errors);
            $lines[] = 'events '.json_encode(array_map(fn ($payloads) => count($payloads), $dispatched)).' otp '.json_encode(self::$otpCalls);
            foreach ($changed as $t) {
                foreach ($this->diff($t, $this->rows($t), $afterRows[$t]) as $l) {
                    $lines[] = $l;
                }
            }
            if ($r->getStatusCode() >= 500) {
                $lines[] = '500 '.($r->exception ? get_class($r->exception).': '.$r->exception->getMessage() : '');
            }
        }

        if (getenv('DISCOVER')) {
            fwrite(STDERR, "\nEVENTS: ".implode(',', array_filter($seenEvents, fn ($e) => ! str_starts_with($e, 'eloquent.')))."\n");
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->assertNotEmpty($lines);
    }

    private function dispatchedEvents(): array
    {
        $fake = Event::getFacadeRoot();
        $ref = new \ReflectionProperty($fake, 'events');
        $ref->setAccessible(true);
        $out = [];
        foreach ($ref->getValue($fake) as $name => $payloads) {
            $out[$name] = $payloads;
        }
        // The fake keeps events across scenarios; report only growth since the last call.
        static $last = [];
        $delta = [];
        foreach ($out as $name => $payloads) {
            $n = count($payloads) - ($last[$name] ?? 0);
            if ($n > 0) {
                $delta[$name] = array_slice($payloads, -$n);
            }
            $last[$name] = count($payloads);
        }

        return $delta;
    }

    private function checksums(array $tables): array
    {
        $res = [];
        foreach (array_chunk($tables, 60) as $chunk) {
            $sql = 'CHECKSUM TABLE '.implode(', ', array_map(fn ($t) => '`'.$t.'`', $chunk));
            foreach (DB::select($sql) as $row) {
                $row = (array) $row;
                $res[preg_replace('/^[^.]+\./', '', $row['Table'])] = $row['Checksum'];
            }
        }

        return $res;
    }

    private function rows(string $table): array
    {
        $pk = DB::selectOne("SELECT COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' LIMIT 1", [$table])?->c;
        $rows = [];
        foreach (DB::table($table)->get() as $i => $row) {
            $row = (array) $row;
            $key = $pk && isset($row[$pk]) ? 'pk:'.$row[$pk] : 'row:'.md5(json_encode($row));
            $rows[$key] = $row;
        }

        return $rows;
    }

    private function clean(array $row, bool $dropId): array
    {
        unset($row['updated_at'], $row['created_at']);
        if ($dropId) {
            unset($row['id']);
        }
        if (isset($row['transaction_id']) && preg_match('/^[A-Za-z0-9]{8,}$/', (string) $row['transaction_id'])) {
            $row['transaction_id'] = 'TX';
        }
        foreach ($row as $k => $v) {
            if (is_string($v)) {
                $v = preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', 'UUID', $v);
                $v = preg_replace('/"(updated_at|created_at)":"[^"]*"/', '"$1":"X"', $v);
                $row[$k] = $v;
            }
        }
        ksort($row);

        return $row;
    }

    private function diff(string $table, array $before, array $after): array
    {
        $lines = [];
        foreach ($after as $key => $row) {
            if (! isset($before[$key])) {
                $lines[] = "+ $table ".json_encode($this->clean($row, true));
            } else {
                $a = $this->clean($before[$key], false);
                $b = $this->clean($row, false);
                $changed = [];
                foreach ($b as $col => $val) {
                    if (($a[$col] ?? null) !== $val) {
                        $changed[$col] = [$a[$col] ?? null, $val];
                    }
                }
                if ($changed) {
                    $lines[] = "~ {$table}[{$key}] ".json_encode($changed);
                }
            }
        }
        foreach ($before as $key => $row) {
            if (! isset($after[$key])) {
                $lines[] = "- {$table}[{$key}]";
            }
        }
        sort($lines);

        return $lines;
    }
}
