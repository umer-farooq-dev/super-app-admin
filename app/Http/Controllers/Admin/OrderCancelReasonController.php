<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderCancelReasonRequest;
use App\Services\Order\OrderCancelReasonService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The order-cancellation reasons on the business-settings screen (Phase 4 slice 1, doc section 44).
 *
 * Stays on `Controller`: there is no listing here — the reasons are rendered by the settings page
 * itself, and `edit` answers a partial over ajax (D1).
 *
 * Every action redirects back to the same fragment, which is how the settings page keeps its place.
 */
class OrderCancelReasonController extends Controller
{
    private const FRAGMENT = 'order_cancellation_section';

    public function __construct(
        protected OrderCancelReasonService $reasonService,
    ) {
    }

    public function edit(mixed $id): JsonResponse
    {
        $reason = $this->reasonService->findWithTranslations($id);

        // D-5: this used to hand a null straight to the partial, which dereferences it, so a
        // missing id answered 500. Same refusal as the sibling automated-message screen: the
        // legacy list dialect at 404, which the settings JS reads (section 5 D2).
        if (! $reason) {
            return response()->json(['errors' => [['code' => 'reason', 'message' => translate('No data found')]]], 404);
        }

        return response()->json([
            'view' => view(
                'admin-views.business-settings.settings.partials._order-cancel-reason-edit',
                compact('reason')
            )->render(),
        ]);
    }

    public function store(OrderCancelReasonRequest $request): RedirectResponse
    {
        // `all()`, not `validated()`: the service needs `lang`, which carries no rule of its own.
        $this->reasonService->create($request->all());

        Toastr::success(translate('Added successfully'));

        return $this->back();
    }

    public function update(OrderCancelReasonRequest $request): RedirectResponse
    {
        $this->reasonService->update(
            $this->reasonService->find($request->reason_id),
            $request->all()
        );

        Toastr::success(translate('Updated successfully'));

        return $this->back();
    }

    public function status(Request $request): RedirectResponse
    {
        $this->reasonService->updateStatus(
            $this->reasonService->find($request->id),
            $request->status
        );

        Toastr::success(translate('messages.Status updated'));

        return $this->back();
    }

    public function destroy(mixed $cancelReason): RedirectResponse
    {
        $this->reasonService->delete($this->reasonService->find($cancelReason));

        Toastr::success(translate('Deleted successfully'));

        return $this->back();
    }

    private function back(): RedirectResponse
    {
        return redirect()->back()->withFragment(self::FRAGMENT);
    }
}
