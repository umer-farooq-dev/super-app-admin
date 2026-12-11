<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Order;
use App\Models\Store;
use App\Models\Zone;
use App\Services\Report\OrderTrendSeriesService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The order-amount trend series behind the three admin store charts.
 *
 * The same `switch ($filter)` was written out three times, about 450 lines, and is now one service
 * keyed by scope. A chart renders whatever array it is handed, so these tests read the series
 * rather than the page: a wrong window or a dropped filter still draws a chart.
 */
class AdminStoreChartSeriesTest extends TestCase
{
    use DatabaseTransactions;

    private const MONTHS = ['"Jan"', '"Feb"', '"Mar"', '"Apr"', '"May"', '"Jun"', '"Jul"', '"Aug"', '"Sep"', '"Oct"', '"Nov"', '"Dec"'];
    private const DAYS = ['"Sun"', '"Mon"', '"Tue"', '"Wed"', '"Thu"', '"Fri"', '"Sat"'];

    private function series(): OrderTrendSeriesService
    {
        return app(OrderTrendSeriesService::class);
    }

    private function build(array $scope, string $filter): array
    {
        return $this->series()->build($scope, $filter, self::MONTHS, self::DAYS);
    }

    public function test_each_window_has_the_shape_its_chart_draws(): void
    {
        foreach (['this_year', 'previous_year', 'no_such_window'] as $filter) {
            $out = $this->build(['delivered' => true], $filter);
            $this->assertCount(12, $out['monthly_order'], "{$filter} must give twelve months");
            $this->assertSame(self::MONTHS, $out['label']);
            $this->assertSame(array_keys($out['monthly_order']), range(1, 12));
        }

        $week = $this->build(['delivered' => true], 'this_week');
        $this->assertCount(7, $week['monthly_order']);
        $this->assertSame(self::DAYS, $week['label']);

        $month = $this->build(['delivered' => true], 'this_month');
        $this->assertCount(4, $month['monthly_order']);
        $this->assertCount(4, $month['label']);
        $this->assertStringContainsString('1-7', $month['label'][0]);
        $this->assertStringContainsString('22-'.now()->daysInMonth, $month['label'][3]);

        $all = $this->build(['delivered' => true], 'all_time');
        $this->assertSame(count($all['monthly_order']), count($all['label']));
        $this->assertSame(count($all['monthly_order']), count($all['data']));
        foreach ($all['monthly_order'] as $row) {
            $this->assertArrayHasKey('year', $row);
            $this->assertArrayHasKey('order_amount', $row);
        }
    }

    /**
     * The twelve buckets must add up to the window they cover. This is what catches a wrong bucket
     * expression, a lost `groupBy` or an off-by-one on the month index -- all of which still draw.
     */
    public function test_the_monthly_buckets_add_up_to_the_year(): void
    {
        $out = $this->build(['delivered' => true], 'this_year');

        $this->assertBucketsAddUpTo(
            $out['data'],
            now()->startOfYear()->format('Y-m-d H:i:s'),
            now()->endOfYear()->format('Y-m-d H:i:s')
        );
    }

    public function test_the_delivered_flag_changes_what_is_counted(): void
    {
        $delivered = array_sum($this->build(['delivered' => true], 'this_year')['data']);
        $everything = array_sum($this->build(['delivered' => false], 'this_year')['data']);

        $this->assertLessThanOrEqual($everything, $delivered, 'delivered-only cannot exceed every non-refunded order');

        $openOrders = Order::StoreOrder()->NotRefunded()->where('order_status', '!=', 'delivered')
            ->whereBetween('schedule_at', [now()->startOfYear()->format('Y-m-d H:i:s'), now()->endOfYear()->format('Y-m-d H:i:s')])
            ->where('order_amount', '>', 0)->exists();

        if (! $openOrders) {
            $this->markTestSkipped('no undelivered store orders this year, so the flag cannot be told apart');
        }

        $this->assertNotEqualsWithDelta($delivered, $everything, 0.01, 'the delivered flag was ignored');
    }

    public function test_a_zone_or_store_filter_narrows_the_series(): void
    {
        $zone = Zone::first();
        $store = Store::withoutGlobalScopes()->first();

        if (! $zone || ! $store) {
            $this->markTestSkipped('no zone or store to filter by');
        }

        $bare = array_sum($this->build(['delivered' => false], 'all_time')['data'] ?: [0]);
        $byZone = array_sum($this->build(['delivered' => false, 'zone' => $zone], 'all_time')['data'] ?: [0]);
        $byStore = array_sum($this->build(['delivered' => false, 'store' => $store], 'all_time')['data'] ?: [0]);

        $this->assertLessThanOrEqual($bare + 0.01, $byZone, 'a zone filter cannot widen the series');
        $this->assertLessThanOrEqual($bare + 0.01, $byStore, 'a store filter cannot widen the series');

        $storeOnlyTotal = (float) Order::StoreOrder()->NotRefunded()->where('store_id', $store->id)->sum('order_amount');
        $this->assertEqualsWithDelta($storeOnlyTotal, $byStore, 0.01, 'the store filter did not reach the query');

        // An inequality alone passes when the filter is dropped entirely, so the zone total is
        // pinned the same way, and asserted to be a strict narrowing when the zone is a subset.
        $zoneStoreIds = $zone->stores->pluck('id');
        $zoneOnlyTotal = (float) Order::StoreOrder()->NotRefunded()->whereIn('store_id', $zoneStoreIds)->sum('order_amount');
        $this->assertEqualsWithDelta($zoneOnlyTotal, $byZone, 0.01, 'the zone filter did not reach the query');

        if ($zoneStoreIds->count() < Store::withoutGlobalScopes()->count()) {
            $this->assertLessThan($bare, $byZone, 'a zone holding only some stores must narrow the series');
        }
    }

    public function test_a_custom_range_picks_its_window_from_how_long_it_is(): void
    {
        $scope = ['delivered' => true];

        $years = $this->series()->buildCustomRange($scope, '2022-01-01', '2026-06-30', self::MONTHS);
        foreach ($years['monthly_order'] as $row) {
            $this->assertArrayHasKey('year', $row, 'a range over a year must group by year');
        }

        $months = $this->series()->buildCustomRange($scope, '2025-01-15', '2025-08-20', self::MONTHS);
        $this->assertCount(8, $months['monthly_order'], 'Jan to Aug is eight month buckets');
        $this->assertContains('"Jan"', $months['label']);
        $this->assertContains('"Aug"', $months['label']);
        // The shape alone is not enough: a wrong bucket expression keys the sums by something the
        // loop never looks up, and every bucket silently reads 0 while the labels stay right.
        $this->assertBucketsAddUpTo($months['data'], '2025-01-01 00:00:00', '2025-08-31 23:59:59');

        $days = $this->series()->buildCustomRange($scope, '2025-06-01', '2025-06-03', self::MONTHS);
        $this->assertSame(['2025-06-01', '2025-06-02', '2025-06-03'], array_keys($days['monthly_order']));
        $this->assertSame('1 Jun', $days['label']['2025-06-01']);
        $this->assertBucketsAddUpTo($days['data'], '2025-06-01 00:00:00', '2025-06-03 23:59:59');

        $oneDay = $this->series()->buildCustomRange($scope, '2025-06-01', '2025-06-01', self::MONTHS);
        $this->assertCount(1, $oneDay['monthly_order']);
    }

    /** The order report left `$data` undefined if no branch matched, which would have been a 500. */
    public function test_a_reversed_custom_range_still_returns_all_three_arrays(): void
    {
        $out = $this->series()->buildCustomRange(['delivered' => false], '2030-01-01', '2020-01-01', self::MONTHS);

        foreach (['monthly_order', 'label', 'data'] as $key) {
            $this->assertArrayHasKey($key, $out);
            $this->assertIsArray($out[$key]);
        }
    }

    public function test_the_three_chart_screens_open_in_every_window(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('no admin to act as');
        }

        $windows = [
            'filter=all_time', 'filter=this_year', 'filter=previous_year', 'filter=this_week',
            'filter=this_month', 'filter=custom&from=2022-01-01&to=2026-06-30',
            'filter=custom&from=2025-06-01&to=2025-06-03',
        ];

        foreach ([
            'admin/transactions/report/store-wise-report',
            'admin/transactions/report/store-wise-sales-report',
            'admin/transactions/report/store-wise-order-report',
        ] as $screen) {
            foreach ($windows as $window) {
                $this->actingAs($admin, 'admin')
                    ->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token])
                    ->get($screen.'?'.$window)
                    ->assertOk();
            }
        }
    }

    /** Whatever the buckets are, they must add up to the delivered total over the window. */
    private function assertBucketsAddUpTo(array $buckets, string $from, string $to): void
    {
        $expected = (float) Order::StoreOrder()->NotRefunded()->Delivered()
            ->whereBetween('schedule_at', [$from, $to])->sum('order_amount');

        $this->assertGreaterThan(0, $expected, "no delivered orders between {$from} and {$to}, so this asserts nothing");
        $this->assertEqualsWithDelta($expected, array_sum($buckets), 0.01, "the buckets do not add up to {$from}..{$to}");
    }
}
