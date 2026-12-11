<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminDashboardService;
use App\Services\Admin\AdminService;
use App\Services\Admin\AdminSidebarCountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

/**
 * The four admin dashboard screens and the four cards their JS redraws (doc section 69).
 *
 * All the counting is in `AdminDashboardService`, including the `dash_params` session memo the four
 * POST endpoints read and write. What is left here is which screen asked, and which partial to
 * render back.
 *
 * Every screen renders `admin-views.dashboard-{module_type}` -- the module decides the whole
 * layout, so these are four routes over a dozen different views.
 */
class DashboardController extends Controller
{
    public function __construct(
        protected AdminDashboardService $adminDashboardService,
    ) {
    }

    public function dashboard(Request $request)
    {
        $admin = auth('admin')->user();
        if ($admin && $admin->role_id != 1 && ! app(AdminService::class)->canManageModule('dashboard')) {
            $landing = app(AdminService::class)->landingUrl();
            if ($landing) {
                return redirect($landing);
            }
        }

        $module_type = Config::get('module.current_module_type');

        // These module types have their own dashboard in their own module, so /admin is only a
        // doorway. `settings` has no dashboard at all and goes to business setup.
        $redirect = match ($module_type) {
            'settings' => redirect()->route('admin.business-settings.business-setup'),
            'ride-share' => addon_published_status('RideShare') == 1
                ? redirect()->route('admin.ride-share.dashboard')
                : view('errors.404'),
            'rental' => addon_published_status('Rental') == 1
                ? redirect()->route('admin.rental.dashboard')
                : view('errors.404'),
            'service' => addon_published_status('Service') == 1
                ? redirect()->route('admin.service.dashboard')
                : view('errors.404'),
            default => null,
        };
        if ($redirect) {
            return $redirect;
        }

        $params = $this->adminDashboardService->rememberParams($request);
        // `defer: true` -- the order stats and top customers only if cached; a miss is a
        // placeholder that module-dashboard.js fills from sections() once the page has loaded.
        $data = $this->adminDashboardService->dashboardData(defer: true);

        return view("admin-views.dashboard-{$module_type}", [
            'data' => $data,
            'total_sell' => $data['total_sell'],
            'commission' => $data['commission'],
            'delivery_commission' => $data['delivery_commission'],
            'label' => $data['label'],
            'params' => $params,
            'module_type' => $module_type,
        ]);
    }

    public function user_dashboard(Request $request)
    {
        $params = $this->adminDashboardService->rememberParams($request);

        // `withStats: false` -- this screen draws its own counters and never had the order stats
        // or the user overview in `$data`.
        $data = $this->adminDashboardService->dashboardData(withStats: false);

        return view('admin-views.dashboard-'.Config::get('module.current_module_type'), $this->adminDashboardService->userScreen($params) + [
            'data' => $data,
            'total_sell' => $data['total_sell'],
            'commission' => $data['commission'],
            'delivery_commission' => $data['delivery_commission'],
            'params' => $params,
            'module_type' => Config::get('module.current_module_type'),
        ]);
    }

    public function transaction_dashboard(Request $request)
    {
        return view('admin-views.dashboard-'.Config::get('module.current_module_type'));
    }

    public function dispatch_dashboard(Request $request)
    {
        $params = $this->adminDashboardService->rememberParams($request);
        $module_type = Config::get('module.current_module_type');

        // `statsOnly: true` -- this screen stops after the order stats, so `$data` here is the
        // order counters themselves, not the full dashboard array. `defer: true` -- only if cached;
        // otherwise the donut is a placeholder filled from dispatch_active_orders().
        return view("admin-views.dashboard-{$module_type}", $this->adminDashboardService->dispatchScreen($params) + [
            'data' => $this->adminDashboardService->dashboardData(statsOnly: true, defer: true),
            'module_type' => $module_type,
        ]);
    }

    public function order(Request $request)
    {
        $params = $this->adminDashboardService->updateParam('statistics_type', $request['statistics_type']);

        return response()->json([
            'view' => $this->orderStatsView($this->adminDashboardService->orderStats($params['zone_id'], $params['module_id'])),
        ], 200);
    }

    /**
     * Parcel and food count different things, so each has its own order-stats partial.
     */
    private function orderStatsPartial(): string
    {
        return match (Config::get('module.current_module_type')) {
            'parcel' => 'admin-views.partials._dashboard-order-stats-parcel',
            'food' => 'admin-views.partials._dashboard-order-stats-food',
            default => 'admin-views.partials._dashboard-order-stats',
        };
    }

    public function zone(Request $request)
    {
        $this->adminDashboardService->updateParam('zone_id', $request['zone_id']);

        // `wait: true` -- the admin asked for this zone, so a missing leaderboard is built now
        // rather than answered empty. A card whose build is still running elsewhere comes back as
        // its placeholder, which the page then fetches like a first render's.
        $data = $this->adminDashboardService->dashboardData(wait: true);
        $module_type = Config::get('module.current_module_type');

        return response()->json([
            'popular_restaurants' => view('admin-views.partials._popular-restaurants', ['popular' => $data['popular']])->render(),
            'top_deliveryman' => view('admin-views.partials._top-deliveryman', ['top_deliveryman' => $data['top_deliveryman']])->render(),
            'top_rated_foods' => view('admin-views.partials._top-rated-foods', ['top_rated_foods' => $data['top_rated_foods']])->render(),
            'top_rated_stores' => view('admin-views.partials._top-rated-stores', ['top_rated_stores' => $data['top_rated_stores']])->render(),
            'top_restaurants' => view('admin-views.partials._top-restaurants', ['top_restaurants' => $data['top_restaurants']])->render(),
            'top_customers' => $this->topCustomersView($data['top_customers']),
            'top_selling_foods' => view('admin-views.partials._top-selling-foods', ['top_sell' => $data['top_sell']])->render(),

            'user_overview' => view($this->userOverviewPartial($module_type), compact('data'))->render(),
            'monthly_graph' => view('admin-views.partials._monthly-earning-graph', [
                'total_sell' => $data['total_sell'],
                'commission' => $data['commission'],
                'delivery_commission' => $data['delivery_commission'],
                'label' => $data['label'],
            ])->render(),
            'stat_zone' => view('admin-views.partials._zone-change', compact('data'))->render(),
            'order_stats' => $this->orderStatsView(empty($data['order_stats_pending']) ? $data : null),
        ], 200);
    }

    /**
     * The dashboard cards a first render left as placeholders, named in `sections[]` and built
     * while this request waits. Keyed like zone()'s response, so the page swaps them the same way.
     */
    public function sections(Request $request)
    {
        $params = $this->adminDashboardService->params();
        $sections = (array) $request->query('sections', []);
        $response = [];

        if (in_array('order_stats', $sections, true)) {
            $response['order_stats'] = $this->orderStatsView($this->adminDashboardService->orderStats($params['zone_id'], $params['module_id']));
        }

        if (in_array('top_customers', $sections, true)) {
            $response['top_customers'] = $this->topCustomersView($this->adminDashboardService->topCustomers($params, wait: true));
        }

        return response()->json($response, 200);
    }

    /**
     * The dispatch screen's "Active orders" donut, for a first render that found the order stats
     * uncached.
     */
    public function dispatch_active_orders(Request $request)
    {
        $params = $this->adminDashboardService->params();
        $data = $this->adminDashboardService->orderStats($params['zone_id'], $params['module_id']);

        return response()->json([
            'active_orders' => $data === null
                ? $this->placeholder('active_orders')
                : view('admin-views.partials._dispatch-active-orders', compact('data'))->render(),
        ], 200);
    }

    /**
     * The dispatch rail's badges for the modules in `modules[]` that it rendered uncached, as
     * `{module_id: {unassigned, ongoing}}` -- or `{module_id: null}` while another request is still
     * counting that module, which the rail retries.
     */
    public function dispatch_sidebar_counts(Request $request)
    {
        $counts = [];

        foreach (AdminSidebarCountService::dispatchModules((array) $request->query('modules', [])) as $moduleId => $isParcel) {
            $counts[$moduleId] = AdminSidebarCountService::dispatch(moduleId: (int) $moduleId, isParcel: $isParcel);
        }

        // An object even when empty, so the script can always index it by module id.
        return response()->json((object) $counts, 200);
    }

    /**
     * The stats row, or -- null: another request's build outlasted the wait -- its placeholder,
     * which module-dashboard.js retries.
     */
    private function orderStatsView(?array $data): string
    {
        return $data === null ? $this->placeholder('order_stats') : view($this->orderStatsPartial(), compact('data'))->render();
    }

    private function topCustomersView($top_customers): string
    {
        return $top_customers === null
            ? $this->placeholder('top_customers')
            : view('admin-views.partials._top-customer', compact('top_customers'))->render();
    }

    private function placeholder(string $section): string
    {
        return view('admin-views.partials._dashboard-deferred', compact('section'))->render();
    }

    private function userOverviewPartial(?string $module_type): string
    {
        return $module_type == 'parcel'
            ? 'admin-views.partials._user-overview-chart-parcel'
            : 'admin-views.partials._user-overview-chart';
    }

    public function user_overview(Request $request)
    {
        $params = $this->adminDashboardService->updateParam('user_overview', $request['user_overview']);

        $data = $this->adminDashboardService->userOverview($params['zone_id'], $params['module_id']);

        return response()->json([
            'view' => view($this->userOverviewPartial(Config::get('module.current_module_type')), compact('data'))->render(),
        ], 200);
    }

    public function commission_overview(Request $request)
    {
        $this->adminDashboardService->updateParam('commission_overview', $request['commission_overview']);

        $data = $this->adminDashboardService->commissionChart();

        return response()->json([
            'view' => view('admin-views.partials._monthly-earning-graph', [
                'total_sell' => $data['total_sell'],
                'commission' => $data['commission'],
                'delivery_commission' => $data['delivery_commission'],
                'label' => $data['label'],
            ])->render(),
        ], 200);
    }
}
