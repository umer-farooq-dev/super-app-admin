<?php

namespace App\Http\Controllers\Admin;

use App\Exports\CustomerLoyaltyTransactionExport;
use App\Http\Controllers\Controller;
use App\Services\Customer\UserService;
use App\Services\Payment\LoyaltyPointTransactionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The customer loyalty-point report (Phase 4 slice 5, doc section 45).
 *
 * The ten-clause filter chain this screen runs used to be written out **four times** in this file.
 * It is now `LoyaltyPointTransactionService::reportQuery()`, which the totals, the list and the
 * export all build on — see that method's docblock for the two places the original's duplication
 * was deliberate and is preserved.
 *
 * `set_date` seeds the session range the report falls back to; the same pattern as
 * `Report/ExpenseReportController::setDate`, which is deletion candidate D-1. **This one is
 * routed and used** (`admin.users.customer.loyalty-point.set-date`), so it stays.
 */
class LoyaltyPointController extends Controller
{
    public function __construct(
        protected LoyaltyPointTransactionService $loyaltyPointService,
    ) {
    }

    public function report(Request $request): View
    {
        $filters = $this->filters($request);

        return view('admin-views.customer.loyalty-point.report', [
            'data' => $this->loyaltyPointService->reportTotals($filters),
            'transactions' => $this->loyaltyPointService->reportList($filters, [
                'per_page' => config('default_pagination'),
                'page' => $request->input('page', 1),
            ]),
            'filter' => $filters['filter'],
        ]);
    }

    public function export(Request $request): ?BinaryFileResponse
    {
        $filters = $this->filters($request);

        $data = [
            'transactions' => $this->loyaltyPointService->reportExportRows($filters),
            'data' => $this->loyaltyPointService->reportTotals($filters),
            'from' => $request->from ?? null,
            'to' => $request->to ?? null,
            'transaction_type' => $request->transaction_type ?? null,
            'customer' => $request->customer_id
                ? app(UserService::class)->findFullName($request->customer_id)
                : null,
        ];

        // Neither branch taken for any other `type` — the original answered null too.
        if ($request->type == 'excel') {
            return Excel::download(new CustomerLoyaltyTransactionExport($data), 'CustomerLoyaltyTransactions.xlsx');
        } elseif ($request->type == 'csv') {
            return Excel::download(new CustomerLoyaltyTransactionExport($data), 'CustomerLoyaltyTransactions.csv');
        }

        return null;
    }

    public function set_date(Request $request): RedirectResponse
    {
        session()->put('from_date', date('Y-m-d', strtotime($request['from'])));
        session()->put('to_date', date('Y-m-d', strtotime($request['to'])));

        return back();
    }

    /**
     * Both screens read the range the same way, and both seed the session first.
     *
     * `date('Y-m-30')` for the default `to` is the original's, and it is wrong in February — kept,
     * because changing it would move the default window every user of this screen sees.
     */
    private function filters(Request $request): array
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }

        return [
            'from' => $request->from,
            'to' => $request->to,
            'session_from' => $request->from ?: session('from_date'),
            'session_to' => $request->to ?: session('to_date'),
            'filter' => $request->query('filter', 'all_time'),
            'transaction_type' => $request->transaction_type ?? 'all',
            'customer_id' => $request->customer_id,
        ];
    }
}
