<?php

namespace Tests\Feature;

use App\Models\OrderTransaction;
use App\Services\Order\OrderTransactionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The vendor dashboard's "Commission given" is the admin report's "Admin commission" (QA: a subscription
 * store's dashboard showed the customer's 20.00 additional charge as commission while the admin report
 * showed 0.00).
 */
class VendorDashboardCommissionGivenTest extends TestCase
{
    use DatabaseTransactions;

    private function dashboardRows(int $storeId): array
    {
        return collect(app(OrderTransactionService::class)->storeMonthlyEarningRows($storeId, '2000-01-01', '2037-12-31'))
            ->keyBy(fn ($row) => $row['year'].'-'.$row['month'])->all();
    }

    /** What the admin report prints for each transaction, summed per month with its own PHP method. */
    private function adminReportCommission(int $storeId): array
    {
        $service = app(OrderTransactionService::class);
        $months = [];

        OrderTransaction::withoutGlobalScopes()->with('order')->NotRefunded()->where('store_id', $storeId)->get()
            ->each(function ($transaction) use (&$months, $service) {
                $key = $transaction->created_at->format('Y-n');
                $months[$key] = ($months[$key] ?? 0) + $service->adminItemCommission($transaction);
            });

        return $months;
    }

    /** The store with the most (non-refunded) transactions that have only ever been of this billing kind. */
    private function storeWith(int $isSubscribed): ?int
    {
        return OrderTransaction::withoutGlobalScopes()->NotRefunded()->whereNotNull('store_id')
            ->groupBy('store_id')->havingRaw('MIN(is_subscribed) = ? AND MAX(is_subscribed) = ?', [$isSubscribed, $isSubscribed])
            ->selectRaw('store_id, COUNT(*) as n')->orderByDesc('n')->first()?->store_id;
    }

    /** The busiest store, whatever it has been billed as: the mix is the hard case. */
    private function busiestStore(): ?int
    {
        return OrderTransaction::withoutGlobalScopes()->NotRefunded()->whereNotNull('store_id')
            ->groupBy('store_id')->selectRaw('store_id, COUNT(*) as n')->orderByDesc('n')->first()?->store_id;
    }

    public function test_a_store_that_changed_billing_matches_the_admin_report_each_month(): void
    {
        $storeId = $this->busiestStore() ?? $this->markTestSkipped('no transactions');

        $expected = $this->adminReportCommission($storeId);
        $rows = $this->dashboardRows($storeId);

        $this->assertNotEmpty($rows);
        foreach ($rows as $month => $row) {
            $this->assertEqualsWithDelta($expected[$month] ?? 0, (float) $row['commission'], 0.01, "store {$storeId}, {$month}");
        }
    }

    public function test_a_subscription_stores_dashboard_shows_no_commission(): void
    {
        $storeId = $this->storeWith(1) ?? $this->markTestSkipped('no subscription store with transactions');

        $rows = $this->dashboardRows($storeId);
        $this->assertNotEmpty($rows);

        foreach ($rows as $month => $row) {
            $this->assertEqualsWithDelta(0, (float) $row['commission'], 0.001, "store {$storeId}, {$month}");
        }
    }

    public function test_a_commission_stores_dashboard_matches_the_admin_reports_commission_each_month(): void
    {
        $storeId = $this->storeWith(0) ?? $this->markTestSkipped('no commission store with transactions');

        $expected = $this->adminReportCommission($storeId);
        $rows = $this->dashboardRows($storeId);

        $this->assertNotEmpty($rows);
        foreach ($rows as $month => $row) {
            $this->assertEqualsWithDelta($expected[$month] ?? 0, (float) $row['commission'], 0.01, "store {$storeId}, {$month}: dashboard vs admin report");
        }
    }

    public function test_the_earning_figure_is_untouched(): void
    {
        $storeId = $this->storeWith(0) ?? $this->markTestSkipped('no commission store with transactions');

        $expected = OrderTransaction::withoutGlobalScopes()->NotRefunded()->where('store_id', $storeId)->get()
            ->groupBy(fn ($transaction) => $transaction->created_at->format('Y-n'))
            ->map(fn ($group) => (float) $group->sum('store_amount'));

        foreach ($this->dashboardRows($storeId) as $month => $row) {
            $this->assertEqualsWithDelta($expected[$month], (float) $row['earning'], 0.01, $month);
        }
    }
}
