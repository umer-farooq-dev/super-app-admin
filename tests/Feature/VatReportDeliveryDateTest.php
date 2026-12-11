<?php

namespace Tests\Feature;

use App\Services\Order\OrderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Services\Report\ProviderTaxReportService;
use Modules\Rental\Services\Trip\TripService;
use Tests\TestCase;

/**
 * QA vendor panel row 34: the VAT report dated orders by when they were placed, the earning report
 * by delivery, so the same period showed different tax. The VAT report now dates by delivery (the
 * transaction), for orders and rental trips. The rows sit in 2000/2001 so no other data falls in.
 */
class VatReportDeliveryDateTest extends TestCase
{
    use DatabaseTransactions;

    private function window(string $from, string $to): array
    {
        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    /** A copy of a real row, placed on 31 Dec 2000 and delivered on 2 Jan 2001. */
    private function placedBeforeDeliveredAfter(string $table, string $txTable, string $fk, string $owner, array $overrides): array
    {
        $row = (array) DB::table($table)->whereIn('id', DB::table($txTable)->select($fk))->first();
        $tx = $row ? (array) DB::table($txTable)->where($fk, $row['id'])->first() : null;
        if (! $tx) {
            $this->markTestSkipped("dataset needs a {$table} row with a transaction");
        }

        unset($row['id'], $tx['id']);
        $id = DB::table($table)->insertGetId(array_merge($row, $overrides, ['created_at' => '2000-12-31 10:00:00']));
        DB::table($txTable)->insert(array_merge($tx, [$fk => $id, 'tax' => 12.5, 'created_at' => '2001-01-02 10:00:00']));

        return [$id, (int) $row[$owner]];
    }

    public function test_order_vat_report_counts_an_order_in_the_period_it_was_delivered(): void
    {
        [$orderId, $storeId] = $this->placedBeforeDeliveredAfter('orders', 'order_transactions', 'order_id', 'store_id', [
            'order_status' => 'delivered', 'total_tax_amount' => 12.5, 'repeat_type' => null,
        ]);
        $orders = app(OrderService::class);

        [$start, $end] = $this->window('2001-01-01', '2001-01-31');
        $january = ['store_id' => [$storeId], 'start_date' => $start, 'end_date' => $end];
        $this->assertSame(12.5, $orders->storeTaxSummary($january)['total_tax']);
        $this->assertSame([$orderId], $orders->getStoreTaxOrderList($january)->pluck('id')->all());

        [$start, $end] = $this->window('2000-12-01', '2000-12-31');
        $this->assertSame(0, $orders->storeTaxSummary(['store_id' => [$storeId], 'start_date' => $start, 'end_date' => $end])['total_orders']);
    }

    public function test_rental_vat_report_counts_a_trip_in_the_period_it_was_completed(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('Rental addon is not published');
        }
        [$tripId, $providerId] = $this->placedBeforeDeliveredAfter('trips', 'trip_transactions', 'trip_id', 'provider_id', [
            'trip_status' => 'completed', 'tax_amount' => 12.5,
        ]);

        [$start, $end] = $this->window('2001-01-01', '2001-01-31');
        $panel = app(ProviderTaxReportService::class)->vendorTaxData($providerId, $start, $end, ['']);
        $this->assertEqualsWithDelta(12.5, (float) $panel['summary']->total_tax, 0.001);
        $this->assertSame([$tripId], $panel['orders']->pluck('id')->all());

        $api = app(TripService::class)->taxReport(['provider_id' => [$providerId], 'from' => $start, 'to' => $end]);
        $this->assertEqualsWithDelta(12.5, $api['totalTax'], 0.001);

        [$start, $end] = $this->window('2000-12-01', '2000-12-31');
        $this->assertSame(0, (int) app(ProviderTaxReportService::class)->vendorTaxData($providerId, $start, $end, [''])['summary']->total_orders);
    }
}
