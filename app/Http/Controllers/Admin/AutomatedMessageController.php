<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AutomatedMessageAddRequest;
use App\Http\Requests\Admin\AutomatedMessageUpdateRequest;
use App\Services\Chat\AutomatedMessageService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The automated chat messages on the business-settings screen (Phase 4 slice 2, doc section 44).
 *
 * Stays on `Controller`: no listing — the settings page renders the messages itself and `edit`
 * answers a partial over ajax (D1).
 *
 * The add and edit forms do **not** validate alike, and that is HEAD's behaviour, not an oversight
 * here: see the two request classes' docblocks and section 44.2.
 */
class AutomatedMessageController extends Controller
{
    public function __construct(
        protected AutomatedMessageService $messageService,
    ) {
    }

    public function edit(mixed $id): JsonResponse
    {
        $message = $this->messageService->findWithTranslations($id);

        // Unlike the order-cancel-reason screen, this one refuses a missing row properly — the
        // legacy list dialect at 404, which its JS reads (§5 D2). Preserved.
        if (! $message) {
            return response()->json(['errors' => [['code' => 'message', 'message' => translate('No data found')]]], 404);
        }

        $language = getWebConfig('language');

        return response()->json([
            'view' => view(
                'admin-views.business-settings.settings.partials._automated_message_edit',
                compact('message', 'language')
            )->render(),
        ]);
    }

    public function store(AutomatedMessageAddRequest $request): RedirectResponse
    {
        // `all()`, not `validated()`: the service needs `lang`, which carries no rule of its own.
        $this->messageService->create($request->all());

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function update(AutomatedMessageUpdateRequest $request): RedirectResponse
    {
        $this->messageService->update(
            $this->messageService->find($request->message_id),
            $request->all()
        );

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function status(Request $request): RedirectResponse
    {
        $this->messageService->updateStatus(
            $this->messageService->find($request->id),
            $request->status
        );

        Toastr::success(translate('messages.Status updated'));

        return back();
    }

    public function destroy(mixed $automatedMessage): RedirectResponse
    {
        $this->messageService->delete($this->messageService->find($automatedMessage));

        Toastr::success(translate('Deleted successfully'));

        return back();
    }
}
