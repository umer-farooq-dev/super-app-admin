<?php

namespace App\Http\Controllers\Vendor\Business;

use App\Services\System\BusinessSettingService;
use App\Http\Controllers\BaseController;
use App\Models\Store;
use App\Models\StoreNotificationSetting;
use App\Models\VendorNotificationSetting;
use App\Services\Vendor\VendorSettingsService;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Http\Requests\Panel\Vendor\Business\ScheduleSlotRequest;

/**
 * Business Setting and Notification Setup at the Business level: the vendor-level values every
 * store follows (multi-store plan, decisions #21, #23, #24), edited where they live.
 */
class SettingController extends BaseController
{
    private const CHANNELS = ['mail_status', 'sms_status', 'push_notification_status'];

    public function __construct(private readonly VendorSettingsService $settings,
        protected BusinessSettingService $businessSettingService,
    ) {}

    public function index(?Request $request): View
    {
        $vendor = StoreContext::vendor();

        return view('vendor-views.business.settings.index', [
            'config' => $this->settings->configFor($vendor),
            'slots' => $this->settings->slotsFor($vendor),
            'showHours' => $this->settings->usesCommonHours($vendor),
            'builderAvailable' => addon_published_status('Builder') && $this->businessSettingService->value('admin_website_builder_status') == 1,
        ]);
    }

    public function websiteBuilder(Request $request): RedirectResponse
    {
        $this->settings->updateSwitches(StoreContext::vendor(), ['website_builder_status' => $request->boolean('website_builder_status')]);
        Toastr::success(translate('messages.Applied to all your stores'));

        return back();
    }

    public function hoursMode(Request $request): RedirectResponse
    {
        $this->settings->setStoreSpecificHours(StoreContext::vendor(), $request->boolean('store_specific_hours'));
        Toastr::success(translate('messages.Opening hours updated'));

        return back();
    }

    public function addSlot(ScheduleSlotRequest $request): JsonResponse
    {
        $vendor = StoreContext::vendor();
        if ($error = $this->settings->addSlot($vendor, (int) $request['day'], $request['start_time'], $request['end_time'])) {
            return response()->json(['errors' => [['code' => 'time', 'message' => $error]]]);
        }

        return response()->json(['view' => $this->scheduleHtml()]);
    }

    public function removeSlot(int $slot): JsonResponse
    {
        abort_unless($this->settings->removeSlot(StoreContext::vendor(), $slot), 404);

        return response()->json(['view' => $this->scheduleHtml()]);
    }

    /** The shared topics once ('general'), then one list per kind of store the vendor runs. */
    public function notifications(): View
    {
        return view('vendor-views.business.settings.notifications', [
            'groups' => $this->settings->notificationList(StoreContext::vendor()),
            'labels' => [
                'general' => translate('Account, wallet and subscription'),
                'all' => translate('Stores'),
                'rental' => translate('Rental'),
                'service' => translate('Service'),
            ],
        ]);
    }

    public function toggleNotification(string $type, string $key, string $channel): RedirectResponse
    {
        abort_unless($this->settings->toggleNotification(StoreContext::vendor(), $type, $key, $channel), 404);
        Toastr::success(translate('messages.Notification settings updated'));

        return back();
    }

    private function notificationType(?string $moduleType): string
    {
        return in_array($moduleType, ['rental', 'service'], true) ? $moduleType : 'all';
    }

    private function scheduleHtml(): string
    {
        return view('admin-views.vendor-management.partials._schedule', [
            'slots' => $this->settings->slotsFor(StoreContext::vendor()),
            'removeRoute' => 'vendor.business.settings.remove-slot',
            'addable' => true,
        ])->render();
    }
}
