<?php

namespace App\Http\Controllers\Admin\Notification;

use App\Contracts\Repositories\NotificationRepositoryInterface;
use App\Contracts\Repositories\ZoneRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Notification;
use App\Enums\ViewPaths\Admin\Notification as NotificationViewPath;
use App\Exports\PushNotificationExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\NotificationAddRequest;
use App\Http\Requests\Admin\NotificationUpdateRequest;
use App\Services\System\NotificationService;
use Throwable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Jobs\Notification\SendPushNotification;

class NotificationController extends BaseController
{
    public function __construct(
        protected NotificationRepositoryInterface $notificationRepo,
        protected NotificationService $notificationService,
        protected ZoneRepositoryInterface $zoneRepo
    )
    {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|null
    {
        return $this->getAddView($request);
    }

    private function getAddView($request): View
    {
        $target = $request->input('target');

        $moduleTargets = config('module.current_module_type') === 'ride-share'
            ? ['tergat' => ['customer', 'rider']]
            : [];

        $notifications = $this->notificationRepo->getListWhere(
            searchValue: $request['search'],
            filters: $target && $target != 'all' ? ['tergat' => $target] : [],
            relations: ['storage', 'zone'],
            dataLimit: config('default_pagination'),
            whereInFilters: $target && $target != 'all' ? [] : $moduleTargets,
        );
        $zones = $this->zoneRepo->getList();
        return view(NotificationViewPath::INDEX[VIEW], compact('notifications','zones','target'));
    }

    public function add(NotificationAddRequest $request): JsonResponse
    {
        $notification = $this->notificationRepo->add(data: $this->notificationService->getAddData($request->all()));
        $topic = $this->notificationService->getTopic($request->all());
        $notification->image = $notification->image ? $notification->image_full_url : '';

        try {
            SendPushNotification::toTopic(data: $notification->only(['title', 'description', 'image', 'zone_id']), topic: $topic, type: 'push_notification', context: ['occurrence' => $notification->id]);
        } catch (Throwable) {
            Toastr::warning(translate('messages.Push notification failed'));
        }

        return response()->json();
    }

    public function getUpdateView(string|int $id): RedirectResponse
    {
        return redirect()->route('admin.notification.add-new');
    }

    public function update(NotificationUpdateRequest $request, $id): RedirectResponse
    {
        $notification = $this->notificationRepo->getFirstWhere(params: ['id' => $id]);

        if (! $notification) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $notification = $this->notificationRepo->update(id: $id ,data: $this->notificationService->getUpdateData($request->all(),notification: $notification));

        $topic = $this->notificationService->getTopic($request->all());
        $notification = $this->notificationRepo->getFirstWhere(params: ['id' => $id]);

        if (! $notification) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $notification->image = $notification->image ? $notification->image_full_url : '';

        try {
            SendPushNotification::toTopic(data: $notification->only(['title', 'description', 'image', 'zone_id']), topic: $topic, type: 'push_notification', context: ['occurrence' => $notification->id]);
        } catch (Throwable) {
            Toastr::warning(translate('messages.Push notification failed'));
        }

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    public function updateStatus(int|string $id, string $status): RedirectResponse
    {
        if (! in_array($status, ['0', '1'], true)) {
            Toastr::error(translate('Invalid status'));

            return back();
        }

        if (! $this->notificationRepo->getFirstWhere(params: ['id' => $id])) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $this->notificationRepo->update(id: $id, data: ['status' => $status]);
        Toastr::success(translate('messages.Notification status updated'));
        return back();
    }

    public function delete(Request $request): RedirectResponse
    {
        if (! $this->notificationRepo->getFirstWhere(params: ['id' => $request['id']])) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $this->notificationRepo->delete(id: $request['id']);
        Toastr::success(translate('Deleted successfully'));
        return back();
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $notifications = $this->notificationRepo->getExportList($request);
        $data=[
            'data' =>$notifications,
            'search' =>$request['search'] ?? null
        ];
        if($request['type'] == 'csv'){
            return Excel::download(new PushNotificationExport($data), Notification::EXPORT_CSV);
        }
        return Excel::download(new PushNotificationExport($data), Notification::EXPORT_XLSX);
    }
}
