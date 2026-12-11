<?php

namespace App\Http\Controllers\Vendor;

use App\Services\Prescription\PrescriptionRequestService;
use App\Services\System\CurrencyService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Services\Vendor\VendorDashboardService;
use App\Services\Vendor\VendorService;
use App\Support\Settings\BusinessRules;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use App\Services\Vendor\VendorEmployeeService;
use App\Services\Store\StoreConfigService;

/**
 * The store owner's landing page.
 *
 * Everything this used to compute in place — eight COUNT(*) queries, a year of transaction rows,
 * two item lists and the low-stock lookup — now comes from `VendorDashboardService`, which in turn
 * asks the services that own those models. What is left here is the page's own decisions: who gets
 * redirected somewhere else, which period the tiles cover, and what the view is handed.
 */
class DashboardController extends BaseController
{
    public function __construct(
        protected VendorDashboardService $dashboardService,
        protected CurrencyService $currencyService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $employeeLanding = app(VendorEmployeeService::class)->landingUrl();

        if ($employeeLanding) {
            return redirect($employeeLanding);
        }

        $store = StoreContext::store();

        if ($store->module_type == 'rental') {
            return to_route('vendor.providerDashboard');
        }

        if ($store->module_type == 'service' && service_addon_active()) {
            return to_route('vendor.service.dashboard');
        }

        $params = ['statistics_type' => $request['statistics_type'] ?? 'overall'];
        session()->put('dash_params', $params);

        $data = $this->statusCounts();
        $data += $this->dashboardService->itemHighlights();

        ['earning' => $earning, 'commission' => $commission] = $this->dashboardService->yearlyEarning($store->id);
        ['count' => $out_of_stock_count, 'item' => $item] = $this->dashboardService->lowStockAlert($store);

        $employee_first_name = auth('vendor_employee')->user()?->f_name;

        return view('vendor-views.dashboard', [
            'data' => $data,
            'earning' => $earning,
            'commission' => $commission,
            'params' => $params,
            'out_of_stock_count' => $out_of_stock_count,
            'item' => $item,
            'employee_first_name' => $employee_first_name,
            'store_name' => $store->name,
            // The welcome banner says "active now" only for an approved store.
            'store_approved' => $store->isApproved(),
            'currency_symbol' => $this->currencyService->symbol(),
            'stat_periods' => $this->statPeriods(),
            'earning_series' => $this->earningSeries($earning, $commission),
            'earning_labels' => $this->earningLabels($earning),
            'earning_totals' => $this->earningTotals($earning, $commission),
        ]);
    }

    /** The period switch above the tiles re-renders just the tiles, nothing else on the page. */
    public function orderStats(Request $request): JsonResponse
    {
        $params = session('dash_params');

        foreach ($params as $key => $value) {
            if ($key == 'statistics_type') {
                $params['statistics_type'] = $request['statistics_type'];
            }
        }

        session()->put('dash_params', $params);

        $data = $this->statusCounts();

        return response()->json([
            'view' => view('vendor-views.partials._dashboard-order-stats', compact('data'))->render(),
        ], 200);
    }

    /** Polled by the dashboard for work that has arrived and not been looked at. */
    public function storeData(): JsonResponse
    {
        $store = StoreContext::store();

        // Polled by the layout on every page, the Business level included, where no store is
        // selected; new-order alerts there are the business order list's job (multi-store plan).
        if (! $store || ! $store->isApproved()) {
            return response()->json(['success' => 1, 'data' => ['new_pending_order' => 0, 'new_confirmed_order' => 0, 'order_type' => 'store_order']]);
        }

        $data = $this->dashboardService->unseenWorkCounts($store);

        if ($store->module_type === 'pharmacy') {
            $sessionKey = 'prescription_assigned_seen_at_'.$store->id;
            $assigned = app(PrescriptionRequestService::class)->unseenAssigned($store, (int) session($sessionKey, 0));
            $data['assigned_prescription_request_id'] = $assigned?->id;

            if ($assigned) {
                session([$sessionKey => $assigned->assigned_at->timestamp]);
            }

            $requestKey = 'prescription_request_seen_at_'.$store->id;
            $pending = session()->has($requestKey) ? app(PrescriptionRequestService::class)->unseenPending($store, (int) session($requestKey)) : null;
            $data['new_prescription_request_id'] = $pending?->id;
            session([$requestKey => $pending ? $pending->created_at->timestamp : (int) session($requestKey, now()->timestamp)]);
        }

        return response()->json([
            'success' => 1,
            'data' => $data,
        ]);
    }

    public function updateDeviceToken(Request $request): JsonResponse
    {
        // An employee's browser is the employee's: it used to overwrite the owner's token, so the
        // owner's pushes went to whichever employee signed in last (multi-store plan, Phase 6).
        $employeeId = auth('vendor_employee')->id();

        app(VendorService::class)->updateFirebaseToken(
            $employeeId
                ? ['vendor_type' => 'employee', 'vendor_employee_id' => $employeeId]
                : ['vendor_type' => 'owner', 'vendor_id' => StoreContext::vendorId()],
            $request->token
        );

        return response()->json(['Token successfully stored.']);
    }

    public function verifiedBadgePopupSeen(Request $request): JsonResponse
    {
        app(StoreConfigService::class)->markVerifiedBadgePopupSeen(StoreContext::store());

        return response()->json(['success' => 1]);
    }

    /** The eight tiles, for whichever period the session currently holds. */
    private function statusCounts(): array
    {
        return $this->dashboardService->orderStatusCounts(
            session('dash_params')['statistics_type'],
            StoreContext::id(),
            BusinessRules::storeConfirmsOrder(),
            (bool) StoreContext::store()->sub_self_delivery,
        );
    }

    /** @return array<string,string> */
    private function statPeriods(): array
    {
        return [
            'overall' => translate('Overall statistics'),
            'today' => translate('Today\'s statistics'),
            'this_month' => translate('This month\'s statistics'),
        ];
    }

    /**
     * Shape the chart reads straight out of `data-series`, so the keys are fixed: adding one here
     * changes the JSON the chart script receives.
     */
    private function earningSeries(array $earning, array $commission): array
    {
        return [
            ['name' => translate('Total earning'), 'tone' => 'teal', 'data' => array_map('floatval', array_values($earning))],
            ['name' => translate('Commission given'), 'tone' => 'amber', 'data' => array_map('floatval', array_values($commission))],
        ];
    }

    /** Month names in the viewer's language, in the order the series are plotted. */
    private function earningLabels(array $earning): array
    {
        return array_map(
            fn ($month) => now()->startOfYear()->addMonths($month - 1)->translatedFormat('M'),
            array_keys($earning)
        );
    }

    /** Year totals beside the legend. Separate from the series so `data-series` stays untouched. */
    private function earningTotals(array $earning, array $commission): array
    {
        return [
            $this->currencyService->format(array_sum(array_map('floatval', array_values($earning)))),
            $this->currencyService->format(array_sum(array_map('floatval', array_values($commission)))),
        ];
    }
}
