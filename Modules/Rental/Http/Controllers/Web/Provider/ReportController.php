<?php

namespace Modules\Rental\Http\Controllers\Web\Provider;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\TripReportExport;
use Modules\Rental\Services\Report\ProviderReportService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The provider's trip report and its sheet.
 *
 * `ProviderReportService` holds the filters, the one query all three readers share and the status
 * counts (doc section 91). The two surfaces differ in exactly one thing, and it is passed in: the
 * screen skips an empty search box, the sheet applies it.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ProviderReportService $reports)
    {
    }

    /**
     * `set_date()` used to sit here, writing `from_date` / `to_date` into the session. **No route
     * reaches it** -- the range arrives with the request -- so it is a deletion candidate recorded
     * in doc section 14 rather than removed here.
     */
    public function tripReport(Request $request): View
    {
        $ctx = $this->reports->tripReportContext($request, applySearch: (bool) $request['search']);

        return view('rental::provider.report.trip-report', [
            'trips' => $this->reports->tripReportPage($ctx),
            'zone' => $ctx['zone'],
            'provider' => $ctx['provider'],
            'customer' => $ctx['customer'],
            'filter' => $ctx['filter'],
        ] + $this->reports->tripReportStatusCounts($ctx));
    }

    /**
     * Only `excel` and `csv` are answered; any other `type` -- including none -- returns nothing
     * at all, which is an empty 200. Current behaviour, and the screen only sends the two.
     */
    public function tripReportExport(Request $request): ?BinaryFileResponse
    {
        $ctx = $this->reports->tripReportContext($request, applySearch: isset($request['search']));

        $data = ['trips' => $this->reports->tripReportExportRows($ctx)]
            + $this->reports->tripReportExportHeader($ctx);

        if ($request->type == 'excel') {
            return Excel::download(new TripReportExport($data), 'TripReport.xlsx');
        }

        if ($request->type == 'csv') {
            return Excel::download(new TripReportExport($data), 'TripReport.csv');
        }

        return null;
    }
}
