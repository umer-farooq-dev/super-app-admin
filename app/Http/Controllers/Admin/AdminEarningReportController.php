<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\OrderTransaction;
use App\Models\ProCustomerTransaction;
use App\Models\SubscriptionTransaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Services\Report\AdminEarningReportService;
use App\Traits\Report\ReportGeneratorTrait;
use Illuminate\Http\JsonResponse;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\AdminEarningTransactionExport;
use App\Exports\DeliverymanEarningTransactionExport;
use App\Services\DeliveryMan\DeliveryManService;

class AdminEarningReportController extends Controller
{
    use ReportGeneratorTrait {
        getDeliveryManEarningTransactions as generateDeliveryManEarningTransactions;
    }

    public function __construct(
        protected AdminEarningReportService $adminEarningReportService,
    ) {
    }

    private function resolveModuleId(Request $request): string
    {
        return $request->query('module_id', 'all');
    }

    private function hasModuleFilter($module_id): bool
    {
        return !in_array($module_id, [null, '', 'all'], true);
    }

    private function shouldIncludeSubscription(array $order_types): bool
    {
        return !in_array('parcel', $order_types, true);
    }

    private function shouldIncludeProCustomer(array $order_types, $module_id): bool
    {
        return $this->shouldIncludeSubscription($order_types) && !$this->hasModuleFilter($module_id);
    }

    public function getAdminEarningReport(Request $request)
    {
        return view('admin-views.report.admin-earning-report');
    }

    public function getAdminEarningSummary(Request $request)
    {
        [$filter, $from, $to] = $this->resolveDateFilter($request);
        $module_id = $this->resolveModuleId($request);
        $order_types = $this->normalizeOrderTypes($request->query('order_types', $request->query('order_type', ['take_away', 'delivery'])));
        $include_subscription = $this->shouldIncludeSubscription($order_types);
        $include_pro_customer = $this->shouldIncludeProCustomer($order_types, $module_id);

        $summary = $this->buildAdminEarningSummary(
            filter: $filter,
            from: $from,
            to: $to,
            module_id: $module_id,
            order_types: $order_types,
            include_subscription: $include_subscription,
            include_pro_customer: $include_pro_customer
        );
        $html = view('admin-views.report.partials._admin-earning-summary', compact('summary'))->render();
        return response()->json(['view' => $html]);
    }

    public function getAdminEarningBreakdown(Request $request)
    {
        [$filter, $from, $to] = $this->resolveDateFilter($request);
        $module_id = $this->resolveModuleId($request);
        $order_types = $this->normalizeOrderTypes($request->query('order_types', $request->query('order_type', ['take_away', 'delivery'])));
        $include_subscription = $this->shouldIncludeSubscription($order_types);
        $include_pro_customer = $this->shouldIncludeProCustomer($order_types, $module_id);

        $summary = $this->buildAdminEarningSummary(
            filter: $filter,
            from: $from,
            to: $to,
            module_id: $module_id,
            order_types: $order_types,
            include_subscription: $include_subscription,
            include_pro_customer: $include_pro_customer
        );
        $earnings = $this->buildEarningBreakdown(
            filter: $filter,
            from: $from,
            to: $to,
            admin_earning: $summary['admin_earning'],
            module_id: $module_id,
            order_types: $order_types
        );

        $earnings['subscription_earning'] = $include_subscription ? $summary['subscription_earning'] : 0;
        $earnings['subscription_percentage'] = $include_subscription ? $summary['subscription_percentage'] : 0;

        $earnings['pro_customer_subscription'] = $include_pro_customer ? $summary['pro_customer_subscription'] : 0;
        $earnings['pro_customer_subscription_percentage'] = $include_pro_customer ? $summary['pro_customer_subscription_percentage'] : 0;


        $html = view('admin-views.report.partials._admin-earning-breakdown', compact('earnings', 'include_subscription', 'include_pro_customer'))->render();
        return response()->json(['view' => $html, 'earnings' => $earnings]);
    }

    public function getAdminExpenseBreakdown(Request $request)
    {
        [$filter, $from, $to] = $this->resolveDateFilter($request);
        $module_id = $this->resolveModuleId($request);
        $order_types = $this->normalizeOrderTypes($request->query('order_types', $request->query('order_type', ['take_away', 'delivery'])));
        $include_subscription = $this->shouldIncludeSubscription($order_types);

        $summary = $this->buildAdminEarningSummary(
            filter: $filter,
            from: $from,
            to: $to,
            module_id: $module_id,
            order_types: $order_types,
            include_subscription: $include_subscription
        );
        $expenses = $this->buildExpenseBreakdown(
            filter: $filter,
            from: $from,
            to: $to,
            admin_expense: $summary['admin_expense'],
            module_id: $module_id,
            order_types: $order_types
        );

        $html = view('admin-views.report.partials._admin-expense-breakdown', compact('expenses', 'include_subscription'))->render();
        return response()->json(['view' => $html]);
    }


    public function getMonthlyEarningsReport(Request $request): JsonResponse
    {
        return response()->json($this->adminEarningReportService->monthlySeries($request));
    }


    public function getZoneWiseEarnings(Request $request): JsonResponse
    {
        $data = $this->adminEarningReportService->zoneWise($request);

        return response()->json([
            'view' => view('admin-views.report.partials._top_zones', $data)->render(),
        ]);
    }

    public function getTopEarningStores(Request $request): JsonResponse
    {
        return response()->json([
            'view' => view('admin-views.report.partials._top_stores',
                $this->adminEarningReportService->topStores($request))->render(),
        ]);
    }

    public function getEarningTransactions(Request $request)
    {
        [$transactions, , $type] = $this->earningTransactionsFor($request, nopaginate: false);

        $view = 'admin-views.report.partials._transaction_table';

        return response()->json([
            'transactions' => $transactions,
            'view' => view()->exists($view) ? view($view, [
                'transactions' => $transactions,
                'type' => $type,
                'use_additional_charge_name_in_breakdown' => true,
            ])->render() : ''
        ]);
    }

    /**
     * The rows and report title for the requested earning-report tab. The screen (paginated) and the
     * export (not) ask the same question, so they share it.
     *
     * @return array{0: mixed, 1: string, 2: string} transactions, title, type
     */
    private function earningTransactionsFor(Request $request, bool $nopaginate): array
    {
        [$filter, $from, $to] = $this->resolveDateFilter($request);
        $module_id = $this->resolveModuleId($request);
        $order_types = $this->normalizeOrderTypes($request->query('order_types', $request->query('order_type', ['take_away', 'delivery'])));
        $type = $request->query('type', 'order');
        $args = compact('request', 'filter', 'from', 'to', 'nopaginate');

        if ($type === 'subscription') {
            $title = 'Subscription_Earning_Report';
            $transactions = $this->shouldIncludeSubscription($order_types)
                ? $this->getSubscriptionEarningTransactions(...$args, module_id: $module_id)
                : collect();
        } elseif ($type === 'pro_customer') {
            $title = 'Pro_Customer_Subscription_Report';
            $transactions = $this->shouldIncludeProCustomer($order_types, $module_id)
                ? $this->getProCustomerSubscriptionTransactions(...$args)
                : collect();
        } elseif ($type === 'expense') {
            $title = 'Admin_Expense_Report';
            $transactions = $this->getExpenseTransactions(...$args, module_id: $module_id, order_types: $order_types);
        } else {
            $title = 'Admin_Earning_Report';
            $transactions = $this->getOrderEarningTransactions(...$args, module_id: $module_id, order_types: $order_types);
        }

        return [$transactions, $title, $type];
    }
    public function getDeliverymanEarningTransactions(Request $request)
    {
        [$filter, $from, $to] = $this->resolveDateFilter($request);
        $delivery_man_id = $request->query('delivery_man_id', 'all');
        $type = 'order';
        $order_types = $this->normalizeOrderTypes($request->query('order_types', $request->query('order_type', ['take_away', 'delivery'])));
        $transactions = $this->generateDeliveryManEarningTransactions(
            request: $request,
            delivery_man_id: $delivery_man_id,
            filter: $filter,
            from: $from,
            to: $to,
            nopaginate: false,
            order_types: $order_types
        );

        $view = 'admin-views.report.partials._transaction_table_deliveryman';

        return response()->json([
            'transactions' => $transactions,
            'view' => view()->exists($view) ? view($view, compact('transactions', 'type'))->render() : ''
        ]);
    }

    public function exportEarningTransactions(Request $request)
    {
        [$filter, $from, $to] = $this->resolveDateFilter($request);
        [$transactions, $title, $type] = $this->earningTransactionsFor($request, nopaginate: true);
        $export_type = $request->query('export_type', 'excel');

        $data = [
            'transactions' => $transactions,
            'filter' => $filter,
            'from' => $from,
            'to' => $to,
            'search' => $request->search,
            'title' => $title,
            'type' => $type,
        ];

        if ($export_type === 'csv') {
            return Excel::download(new AdminEarningTransactionExport($data), $title . '.csv', \Maatwebsite\Excel\Excel::CSV);
        }
        return Excel::download(new AdminEarningTransactionExport($data), $title . '.xlsx', \Maatwebsite\Excel\Excel::XLSX);
    }

    public function exportDeliverymanEarningTransactions(Request $request)
    {
        [$filter, $from, $to] = $this->resolveDateFilter($request);
        $delivery_man_id = $request->query('delivery_man_id', 'all');
        $export_type = $request->query('export_type', 'excel');
        $type = 'order';
        $order_types = $this->normalizeOrderTypes($request->query('order_types', $request->query('order_type', ['take_away', 'delivery'])));
        $transactions = $this->generateDeliveryManEarningTransactions(
            request: $request,
            delivery_man_id: $delivery_man_id,
            filter: $filter,
            from: $from,
            to: $to,
            nopaginate: true,
            order_types: $order_types
        );
        $title = 'Deliveryman_Earning_Report';

        $delivery_man_name = 'All';
        if($delivery_man_id && $delivery_man_id !== 'all'){
            $dm = app(DeliveryManService::class)->findDeliveryManById($delivery_man_id);
            $delivery_man_name = $dm ? $dm->f_name . ' ' . $dm->l_name : 'N/A';
        }

        $data = [
            'transactions' => $transactions,
            'filter' => $filter,
            'from' => $from,
            'to' => $to,
            'search' => $request->search,
            'title' => $title,
            'type' => $type,
            'delivery_man_name' => $delivery_man_name
        ];

        if ($export_type === 'csv') {
            return Excel::download(new DeliverymanEarningTransactionExport($data), $title . '.csv', \Maatwebsite\Excel\Excel::CSV);
        }
        return Excel::download(new DeliverymanEarningTransactionExport($data), $title . '.xlsx', \Maatwebsite\Excel\Excel::XLSX);
    }
}
