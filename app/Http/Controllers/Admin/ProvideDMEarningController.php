<?php

namespace App\Http\Controllers\Admin;

use App\Exports\DeliverymanPaymentExport;
use App\Http\Controllers\Controller;
use App\Services\DeliveryMan\ProvideDMEarningService;
use App\Services\Payment\AccountTransactionService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Paying a rider their earnings (Phase 4 slice 8, doc section 47).
 *
 * `store()` is a single service call because its three checks happen in an order a FormRequest
 * cannot reproduce — the rider is loaded and the balance compared **before** validation is
 * consulted, so an unknown `deliveryman_id` answers 404 rather than a validation error. See
 * `ProvideDMEarningService::payOut()`.
 *
 * `create`, `edit` and `update` are routed and empty, and were before this refactor.
 */
class ProvideDMEarningController extends Controller
{
    public function __construct(
        protected ProvideDMEarningService $earningService,
    ) {
    }

    public function index(Request $request): View
    {
        return view('admin-views.deliveryman-earning-provide.index', [
            'provide_dm_earning' => $this->earningService->getAdminList(
                $this->filters($request),
                ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)]
            )->appends($request->except('page')),
            'summary' => $this->earningService->adminSummary(),
        ]);
    }

    public function create(): void
    {
    }

    /** Answers the bare body `200` on success — the screen's JS checks for exactly that. */
    public function store(Request $request): JsonResponse
    {
        $result = $this->earningService->payOut($request->all());

        if (isset($result['errors'])) {
            return response()->json(['errors' => $result['errors']]);
        }

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], 200);
        }

        return response()->json(200);
    }

    public function show(mixed $id): View
    {
        return view('admin-views.account.view', [
            'account_transaction' => app(AccountTransactionService::class)->findWithDeliveryMan($id),
        ]);
    }

    public function edit(mixed $id): void
    {
    }

    public function update(Request $request, mixed $id): void
    {
    }

    public function destroy(mixed $id): RedirectResponse
    {
        $earning = $this->earningService->find($id);

        if (! $earning) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $this->earningService->delete($earning);

        Toastr::success(translate('messages.Provided dm earnings removed'));

        return back();
    }

    public function dm_earning_list_export(Request $request): ?BinaryFileResponse
    {
        $data = [
            'dm_earnings' => $this->earningService->exportRows($this->filters($request)),
            'search' => $request->search ?? null,
        ];

        // Neither branch taken for any other `type` — the original answered null too.
        if ($request->type == 'excel') {
            return Excel::download(new DeliverymanPaymentExport($data), 'ProvideDMEarning.xlsx');
        } elseif ($request->type == 'csv') {
            return Excel::download(new DeliverymanPaymentExport($data), 'ProvideDMEarning.csv');
        }

        return null;
    }

    public function search_deliveryman_earning(Request $request): JsonResponse
    {
        $provide_dm_earning = $this->earningService->searchAdminList(['search' => $request['search'] ?? '']);

        return response()->json([
            'view' => view('admin-views.deliveryman-earning-provide.partials._table', compact('provide_dm_earning'))->render(),
            'total' => $provide_dm_earning->count(),
        ]);
    }

    /**
     * `isset($request['search'])` and not `filled()`: an empty `?search=` still switches the
     * rider-name clause on, which is what the list and the export have always done.
     */
    private function filters(Request $request): array
    {
        return isset($request['search']) ? ['search' => $request['search']] : [];
    }
}
