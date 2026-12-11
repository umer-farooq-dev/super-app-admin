<?php

namespace Modules\Rental\Http\Controllers\Web\Provider;

use App\Http\Controllers\Controller;
use App\Navigation\VendorNav;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Rental\Services\ProviderDashboardService;

/**
 * The provider panel's rental dashboard: the trip cards and the earning chart, each refreshable on
 * its own.
 *
 * `ProviderDashboardService` holds both (doc section 91) and reads the store from the session, so
 * what is left here is the permission gate, the two window parameters and rendering.
 */
class ProviderDashBoardController extends Controller
{
    public function __construct(private readonly ProviderDashboardService $dashboard)
    {
    }

    public function providerDashboard(Request $request)
    {
        // An employee whose role lacks Dashboard goes to the first page they may open, as on the
        // core vendor dashboard; with none, they get no trip or earning figures.
        if (! VendorNav::can('dashboard')) {
            $landing = collect(['trip' => 'vendor.trip.list', 'vehicle' => 'vendor.vehicle.list', 'driver' => 'vendor.driver.list'])
                ->filter(fn ($route, $permission) => VendorNav::can($permission) && Route::has($route))
                ->map(fn ($route) => route($route))
                ->first() ?? VendorNav::landingUrl();
            abort_unless($landing, 403);

            return redirect($landing);
        }

        $chart = $this->dashboard->earningChart($request->input('commission_overview', 'this_year'));
        $vehicles = $this->dashboard->vehicleHighlights();
        
        return view('rental::provider.dashboard.dashboard',
            $this->dashboard->tripCounts($request->input('statistics_type', 'all')) + [
                'commission' => $chart['commission'],
                'driver_earning' => $chart['driver_earning'],
                'self_earning' => $chart['self_earning'],
                'label' => $chart['label'],
                // The item-card rails, as the store dashboard draws them; each card opens the vehicle.
                'topBooked' => $vehicles['top_booked']->map(fn ($vehicle) => [
                    'url' => route('vendor.vehicle.details', $vehicle->id),
                    'image' => $vehicle->thumbnail_full_url,
                    'name' => $vehicle->name,
                    'metric' => $vehicle->total_trip,
                ]),
                'topRated' => $vehicles['top_rated']->map(fn ($vehicle) => [
                    'url' => route('vendor.vehicle.details', $vehicle->id),
                    'image' => $vehicle->thumbnail_full_url,
                    'name' => $vehicle->name,
                    'sub' => translate('Reviews').': '.number_format($vehicle->total_reviews),
                    'metric' => $vehicle->avg_rating,
                    'metric_text' => number_format((float) $vehicle->avg_rating, 1),
                ]),
            ]);
    }

    public function deliveryStatistics(Request $request): JsonResponse
    {
        $counts = $this->dashboard->tripCounts($request->input('statistics_type', 'all'));

        return response()->json([
            'delivery_statistics' => view('rental::provider.dashboard._delivery-statistics', $counts)->render(),
        ], 200);
    }

    public function commissionOverview(Request $request): JsonResponse
    {
        $chart = $this->dashboard->earningChart($request->input('commission_overview', 'this_year'));
        $commission = $chart['commission'];
        $label = $chart['label'];
        $grossEarning = collect($commission)->sum();

        return response()->json([
            'view' => view('rental::provider.dashboard._sale-chart', [
                'commission' => $commission,
                'label' => $label,
                'grossEarning' => $grossEarning,
                'driver_earning' => $chart['driver_earning'],
                'self_earning' => $chart['self_earning'],
            ])->render(),
            'grossEarning' => $grossEarning,
            'commission' => array_map(fn ($val) => number_format((float) $val, 2, '.', ''), array_values($commission)),
            'labels' => array_map(fn ($val) => trim($val, '"'), $label),
        ], 200);
    }
}
