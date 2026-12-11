<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\WithdrawalMethodFormRequest;
use App\Services\Payment\WithdrawalMethodService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The admin's catalogue of withdrawal methods (Phase 4 slice 10, doc section 50).
 *
 * This is the catalogue the admin defines, not a vendor's or rider's own payout details — those
 * live behind `DisbursementWithdrawalMethodService` and the two API controllers write only to them,
 * so there is no API write twin here (checked per §35 before slicing).
 *
 * The Toastr strings are the originals and several are **untranslated** on purpose: this screen has
 * always shown raw English (`'Withdrawal method added successfully'`), unlike every other Phase 4
 * screen. Wrapping them in `translate()` would change what a non-English admin sees, so it is left
 * for whoever owns the copy.
 */
class WithdrawalMethodController extends Controller
{
    public function __construct(
        protected WithdrawalMethodService $withdrawalMethodService,
    ) {
    }

    public function list(Request $request): View
    {
        return view('admin-views.withdraw-method.withdraw-methods-list', [
            'withdrawal_methods' => $this->withdrawalMethodService->getAdminList(
                ['search' => $request->has('search') ? $request['search'] : null],
                ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)]
            )->appends($request->except('page')),
            'search' => $request->search,
            'summary' => $this->withdrawalMethodService->adminSummary(),
        ]);
    }

    public function create(): View
    {
        return view('admin-views.withdraw-method.withdraw-methods-create');
    }

    public function store(WithdrawalMethodFormRequest $request): RedirectResponse
    {
        $this->withdrawalMethodService->createOrUpdateByName($request->all());

        Toastr::success('Withdrawal method added successfully');

        return redirect()->route('admin.transactions.withdraw-method.list');
    }

    public function edit(mixed $id): View|RedirectResponse
    {
        $method = $this->withdrawalMethodService->find($id);

        // Guarded as of section 50.1: an unknown id handed the blade a null, which dereferenced it
        // and answered 500. Refused the way the other admin edit screens refuse — a Toastr and
        // back to the list, as in OfflinePaymentMethodController::edit.
        if (! $method) {
            Toastr::error(translate('messages.No data found'));

            return redirect()->route('admin.transactions.withdraw-method.list');
        }

        return view('admin-views.withdraw-method.withdraw-methods-edit', [
            'withdrawal_method' => $method,
        ]);
    }

    public function getMethodInfo(Request $request): JsonResponse
    {
        $withdrawal_method = $this->withdrawalMethodService->find($request->id);

        if (! $withdrawal_method) {
            return response()->json(['errors' => [['code' => 'withdrawal_method', 'message' => translate('No data found')]]], 404);
        }

        return response()->json([
            'view' => view('admin-views.withdraw-method.partials._method_info', compact('withdrawal_method'))->render(),
        ]);
    }

    public function update(WithdrawalMethodFormRequest $request): RedirectResponse
    {
        $method = $this->withdrawalMethodService->find($request['id']);

        if (! $method) {
            Toastr::error('Withdrawal method not found!');

            return back();
        }

        $this->withdrawalMethodService->updateFromForm($method, $request->all());

        Toastr::success('Withdrawal method update successfully');

        return redirect()->route('admin.transactions.withdraw-method.list');
    }

    public function status_update(Request $request): JsonResponse
    {
        $method = $this->withdrawalMethodService->find($request->id);

        // Guarded as of section 50.1: an unknown id used to answer 500. Same refusal shape as
        // getMethodInfo above, which is the only other JSON endpoint on this screen.
        if (! $method) {
            return response()->json(['errors' => [['code' => 'withdrawal_method', 'message' => translate('No data found')]]], 404);
        }

        $this->withdrawalMethodService->toggleActive($method);

        return response()->json(['success' => 1], 200);
    }

    /**
     * Make the clicked method the default.
     *
     * `success: 0` means it already was and nothing changed — the same flag the screen has always
     * received for that case. What changed in section 50.1 is what happens to the *other* rows.
     */
    public function default_status_update(Request $request): JsonResponse
    {
        $method = $this->withdrawalMethodService->find($request->id);

        if (! $method) {
            return response()->json(['errors' => [['code' => 'withdrawal_method', 'message' => translate('No data found')]]], 404);
        }

        return response()->json([
            'success' => $this->withdrawalMethodService->makeDefault($method) ? 1 : 0,
        ], 200);
    }

    public function delete(mixed $id): RedirectResponse
    {
        $this->withdrawalMethodService->delete($id);

        Toastr::success('Disbursement method removed successfully!');

        return back();
    }
}
