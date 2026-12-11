<?php

namespace Modules\Rental\Http\Controllers\Web\Provider;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\ProviderTaxExport;
use Modules\Rental\Services\Report\ProviderTaxReportService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The provider's own tax report: its taxable trips in a window, their tax total and the breakdown
 * per tax name, plus the sheet.
 *
 * The store comes from the panel's session inside `ProviderTaxReportService::own*()`, not from the
 * request, so the screen cannot be pointed at another provider's trips. The admin's provider-wise
 * version of this report is `Web/Admin/ProviderTaxReportController` (doc section 78); the two are
 * kept apart in that service.
 */
class ProviderTaxReportController extends Controller
{
    public function __construct(private readonly ProviderTaxReportService $taxReport)
    {
    }

    public function providerTax(Request $request)
    {
        return view(
            'rental::provider.report.tax-report.vendor-tax-detail-report',
            $this->taxReport->ownScreen($request->dates, $request['search'])
        );
    }

    /**
     * Only `excel` and `csv` are answered; any other `export_type` -- including none -- returns
     * nothing at all, which is an empty 200. Current behaviour, and the screen only ever sends the
     * two.
     */
    public function providerTaxExport(Request $request): ?BinaryFileResponse
    {
        ['store' => $store, 'data' => $data] = $this->taxReport->ownExport($request->dates, $request['search']);

        if ($request->export_type == 'excel') {
            return Excel::download(new ProviderTaxExport($data), $store->name.'s TaxExport.xlsx');
        }

        if ($request->export_type == 'csv') {
            return Excel::download(new ProviderTaxExport($data), $store->name.'s TaxExport.csv');
        }

        return null;
    }
}
