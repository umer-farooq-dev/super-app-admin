<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Config;
use Modules\Rental\Services\AdminDashboardService;

/**
 * The admin rental dashboard (doc section 79).
 *
 * `AdminDashboardService` holds every count and the chart's bucket arithmetic. What is left here is
 * reading the five selectors, choosing between the page and the AJAX bundle, and formatting the
 * numbers the chart's JS consumes.
 *
 * Each card keeps its **own** period selector -- `statistics_type` / `statistics_chart_type` for
 * the status cards, `trip_overview` + `trip_driven_by` for the trip-type card,
 * `commission_overview` for the earning chart -- so changing the zone does not reset the others.
 * That is why the three selectors are read separately rather than resolved into one context.
 */
class DashboardController extends Controller
{
    public function __construct(
        protected AdminDashboardService $dashboardService,
    ) {
    }

    /**
     * @return Application|Factory|View|RedirectResponse|JsonResponse
     */
    public function dashboard(Request $request): Application|Factory|View|RedirectResponse|JsonResponse
    {
        $zone_id = $request->input('zone_id', 'all');

        $tripQuery = $this->dashboardService->tripQuery(
            $zone_id,
            $request->input('statistics_type', 'all'),
            $request->input('statistics_chart_type', 'all'),
        );

        // The trip type card keeps its own period and rent type, so a zone change doesn't reset them.
        $typeCounts = $this->dashboardService->tripTypeCounts(
            $zone_id, $request->input('trip_overview', 'all'), $request->input('trip_driven_by', 'all')
        );
        $typeTotal = array_sum($typeCounts);

        $distanceWiseCount = $typeCounts['distance_wise'] ?? 0;
        $hourlyCount = $typeCounts['hourly'] ?? 0;
        $daywiseCount = $typeCounts['day_wise'] ?? 0;

        $statusCounts = $this->dashboardService->statusCounts($tripQuery);
        $flowCounts = $this->dashboardService->statusCountsByFlow($tripQuery);

        $status = $this->statusFigures($statusCounts);
        $zoneName = $this->dashboardService->zoneName($zone_id);

        $module_type = Config::get('module.current_module_type');
        if ($module_type == 'settings') {
            return redirect()->route('admin.business-settings.business-setup');
        }

        $data = $this->chartData($request);
        [
            'total_sell' => $total_sell, 'commission' => $commission, 'total_subs' => $total_subs,
            'driver_sell' => $driver_sell, 'self_sell' => $self_sell, 'top_customers' => $topCustomers,
            'top_providers' => $topProviders, 'label' => $label,
        ] = $data;
        $grossEarning = collect($total_sell)->sum();

        if ($request->ajax()) {
            return response()->json([
                'delivery_statistics' => view('rental::admin.partials.delivery-statistics', $status + compact('flowCounts'))->render(),
                'top_providers' => view('rental::admin.partials.top-providers', compact('topProviders'))->render(),
                'top_customers' => view('rental::admin.partials.top-customers', compact('topCustomers'))->render(),
                'sale_chart' => view('rental::admin.partials.sale-chart', compact('total_sell', 'commission', 'total_subs', 'label', 'driver_sell', 'self_sell'))->render(),
                'by_trip_type' => view('rental::admin.partials.by-trip-type', ['typeCounts' => $typeCounts, 'totalCount' => $typeTotal])->render(),
                'zoneName' => $zoneName,
                'daywiseCount' => $daywiseCount,
                'hourlyCount' => $hourlyCount,
                'distanceWiseCount' => $distanceWiseCount,
                'totalCount' => $status['totalCount'],
            ] + $this->chartSeries($data, $grossEarning), 200);
        }

        return view("rental::admin.dashboard-{$module_type}", $status + compact(
            'zoneName',
            'total_sell', 'commission', 'total_subs', 'driver_sell', 'self_sell', 'topCustomers', 'topProviders', 'label', 'distanceWiseCount', 'hourlyCount', 'daywiseCount', 'typeCounts', 'typeTotal', 'flowCounts'
        ));
    }

    /** The trip status counts under the names the dashboard views read; a status with no trips is 0. */
    private function statusFigures($statusCounts): array
    {
        $totalCount = $statusCounts->sum();
        $pendingCount = $statusCounts['pending'] ?? 0;
        $confirmedCount = $statusCounts['confirmed'] ?? 0;
        $ongoingCount = $statusCounts['ongoing'] ?? 0;
        $completedCount = $statusCounts['completed'] ?? 0;
        $canceledCount = $statusCounts['canceled'] ?? 0;
        $paymentFailedCount = $statusCounts['payment_failed'] ?? 0;

        return compact('pendingCount', 'confirmedCount', 'ongoingCount', 'completedCount', 'canceledCount', 'paymentFailedCount', 'totalCount');
    }

    /**
     * @return Application|Factory|View|RedirectResponse|JsonResponse
     */
    public function byTripType(Request $request): Application|Factory|View|RedirectResponse|JsonResponse
    {
        // One grouped count for every type, legacy distance_wise included; optionally one rent type.
        $typeCounts = $this->dashboardService->tripTypeCounts(
            $request->input('zone_id', 'all'),
            $request->input('trip_overview', 'all'),
            $request->input('trip_driven_by', 'all'),
        );

        $totalCount = array_sum($typeCounts);

        return response()->json([
            'view' => view('rental::admin.partials.by-trip-type', compact('typeCounts', 'totalCount'))->render(),
            'hourlyCount' => $typeCounts['hourly'] ?? 0,
            'daywiseCount' => $typeCounts['day_wise'] ?? 0,
            'distanceWiseCount' => $typeCounts['distance_wise'] ?? 0,
            'typeCounts' => $typeCounts,
            'totalCount' => $totalCount,
        ], 200);
    }

    /**
     * @return Application|Factory|View|RedirectResponse|JsonResponse
     */
    public function commissionOverview(Request $request): Application|Factory|View|RedirectResponse|JsonResponse
    {
        $data = $this->chartData($request);

        $total_sell = $data['total_sell'];
        $commission = $data['commission'];
        $total_subs = $data['total_subs'];
        $driver_sell = $data['driver_sell'];
        $self_sell = $data['self_sell'];
        $label = $data['label'];
        $grossEarning = collect($total_sell)->sum();

        return response()->json([
            'view' => view('rental::admin.partials.sale-chart', compact('total_sell', 'commission', 'total_subs', 'label', 'grossEarning', 'driver_sell', 'self_sell'))->render(),
        ] + $this->chartSeries($data, $grossEarning), 200);
    }

    /**
     * The chart reads its filters with array access, so an absent one is null rather than a
     * default -- `module_id` and `zone_id` are only applied when numeric, and an absent
     * `commission_overview` falls to the all-time bucketing.
     */
    private function chartData(Request $request): array
    {
        return $this->dashboardService->dashboardData(
            $request['module_id'],
            $request['zone_id'],
            $request['commission_overview'],
        );
    }

    /**
     * The chart's numbers as its JS wants them: fixed to two decimals as strings, the labels
     * stripped of the quotes the views need.
     *
     * Both JSON responses send exactly this block, in this order.
     */
    private function chartSeries(array $data, $grossEarning): array
    {
        $fixed = fn (array $series) => array_map(
            fn ($val) => number_format((float) $val, 2, '.', ''),
            array_values($series)
        );

        return [
            'total_sell' => $fixed($data['total_sell']),
            'commission' => $fixed($data['commission']),
            'total_subs' => $fixed($data['total_subs']),
            'labels' => array_map(fn ($val) => trim($val, '"'), $data['label']),
            'grossEarning' => number_format((float) $grossEarning, 2, '.', ''),
        ];
    }
}
