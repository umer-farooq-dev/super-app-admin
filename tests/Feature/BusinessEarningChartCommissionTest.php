<?php

namespace Tests\Feature;

use App\Models\OrderTransaction;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\Order\OrderTransactionService;
use App\Services\Vendor\BusinessOverviewService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Vendor app `business/earning-chart`: "Commission given" rides beside the earnings, in the same buckets, for the
 * vendor's own stores, and is the admin report's "Admin commission" (as the panel dashboard's is).
 */
class BusinessEarningChartCommissionTest extends TestCase
{
    use DatabaseTransactions;

    private function busiestVendor(): Vendor
    {
        $storeId = OrderTransaction::withoutGlobalScopes()->NotRefunded()->whereNotNull('store_id')
            ->groupBy('store_id')->selectRaw('store_id, COUNT(*) as n')->orderByDesc('n')->first()?->store_id;

        return Vendor::findOrFail(Store::withoutGlobalScopes()->findOrFail($storeId)->vendor_id);
    }

    public function test_the_chart_carries_commission_in_the_same_buckets_as_earnings(): void
    {
        $vendor = $this->busiestVendor();
        $service = app(OrderTransactionService::class);
        $storeIds = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->pluck('id');

        // Overall is one point per year, from the year the vendor's first store was created.
        $firstYear = min(\Carbon\Carbon::parse(Store::withoutGlobalScopes()->whereIn('id', $storeIds)->min('created_at'))->year, now()->year);
        $years = range($firstYear, now()->year);
        $expectedCommission = array_fill_keys($years, 0.0);
        $expectedEarning = array_fill_keys($years, 0.0);

        OrderTransaction::withoutGlobalScopes()->with('order')->NotRefunded()->whereIn('store_id', $storeIds)->get()
            ->each(function ($transaction) use (&$expectedCommission, &$expectedEarning, $service) {
                $year = (int) $transaction->created_at->format('Y');
                if (array_key_exists($year, $expectedEarning)) {
                    $expectedCommission[$year] += $service->adminItemCommission($transaction);
                    $expectedEarning[$year] += (float) $transaction->store_amount;
                }
            });

        $chart = app(BusinessOverviewService::class)->earningChart($vendor, 'overall');

        if (count($years) === 1) {
            $this->markTestSkipped('the vendor\'s stores were all created this year, so Overall is drawn by month');
        }

        $this->assertSame(array_map('strval', $years), $chart['labels'], 'a year per point, never the same month of two years added up');
        $this->assertCount(count($years), $chart['commission_values'], 'one commission point per label');
        $this->assertGreaterThan(0, array_sum($expectedCommission), 'needs a store with commission to mean anything');

        foreach ($years as $i => $year) {
            $this->assertEqualsWithDelta($expectedCommission[$year], $chart['commission_values'][$i], 0.05, "commission, {$year}");
            $this->assertEqualsWithDelta($expectedEarning[$year], $chart['values'][$i], 0.05, "earning, {$year}");
        }

        $this->assertEqualsWithDelta(array_sum($expectedCommission), $chart['commission_total'], 0.1);
        $this->assertEqualsWithDelta(array_sum($expectedEarning), $chart['total'], 0.1);
    }

    public function test_a_subscription_only_vendors_chart_has_no_commission(): void
    {
        $storeId = OrderTransaction::withoutGlobalScopes()->NotRefunded()->whereNotNull('store_id')->groupBy('store_id')
            ->havingRaw('MIN(is_subscribed) = 1 AND MAX(is_subscribed) = 1')->selectRaw('store_id, COUNT(*) as n')->orderByDesc('n')->first()?->store_id;
        $storeId ?: $this->markTestSkipped('no subscription-only store');

        $vendor = Vendor::findOrFail(Store::withoutGlobalScopes()->findOrFail($storeId)->vendor_id);
        $chart = app(BusinessOverviewService::class)->earningChart($vendor, 'overall', [$storeId]);

        $this->assertGreaterThan(0, $chart['total']);
        $this->assertEqualsWithDelta(0, $chart['commission_total'], 0.001);
    }

    public function test_every_period_returns_aligned_series(): void
    {
        $vendor = $this->busiestVendor();

        foreach (BusinessOverviewService::PERIODS as $period) {
            $chart = app(BusinessOverviewService::class)->earningChart($vendor, $period);

            $this->assertCount(count($chart['labels']), $chart['values'], $period);
            $this->assertCount(count($chart['labels']), $chart['commission_values'], $period);
        }
    }

    public function test_the_endpoint_returns_commission_beside_earnings(): void
    {
        $vendor = $this->busiestVendor();
        $vendor->forceFill(['auth_token' => \Illuminate\Support\Str::random(40), 'status' => 1, 'approval_status' => Vendor::APPROVAL_APPROVED])->save();
        $headers = ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];

        foreach (['overall', 'this_month', 'this_year'] as $period) {
            $response = $this->getJson('/api/v1/vendor/business/earning-chart?period='.$period, $headers)->assertOk();
            $content = $response->json('content');

            $this->assertSame($period, $content['period']);
            $this->assertCount(count($content['labels']), $content['values']);
            $this->assertCount(count($content['labels']), $content['commission_values']);
            $this->assertArrayHasKey('commission_total', $content);
        }
    }
}
