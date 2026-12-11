<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Modules\Rental\Http\Requests\Admin\TripCancelReasonRequest;
use Modules\Rental\Services\Trip\TripCancelReasonService;

/**
 * Trip cancellation reasons, managed on the Rental Booking Setup tab of Business Settings — the
 * same add form, list and edit drawer as the Order tab's cancellation messages.
 */
class TripCancelReasonController extends Controller
{
    private const SECTION = 'trip_cancellation_section';

    public function __construct(
        private readonly TripCancelReasonService $reasons
    ) {}

    public function edit(int $id): JsonResponse
    {
        $reason = $this->reasons->findForEdit($id);

        return response()->json(['view' => view('rental::admin.business-settings.partials._trip-cancel-reason-edit', compact('reason'))->render()]);
    }

    public function store(TripCancelReasonRequest $request): RedirectResponse
    {
        $this->reasons->save(null, $request->reasonData(), $request->translationInput());
        Toastr::success(translate('Added successfully'));

        return back()->withFragment(self::SECTION);
    }

    public function update(TripCancelReasonRequest $request, int $id): RedirectResponse
    {
        $this->reasons->save($this->reasons->findForEdit($id), $request->reasonData(), $request->translationInput());
        Toastr::success(translate('Updated successfully'));

        return back()->withFragment(self::SECTION);
    }

    public function status(int $id, int $status): RedirectResponse
    {
        $this->reasons->setStatus($id, (bool) $status);
        Toastr::success(translate('messages.Status updated'));

        return back()->withFragment(self::SECTION);
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->reasons->delete($id);
        Toastr::success(translate('Deleted successfully'));

        return back()->withFragment(self::SECTION);
    }
}
