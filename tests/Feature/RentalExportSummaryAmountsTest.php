<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\ProviderSummaryReportExport;
use Modules\Rental\Exports\ProviderTripReportExport;
use Modules\Rental\Exports\TransactionReportExport;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * QA Admin Issues row 33: the summary block at the top of the report exports printed raw sums such
 * as 382805.546675 instead of money to the configured decimals.
 */
class RentalExportSummaryAmountsTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
    }

    /** @return array<string, string> label => printed amount, from the export's own summary cell */
    private function summary(string $routeName, string $exportClass, string $fileName, array $labels): array
    {
        Excel::fake();
        $this->actingAsRentalAdmin()->get(route($routeName, ['type' => 'csv', 'filter' => 'all_time']));

        $html = '';
        Excel::assertDownloaded($fileName, function ($export) use ($exportClass, &$html) {
            $html = $export instanceof $exportClass ? $export->view()->render() : '';

            return $export instanceof $exportClass;
        });

        $out = [];
        foreach ($labels as $label) {
            $this->assertMatchesRegularExpression('/'.preg_quote($label, '/').'\s*-\s*([^<\n]+)/', strip_tags(str_replace('<br>', "\n", $html)), $label.' is missing');
            preg_match('/'.preg_quote($label, '/').'\s*-\s*([^\n]+)/', strip_tags(str_replace('<br>', "\n", $html)), $m);
            $out[$label] = trim($m[1]);
        }

        return $out;
    }

    private function assertMoney(array $summary): void
    {
        foreach ($summary as $label => $value) {
            if ($value === 'N/A') {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/\d\.\d{3,}/', $value, $label.' is not rounded: '.$value);
            $this->assertMatchesRegularExpression('/\d\.\d{2}(\s|$)/', $value, $label.' has no 2 decimals: '.$value);
        }
    }

    public function test_transaction_report_export_summary_is_money(): void
    {
        $this->assertMoney($this->summary('admin.transactions.rental.report.transaction-report-export', TransactionReportExport::class, 'TransactionReport.csv',
            ['Total completed amount', 'Admin earnings', 'Provider earnings']));
    }

    public function test_provider_summary_export_total_trip_amount_is_money(): void
    {
        $this->assertMoney($this->summary('admin.transactions.rental.report.provider-summary-report-export', ProviderSummaryReportExport::class, 'ProviderSummaryReport.csv',
            ['Total trip amount']));
    }

    public function test_provider_trip_export_total_trip_amount_is_money(): void
    {
        $this->assertMoney($this->summary('admin.transactions.rental.report.provider-trip-report-export', ProviderTripReportExport::class, 'ProviderTripReport.csv',
            ['Total trip amount']));
    }
}
