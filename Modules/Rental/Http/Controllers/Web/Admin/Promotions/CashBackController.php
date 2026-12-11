<?php

namespace Modules\Rental\Http\Controllers\Web\Admin\Promotions;

use App\Services\Marketing\CashBackService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The admin rental cashback screen.
 *
 * `cash_backs` is one table the core modules, Rental and Service share, told apart by `is_rental`
 * and `is_service`, so this screen and `Service/.../Admin/Promotions/CashBackController` are the
 * same screen in two module skins: both run on `CashBackService`'s `panel*` half, which takes the
 * module as a scope. The two places they genuinely differ are at the call sites here -- what an
 * absent customer list means, and where a successful update goes.
 *
 * Every read is scoped (doc section 87, defect D-43): `edit`, `update`, `status` and `destroy` used
 * to take the id straight from the URL, so a core or service cashback could be opened here,
 * rewritten -- the update stamps `is_rental = true` -- switched off, or deleted.
 */
class CashBackController extends Controller
{
    private const SCOPE = CashBackService::PANEL_RENTAL;

    public function __construct(private readonly CashBackService $cashBacks)
    {
    }

    public function list(Request $request): View|Factory|Application
    {
        return view('rental::admin.cashback.list', $this->cashBacks->panelScreen(self::SCOPE, $request));
    }

    public function store(Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->cashBacks->panelRules();
        $request->validate($rules, $messages);

        if ($this->cashBacks->panelExceedsPercentage($request)) {
            Toastr::error(translate('Maximum cashback').': 100%');

            return back();
        }

        try {
            $this->cashBacks->panelSave(null, $this->columns($request), $request);
        } catch (\Exception) {
            Toastr::error(translate('messages.Cashback not created successfully'));

            return back();
        }

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(string $id): View|Factory|Application|RedirectResponse
    {
        return view('rental::admin.cashback.edit', $this->cashBacks->panelEditScreen(self::SCOPE, $id));
    }

    /** Unlike the service twin, a saved cashback comes **back** to the form rather than the list. */
    public function update(Request $request, $id): RedirectResponse
    {
        [$rules, $messages] = $this->cashBacks->panelRules();
        $request->validate($rules, $messages);

        if ($this->cashBacks->panelExceedsPercentage($request)) {
            Toastr::error(translate('Maximum cashback').': 100%');

            return back();
        }

        $cashback = $this->cashBacks->panelFindOrFail(self::SCOPE, $id);

        try {
            $this->cashBacks->panelSave($cashback, $this->columns($request), $request);
        } catch (\Exception) {
            Toastr::error(translate('messages.Cashback not updated successfully'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function status(Request $request, $id): RedirectResponse
    {
        $cashback = $this->cashBacks->panelFind(self::SCOPE, $id);

        if (! $cashback) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $this->cashBacks->panelToggleStatus($cashback);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Request $request, $id): RedirectResponse
    {
        $cashback = $this->cashBacks->panelFind(self::SCOPE, $id);

        if (! $cashback) {
            Toastr::error(translate('messages.Failed to delete cashback'));

            return back();
        }

        $this->cashBacks->panelDelete($cashback);
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    /**
     * The columns to write. With no customers picked this screen stores `json_encode(null)`, where
     * the service twin stores `["all"]`; both are preserved as they were.
     */
    private function columns(Request $request): array
    {
        return $this->cashBacks->panelColumns(self::SCOPE, $request, $request->customer_id);
    }
}
