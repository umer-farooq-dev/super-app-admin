<?php

namespace Tests\Feature;

use App\Services\Report\AdminReportQueryService;
use App\Services\Report\ReportFilterSubjectService;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The four figures on the parcel transaction export moved from the controller into
 * AdminReportQueryService::parcelExportTotals. The old inline code runs next to the service; the SQL
 * (text and bindings, in order) and the numbers must be equal. The dev data has no parcel orders in
 * several of these statuses, so the SQL is what proves the filters.
 */
class ParcelExportTotalsMoveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-15 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function captured(callable $call): array
    {
        $call();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $call();
        $log = array_map(fn ($q) => [$q['query'], $q['bindings']], DB::getQueryLog());
        DB::disableQueryLog();

        return [$log, $result];
    }

    private function old(AdminReportQueryService $svc, $parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to): array
    {
        $base = function () use ($svc, $request, $zone, $key, $module_id, $parcelModuleIds, $from, $to, $filter) {
            return $svc->parcelTransactionsForExport($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to);
        };
        $admin_earned = (clone $base())->notRefunded()->sum(new Expression('admin_commission'));
        $admin_earned_delivery_commission = (clone $base())
            ->sum(new Expression('case when delivery_man_id is null then original_delivery_charge else delivery_fee_comission end'));
        $deliveryman_earned = (clone $base())
            ->whereNotNull('delivery_man_id')
            ->sum(new Expression('original_delivery_charge + dm_tips'));
        $parcelOrderBase = function () use ($svc, $request, $zone, $key, $module_id, $parcelModuleIds, $from, $to, $filter) {
            return $svc->parcelOrdersForExport($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to);
        };
        $delivered = (clone $parcelOrderBase())
            ->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled'])
            ->sum('order_amount');
        $canceled = (clone $parcelOrderBase())
            ->where('order_status', 'refunded')
            ->sum(new Expression('order_amount - delivery_charge - dm_tips'));

        return [
            'admin_earned' => $admin_earned + $admin_earned_delivery_commission,
            'deliveryman_earned' => $deliveryman_earned,
            'delivered' => $delivered,
            'canceled' => $canceled,
        ];
    }

    public function test_the_totals_run_the_same_sql_and_give_the_same_numbers(): void
    {
        $svc = app(AdminReportQueryService::class);
        $subjects = app(ReportFilterSubjectService::class);
        $moduleIds = $subjects->parcelModuleIds();
        $zoneId = DB::table('zones')->value('id');

        $cases = [
            ['all_time', null, null, 'all', null, ''],
            ['this_year', null, null, 'all', null, ''],
            ['custom', '2020-01-01', '2026-12-31', 'all', null, ''],
            ['this_month', null, null, $zoneId, null, ''],
            ['all_time', null, null, 'all', $moduleIds[0] ?? null, ''],
            ['all_time', null, null, 'all', null, '100 200'],
        ];

        foreach ($cases as [$filter, $from, $to, $zoneParam, $moduleParam, $search]) {
            $request = Request::create('/x', 'GET', ['search' => $search]);
            $key = explode(' ', $search);
            $zone = $subjects->zone($zoneParam);
            $module_id = $subjects->parcelModuleId($moduleIds, $moduleParam);
            $label = json_encode([$filter, $zoneParam, $moduleParam, $search]);

            [$oldSql, $oldResult] = $this->captured(fn () => $this->old($svc, $moduleIds, $module_id, $zone, $request, $key, $filter, $from, $to));
            [$newSql, $newResult] = $this->captured(fn () => $svc->parcelExportTotals($moduleIds, $module_id, $zone, $request, $key, $filter, $from, $to));

            $this->assertCount(5, $newSql, $label);
            $this->assertSame($oldSql, $newSql, "SQL differs for $label");
            $this->assertSame(json_encode($oldResult), json_encode($newResult), "numbers differ for $label");
        }
    }
}
