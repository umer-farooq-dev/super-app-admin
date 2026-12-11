<?php

namespace Tests\Unit;

use App\Services\Report\OrderTrendSeriesService;
use Modules\Rental\Services\Report\TripTrendSeriesService;
use PHPUnit\Framework\TestCase;

/** The chart labels the three Rental provider reports and the three Admin store reports used to spell out inline; the charts print them quoted. */
class TripTrendSeriesLabelsTest extends TestCase
{
    public function test_the_labels_are_the_quoted_month_and_day_names(): void
    {
        $this->assertSame(
            ['"Jan"', '"Feb"', '"Mar"', '"Apr"', '"May"', '"Jun"', '"Jul"', '"Aug"', '"Sep"', '"Oct"', '"Nov"', '"Dec"'],
            TripTrendSeriesService::MONTHS
        );
        $this->assertSame(['"Sun"', '"Mon"', '"Tue"', '"Wed"', '"Thu"', '"Fri"', '"Sat"'], TripTrendSeriesService::DAYS);
    }

    public function test_the_order_trend_service_uses_the_same_labels(): void
    {
        $this->assertSame(TripTrendSeriesService::MONTHS, OrderTrendSeriesService::MONTHS);
        $this->assertSame(TripTrendSeriesService::DAYS, OrderTrendSeriesService::DAYS);
    }
}
