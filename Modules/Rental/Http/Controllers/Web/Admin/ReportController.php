<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use App\Services\System\CurrencyService;
use Illuminate\Http\Request;
use Modules\Rental\Services\Report\AdminReportQueryService;
use Modules\Rental\Services\Report\ReportFilterLabelService;
use Modules\Rental\Services\Report\ReportFilterSubjectService;
use Modules\Rental\Services\Report\TripTrendSeriesService;
use Modules\Rental\Services\Report\RentalReportPdfService;
use App\Services\System\BusinessSettingService;
use App\Traits\Report\ExportRowStreamTrait;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\TripReportExport;
use Modules\Rental\Exports\VehicleReportExport;
use Modules\Rental\Exports\TransactionReportExport;
use Modules\Rental\Exports\ProviderTripReportExport;
use Modules\Rental\Exports\ProviderSalesReportExport;
use Modules\Rental\Exports\ProviderSummaryReportExport;

class ReportController extends Controller
{
    use ExportRowStreamTrait;

    public function transactionReport(Request $request)
    {

        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $key = explode(' ', $request['search'] ?? '');
        $from = session('from_date');
        $to = session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider_id = $request->query('provider_id', 'all');
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);
        $filter = $request->query('filter', 'all_time');


        $data=$this->getTransactionData($request);
        $tripTransactions = $data['tripTransactions']->paginate(config('default_pagination'))->withQueryString();

        $adminEarned = $data['earnings']->admin_earned;
        $providerEarned =  $data['earnings']->provider_earned;
        $totalAmount =  $data['earnings']->total_amount;
        // The Provider earnings card's subtitle: the VAT/tax collected, left out of the figure.
        $providerTaxNote = translate('VAT/tax collected').': '.app(CurrencyService::class)->formatShort((float) ($data['earnings']->provider_tax ?? 0));

        return view('rental::admin.report.transaction-report', compact('tripTransactions', 'zone', 'provider', 'filter', 'adminEarned', 'providerEarned', 'providerTaxNote', 'key','totalAmount'));
    }


        private function getTransactionData($request){

            if (session()->has('from_date') == false) {
                session()->put('from_date', date('Y-m-01'));
                session()->put('to_date', date('Y-m-30'));
            }
            $from = $request->from ?: session('from_date');
            $to = $request->to ?: session('to_date');
            $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
            $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
            $provider_id = $request->query('provider_id', 'all');
            $provider = app(ReportFilterSubjectService::class)->provider($provider_id);
            $filter = $request->query('filter', 'all_time');


        $tripTransactions = app(AdminReportQueryService::class)->transactionRows($zone, $provider, $request['search'] ?? null, $filter, $from, $to);


        $earnings = app(AdminReportQueryService::class)->transactionEarnings($zone, $provider, $request['search'] ?? null, $filter, $from, $to);

            return [ 'tripTransactions'=>$tripTransactions, 'earnings'=> $earnings];
        }


    public function transactionExport(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = session('from_date');
        $to = session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');
        $filter = $request->query('filter', 'all_time');

        $data=$this->getTransactionData($request);
        $tripTransactions = $data['tripTransactions']->get();

        $adminEarned = $data['earnings']->admin_earned;
        $providerEarned =  $data['earnings']->provider_earned;
        $totalAmount =  $data['earnings']->total_amount;

        $data = [
            'tripTransactions'=>$tripTransactions,
            'search'=>$request->search??null,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'zone'=>app(ReportFilterLabelService::class)->zone($zone_id),
            'provider'=>app(ReportFilterLabelService::class)->provider($provider_id),
            'adminEarned'=>$adminEarned === null ? null : app(CurrencyService::class)->format($adminEarned),
            'providerEarned'=>$providerEarned === null ? null : app(CurrencyService::class)->format($providerEarned),
            'totalAmount'=>$totalAmount === null ? null : app(CurrencyService::class)->format($totalAmount),
            'filter'=>$filter,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new TransactionReportExport($data), 'TransactionReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new TransactionReportExport($data), 'TransactionReport.csv');
        }
    }

    public function tripReport(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider_id = $request->query('provider_id', 'all');
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');

        $filters = fn () => $this->tripReportQuery($request, $zone, $provider, $customer, $filter, $from, $to);

        $trips = $filters()->with(['customer', 'provider', 'trip_details', 'trip_transaction', 'proDiscount'])
            ->orderBy('schedule_at', 'desc')->paginate(config('default_pagination'))->withQueryString();

        // Counted in SQL. This used to run the same filters a second time with ->get() and
        // count the resulting collection in PHP, hydrating every matching trip -- 2M rows and
        // their relations to produce five numbers, which exhausted the memory limit outright.
        // The collection was never used for anything else; the view only reads the counts.
        $counts = $filters()->selectRaw('trip_status, COUNT(*) AS total')
            ->groupBy('trip_status')->pluck('total', 'trip_status');

        $countOf = fn (array $statuses) => (int) array_sum(array_map(fn ($s) => (int) ($counts[$s] ?? 0), $statuses));

        $total_canceled_count = $countOf(['canceled']);
        $total_completed_count = $countOf(['completed']);
        $total_progress_count = $countOf(['confirmed', 'pending']);
        $total_ongoing_count = $countOf(['ongoing']);
        // 'failed' is not one of the trip_status enum values (the enum has 'payment_failed'),
        // so this has always been zero. Kept as-is rather than silently changing the number.
        $total_failed_count = $countOf(['failed']);

        return view('rental::admin.report.trip-report', compact('trips', 'zone', 'provider', 'filter', 'customer', 'total_ongoing_count', 'total_failed_count', 'total_progress_count', 'total_canceled_count', 'total_completed_count'));
    }

    /**
     * The trip-report filter set, shared by the paginated list and the status counts so the
     * two can never diverge. Date filters resolve to explicit ranges rather than
     * whereYear()/whereMonth(), which render as year(schedule_at) = ? and cannot use an index.
     */
    /**
     * The date window a report filter means, as ['Y-m-d H:i:s', 'Y-m-d H:i:s'] or [null, null]
     * for no bound. An explicit range so the schedule_at index stays usable -- the
     * whereYear()/whereMonth() forms this replaces render as year(schedule_at) = ?.
     */
    private function tripDateRange($filter, $from = null, $to = null): array
    {
        [$start, $end] = match (true) {
            $filter == 'custom' && $from && $to => [$from.' 00:00:00', $to.' 23:59:59'],
            $filter == 'this_year' => [now()->startOfYear(), now()->endOfYear()],
            $filter == 'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            $filter == 'previous_year' => [now()->subYear()->startOfYear(), now()->subYear()->endOfYear()],
            $filter == 'this_week' => [now()->startOfWeek(), now()->endOfWeek()],
            default => [null, null],
        };

        return [
            $start instanceof \DateTimeInterface ? $start->format('Y-m-d H:i:s') : $start,
            $end instanceof \DateTimeInterface ? $end->format('Y-m-d H:i:s') : $end,
        ];
    }

    private function tripReportQuery(Request $request, $zone, $provider, $customer, $filter, $from, $to)
    {

        [$start, $end] = $this->tripDateRange($filter, $from, $to);

        return app(AdminReportQueryService::class)->tripReportQuery($zone, $provider, $customer, $request['search'] ?? null, $start, $end);
    }

    public function tripReportExport(Request $request)
    {


        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider_id = $request->query('provider_id', 'all');
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');

        // The same filter set the trip report page runs, rather than a second copy of the
        // chain -- the copy still carried the whereYear()/whereMonth() forms that cannot use
        // the schedule_at index, and a duplicated this_month branch, so the export and the
        // page it exports could disagree.
        $tripQuery = $this->tripReportQuery($request, $zone, $provider, $customer, $filter, $from, $to)
            ->with(['customer', 'provider', 'trip_details', 'trip_transaction', 'proDiscount'])
            ->orderBy('schedule_at', 'desc')
            // Unique tiebreaker: forPage() re-sorts on every page, so a tied schedule_at
            // could leave one row on both sides of a boundary and drop another.
            ->orderBy('id');

        // Streamed rather than ->get(): hydrating 2M trips with five relations at once
        // exhausted the memory limit outright. Counted once -- count() on the LazyCollection
        // would re-run every chunk query.
        $trips_count = (clone $tripQuery)->count();

        $data = [
            'trips'=>$this->streamExportRows($tripQuery),
            'trips_count'=>$trips_count,
            'search'=>$request->search??null,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'zone'=>app(ReportFilterLabelService::class)->zone($zone_id),
            'provider'=>app(ReportFilterLabelService::class)->provider($provider_id),
            'customer'=>app(ReportFilterLabelService::class)->customer($customer_id),
            'filter'=>$filter,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new TripReportExport($data), 'TripReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new TripReportExport($data), 'TripReport.csv');
        }
    }
    public function vehicleReport(Request $request)
    {
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);
        $category = app(ReportFilterSubjectService::class)->vehicleCategory($category_id);
        $vehicles = $this->get_vehicle_data($request);
        $vehicles =  $vehicles->paginate(config('default_pagination'))->withQueryString();

        return view('rental::admin.report.vehicle-wise-report', compact('zone', 'provider', 'category', 'vehicles', 'filter'));
    }
    public function vehicleReportExport(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $vehicles = $this->get_vehicle_data($request);
        $vehicles =  $vehicles->get();

        $data = [
            'vehicles'=>$vehicles,
            'search'=>$request->search??null,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'zone'=>app(ReportFilterLabelService::class)->zone($zone_id),
            'provider'=>app(ReportFilterLabelService::class)->provider($provider_id),
            'category'=>app(ReportFilterLabelService::class)->category($category_id),
            'module'=>app(ReportFilterLabelService::class)->module(request('module_id')),
            'filter'=>$filter,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new VehicleReportExport($data), 'VehicleReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new VehicleReportExport($data), 'VehicleReport.csv');
        }
    }
    private static function get_vehicle_data($request){

        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);
        $category = app(ReportFilterSubjectService::class)->vehicleCategory($category_id);

        $vehicles = app(AdminReportQueryService::class)->vehicleReportQuery($zone, $provider, $category, $request['search'] ?? null, $filter, $from, $to, $request->query('module_id', null));

        return $vehicles;
    }
    public function set_date(Request $request)
    {
        session()->put('from_date', date('Y-m-d', strtotime($request['from'])));
        session()->put('to_date', date('Y-m-d', strtotime($request['to'])));
        return back();
    }
    public function providerSummaryReport(Request $request)
    {


        $filter = $request->query('filter', 'all_time');

        [$rangeStart, $rangeEnd] = $this->tripDateRange($filter);

        $providers = app(AdminReportQueryService::class)->providerSummaryRows($request['search'] ?? null, $rangeStart, $rangeEnd);

        $new_providers = app(AdminReportQueryService::class)->newProviderCount($filter);

        $trip_payment_methods = app(AdminReportQueryService::class)->paymentMethodTotals($filter);

        // One aggregate row instead of hydrating every matching trip and counting the
        // collection in PHP. 'accepted' and 'failed' are not trip_status enum values (the enum
        // has 'processing' and 'payment_failed'), so they contribute nothing here either --
        // kept in the lists rather than silently changing what the cards report.
        $totals = app(AdminReportQueryService::class)->summaryTotals($rangeStart, $rangeEnd);

        $total_trips = (int) ($totals->total_trips ?? 0);
        $total_trip_amount = (float) ($totals->paid_amount ?? 0);
        $total_paid = (int) ($totals->paid_count ?? 0);
        $total_ongoing = (int) ($totals->ongoing_count ?? 0);
        $total_canceled = (int) ($totals->canceled_count ?? 0);
        $total_completed = (int) ($totals->completed_count ?? 0);

        $vehicles = app(AdminReportQueryService::class)->vehicleCount($filter);

        $monthly_trip = [];
        $trend = app(TripTrendSeriesService::class)->build(
            ['completed' => true], $filter, TripTrendSeriesService::MONTHS, TripTrendSeriesService::DAYS);
        $monthly_trip = $trend['series'];
        $label = $trend['label'];
        $data = $trend['data'];

        return view('rental::admin.report.provider-summary-report', compact('providers', 'new_providers', 'total_trips', 'trip_payment_methods', 'vehicles', 'monthly_trip', 'label', 'data', 'filter', 'total_trip_amount', 'total_paid', 'total_ongoing', 'total_canceled', 'total_completed'));
    }
    public function providerSummaryExport(Request $request)
    {

        $filter = $request->query('filter', 'all_time');

        $providers = app(AdminReportQueryService::class)->providerSummaryExportRows($request['search'] ?? null, $filter);

        $new_providers = app(AdminReportQueryService::class)->newProviderCount($filter);

        $trip_payment_methods = app(AdminReportQueryService::class)->paymentMethodTotals($filter);

        $trips = app(AdminReportQueryService::class)->summaryTripRows($filter);
        $total_trip_amount = $trips->whereIn('trip_status', ['completed'])->where('payment_status', 'paid')->sum('trip_amount');
        $total_ongoing = $trips->whereIn('trip_status', ['pending', 'accepted', 'confirmed', 'processing', 'ongoing'])->count();
        $total_canceled = $trips->whereIn('trip_status', ['failed', 'canceled'])->count();
        $total_completed = $trips->whereIn('trip_status', ['completed'])->count();

        $data = [
            'providers'=>$providers,
            'search'=>$request->search??null,
            'new_providers'=>$new_providers,
            'trips'=>$trips->count(),
            'total_trip_amount'=>app(CurrencyService::class)->format($total_trip_amount),
            'total_ongoing'=>$total_ongoing,
            'total_canceled'=>$total_canceled,
            'total_completed'=>$total_completed,
        ] + app(RentalReportPdfService::class)->paymentTotals($trip_payment_methods) + [
            'filter'=>$filter,
        ];
        if ($request->type == 'excel') {
            return Excel::download(new ProviderSummaryReportExport($data), 'ProviderSummaryReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new ProviderSummaryReportExport($data), 'ProviderSummaryReport.csv');
        }
    }
    public function providerSalesReport(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);



        // Called once, not twice: it builds both result sets, and the second call repeated
        // every aggregate.
        $salesData = $this->get_provider_sales_data($request);
        $vehicles = $salesData['vehicles']->paginate(config('default_pagination'))->withQueryString();
        $trip_totals = $salesData['trip_totals'];

        $monthly_trip = [];
        $label = [];
        if ($filter != 'custom') {
            $trend = app(TripTrendSeriesService::class)->build(
            ['completed' => true, 'zone' => $zone, 'provider' => $provider], $filter, TripTrendSeriesService::MONTHS, TripTrendSeriesService::DAYS);
            $monthly_trip = $trend['series'];
            $label = $trend['label'];
            $data = $trend['data'];
        } else {
            $trend = app(TripTrendSeriesService::class)->buildCustomRange(
            ['completed' => true, 'zone' => $zone, 'provider' => $provider], $from, $to, TripTrendSeriesService::MONTHS);
            $monthly_trip = $trend['series'];
            $label = $trend['label'];
            $data = $trend['data'];
        }

        return view('rental::admin.report.provider-sales-report', compact('zone', 'provider', 'vehicles', 'trip_totals', 'data', 'label', 'filter'));
    }
    public function providerSalesExport(Request $request)
    {
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $filter = $request->query('filter', 'all_time');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');


        // One call, not two: the same builder was assembled twice for one export, and the second
        // asked for a `trips` key this data set stopped carrying when the totals became a single
        // pre-aggregated row -- which is what threw on every request.
        $salesData = $this->get_provider_sales_data($request);
        $vehicles = $salesData['vehicles']->get();

        $data = [
            'vehicles'=>$vehicles,
            'trip_totals'=>$salesData['trip_totals'],
            'search'=>$request->search??null,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'zone'=>app(ReportFilterLabelService::class)->zone($zone_id),
            'provider'=>app(ReportFilterLabelService::class)->provider($provider_id),
            'filter'=>$filter,
        ];
        if ($request->type == 'excel') {
            return Excel::download(new ProviderSalesReportExport($data), 'ProviderVehicleReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new ProviderSalesReportExport($data), 'ProviderVehicleReport.csv');
        }
    }
    private static function get_provider_sales_data($request){
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);
        [$rangeStart, $rangeEnd] = (new self)->tripDateRange($filter, $from, $to);

        $vehicles = app(AdminReportQueryService::class)->salesVehicleQuery($zone, $provider, $request['search'] ?? null, $filter, $from, $to);

        // One aggregate row, not ->get(). This hydrated every completed trip -- 1.4M of them
        // -- each with its trip_transaction and three correlated withSum() subqueries, to
        // produce the six scalars the view actually reads. It crashed the worker outright.
        //
        // trip_transaction is a hasOne and no trip has more than one row, so the left join
        // cannot fan out and duplicate trip_amount.
        $tripTotals = app(AdminReportQueryService::class)->salesTripTotals($zone, $provider, $rangeStart, $rangeEnd);

        return ['vehicles' => $vehicles, 'trip_totals' => $tripTotals];
    }
    public function providerTripReport(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');



        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);

        $rentalModuleId = app(ReportFilterSubjectService::class)->rentalModuleId();

        $trips = app(AdminReportQueryService::class)->tripRowsQuery($zone, $provider, $request['search'] ?? null, $filter, $from, $to)->paginate(config('default_pagination'));

        // One aggregate row instead of hydrating every matching trip with three relations and
        // reducing the collection in PHP eleven times. Against 2M trips that crashed the
        // worker. proDiscount is a hasOne, so the left join cannot duplicate a trip.
        [$rangeStart, $rangeEnd] = $this->tripDateRange($filter, $from, $to);

        $ongoingStatuses = ['pending', 'accepted', 'confirmed', 'processing', 'ongoing'];
        $canceledStatuses = ['failed', 'canceled'];
        $ongoingList = "'".implode("','", $ongoingStatuses)."'";
        $canceledList = "'".implode("','", $canceledStatuses)."'";

        $tripTotals = app(AdminReportQueryService::class)->tripReportTotals($zone, $provider, $rangeStart, $rangeEnd, $ongoingList, $canceledList);

        $trips_count = (int) ($tripTotals->trips_count ?? 0);
        $total_trip_amount = (float) ($tripTotals->total_trip_amount ?? 0);
        $total_coupon_discount = (float) ($tripTotals->total_coupon_discount ?? 0);
        $total_product_discount = (float) ($tripTotals->total_product_discount ?? 0);
        $total_pro_discount = (float) ($tripTotals->total_pro_discount ?? 0);
        $total_ongoing = (float) ($tripTotals->total_ongoing ?? 0);
        $total_canceled = (float) ($tripTotals->total_canceled ?? 0);
        $total_completed = (float) ($tripTotals->total_completed ?? 0);
        $total_ongoing_count = (int) ($tripTotals->total_ongoing_count ?? 0);
        $total_canceled_count = (int) ($tripTotals->total_canceled_count ?? 0);
        $total_completed_count = (int) ($tripTotals->total_completed_count ?? 0);

        $trip_payment_methods = app(AdminReportQueryService::class)->tripReportPaymentMethods($zone, $provider, $filter, $from, $to);

        $monthly_trip = [];
        $label = [];
        if ($filter != 'custom') {
            $trend = app(TripTrendSeriesService::class)->build(
            ['zone' => $zone, 'provider' => $provider, 'driven_by' => request('driven_by')], $filter, TripTrendSeriesService::MONTHS, TripTrendSeriesService::DAYS);
            $monthly_trip = $trend['series'];
            $label = $trend['label'];
            $data = $trend['data'];
        } else {
            $trend = app(TripTrendSeriesService::class)->buildCustomRange(
            ['zone' => $zone, 'provider' => $provider, 'driven_by' => request('driven_by')], $from, $to, TripTrendSeriesService::MONTHS);
            $monthly_trip = $trend['series'];
            $label = $trend['label'];
            $data = $trend['data'];
        }


        return view('rental::admin.report.provider-trip-report', compact('zone', 'provider', 'trips', 'trips_count', 'monthly_trip', 'total_trip_amount', 'trip_payment_methods', 'total_coupon_discount', 'total_product_discount', 'total_pro_discount', 'label', 'data', 'filter', 'total_ongoing', 'total_canceled', 'total_completed', 'total_ongoing_count', 'total_canceled_count', 'total_completed_count', 'rentalModuleId'));
    }
    public function providerTripExport(Request $request)
    {

        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $provider_id = $request->query('provider_id', 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $provider = app(ReportFilterSubjectService::class)->provider($provider_id);
        $filter = $request->query('filter', 'all_time');

        $trips = app(AdminReportQueryService::class)->tripRowsQuery($zone, $provider, $request['search'] ?? null, $filter, $from, $to)->get();

        $trips_list = app(AdminReportQueryService::class)->tripRowsQuery($zone, $provider, null, $filter, $from, $to)->get();

        $total_trip_amount = $trips_list->sum('trip_amount');
        $total_ongoing_count = $trips_list->whereIn('trip_status', ['pending', 'accepted', 'confirmed', 'processing', 'ongoing'])->count();
        $total_canceled_count = $trips_list->whereIn('trip_status', ['failed', 'canceled'])->count();
        $total_completed_count = $trips_list->where('trip_status', 'completed')->count();


        $data = [
            'trips'=>$trips,
            'total_trips'=>$trips->count(),
            'total_trip_amount'=>app(CurrencyService::class)->format($total_trip_amount),
            'total_ongoing_count'=>$total_ongoing_count,
            'total_canceled_count'=>$total_canceled_count,
            'total_completed_count'=>$total_completed_count,
            'search'=>$request->search??null,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'zone'=>app(ReportFilterLabelService::class)->zone($zone_id),
            'provider'=>app(ReportFilterLabelService::class)->provider($provider_id),
            'filter'=>$filter,
        ];
        if ($request->type == 'excel') {
            return Excel::download(new ProviderTripReportExport($data), 'ProviderTripReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new ProviderTripReportExport($data), 'ProviderTripReport.csv');
        }
    }
    public function generateStatement($id)
    {
        app(RentalReportPdfService::class)->statement($id);
    }

    public function tripInvoice($id)
    {
        app(RentalReportPdfService::class)->tripInvoice($id);

        return back();
    }

}

