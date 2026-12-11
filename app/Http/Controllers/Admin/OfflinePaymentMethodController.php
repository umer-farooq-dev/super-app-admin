<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OfflinePaymentMethodAddRequest;
use App\Http\Requests\Admin\OfflinePaymentMethodUpdateRequest;
use App\Services\Payment\OfflinePaymentMethodService;
use App\Services\System\BusinessSettingService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Offline payment methods in business settings (Phase 4 slice 7, doc section 46).
 *
 * The add and edit forms normalise field labels **differently** — see
 * `OfflinePaymentMethodService::addFieldsFromForm()` and `editFieldsFromForm()`. That is HEAD's
 * behaviour and it is preserved; §46.1 records why.
 */
class OfflinePaymentMethodController extends Controller
{
    public function __construct(
        protected OfflinePaymentMethodService $methodService,
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    public function index(Request $request): View
    {
        $status = $request->input('status');

        return view('admin-views.business-settings.offline-payment.index', [
            'methods' => $this->methodService->getAdminList(
                ['status' => $status, 'search' => $request->input('search')],
                ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)]
            ),
            'status' => $status,
            'status_counts' => $this->methodService->adminStatusCounts(),
            'offline_payment_enabled' => (bool) $this->businessSettingService->value('offline_payment_status'),
        ]);
    }

    public function create(): View
    {
        return view('admin-views.business-settings.offline-payment.new');
    }

    public function store(OfflinePaymentMethodAddRequest $request): RedirectResponse
    {
        $input = $request->all();

        $this->methodService->createFromForm(
            $input + $this->methodService->addFieldsFromForm($input)
        );

        Toastr::success(translate('Added successfully'));

        return to_route('admin.business-settings.offline');
    }

    public function edit(mixed $id): View|RedirectResponse
    {
        $data = $this->methodService->findByIdOnly($id);

        if (! $data) {
            Toastr::error(translate('No data found'));

            return to_route('admin.business-settings.offline');
        }

        return view('admin-views.business-settings.offline-payment.edit', compact('data'));
    }

    public function update(OfflinePaymentMethodUpdateRequest $request): RedirectResponse
    {
        $input = $request->all();

        $this->methodService->updateFromForm(
            $request->id,
            $input + $this->methodService->editFieldsFromForm($input)
        );

        Toastr::success(translate('Offline payment method update successfully'));

        return to_route('admin.business-settings.offline');
    }

    public function delete(Request $request): RedirectResponse
    {
        $this->methodService->delete($request->id);

        Toastr::success(translate('Offline payment method delete successfully'));

        return to_route('admin.business-settings.offline');
    }

    public function status(mixed $id): RedirectResponse
    {
        $data = $this->methodService->findByIdOnly($id);

        if (! $data) {
            Toastr::error(translate('Status update failed'));

            return to_route('admin.business-settings.offline');
        }

        $this->methodService->toggleStatus($data);

        Toastr::success(translate('Updated successfully'));

        return to_route('admin.business-settings.offline');
    }
}
