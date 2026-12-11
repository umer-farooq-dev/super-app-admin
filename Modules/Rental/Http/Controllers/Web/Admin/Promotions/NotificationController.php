<?php

namespace Modules\Rental\Http\Controllers\Web\Admin\Promotions;

use App\Models\Notification;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\PushNotificationExport;
use Modules\Rental\Services\Promotion\NotificationService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * The admin rental push-notification screen.
 *
 * `NotificationService` holds the save, the send and the topic map (doc section 92), including why
 * it is kept apart from the core `App\Services\System\NotificationService`. A send that cannot be
 * mapped to a topic rolls the row back, which is why both write paths catch `Throwable` rather than
 * `Exception`.
 */
class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    public function list(Request $request): View
    {
        return view('rental::admin.push-notification.list', $this->notifications->adminScreen($request));
    }

    public function store(Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->notifications->adminRules();
        $request->validate($rules, $messages);

        try {
            $this->notifications->adminSave($request);
        } catch (Throwable) {
            Toastr::error(translate('messages.Failed to sent notification'));

            return back();
        }

        Toastr::success(translate('messages.Notification sent successfully'));

        return back();
    }

    public function edit(Notification $notification): View
    {
        return view('rental::admin.push-notification.edit', $this->notifications->adminEditScreen($notification));
    }

    public function update(Notification $notification, Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->notifications->adminRules();
        $request->validate($rules, $messages);

        try {
            $this->notifications->adminSave($request, $notification);
        } catch (Throwable) {
            Toastr::error(translate('messages.Failed to update notification'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return to_route('admin.rental.notification.list');
    }

    public function status(Notification $notification): RedirectResponse
    {
        $this->notifications->adminToggleStatus($notification);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Notification $notification): RedirectResponse
    {
        $this->notifications->adminDelete($notification);
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->notifications->adminExportRows($request),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new PushNotificationExport($data),
            $request['type'] == 'csv' ? 'Notifications.csv' : 'Notifications.xlsx');
    }
}
