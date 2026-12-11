<?php

namespace App\Http\Controllers\Api\V1\Vendor\Business;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Business\AddScheduleRequest;
use App\Services\Vendor\VendorSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\System\BusinessSettingService;

/**
 * Business Config in the vendor app (multi-store plan, Phase 7): the settings every store follows
 * — website builder, common opening hours with the store-specific switch, notifications
 * (decisions #21, #23, #24). The same service as the web panel's Business Setting.
 */
class ConfigController extends BaseApiController
{
    public function __construct(private readonly VendorSettingsService $settings) {}

    public function show(Request $request): JsonResponse
    {
        $vendor = $request->input('vendor');
        $config = $this->settings->configFor($vendor);

        return $this->responseFormatter(config('response.default_200'), [
            'website_builder_available' => addon_published_status('Builder') && app(BusinessSettingService::class)->value('admin_website_builder_status') == 1,
            'website_builder_status' => (bool) $config->website_builder_status,
            'store_specific_hours' => (bool) $config->store_specific_hours,
            // False for a vendor with only online shops (always open): hide the Opening hours section.
            'show_opening_hours' => $this->settings->usesCommonHours($vendor),
            'schedules' => $this->settings->vendorSchedulesFor($vendor->id),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $vendor = $request->input('vendor');

        if ($request->has('website_builder_status')) {
            $this->settings->updateSwitches($vendor, ['website_builder_status' => $request->boolean('website_builder_status')]);
        }

        if ($request->has('store_specific_hours')) {
            $this->settings->setStoreSpecificHours($vendor, $request->boolean('store_specific_hours'));
        }

        return $this->show($request);
    }

    public function addSchedule(AddScheduleRequest $request): JsonResponse
    {
        if ($error = $this->settings->addSlot($request->input('vendor'), (int) $request->input('day'), $request->input('opening_time'), $request->input('closing_time'))) {
            return $this->errorResponse(config('response.bad_request_400'), $error, 'time');
        }

        return $this->show($request);
    }

    public function removeSchedule(Request $request): JsonResponse
    {
        if (! $this->settings->removeSlot($request->input('vendor'), (int) $request->input('schedule_id'))) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'schedule_id');
        }

        return $this->show($request);
    }

    public function notifications(Request $request): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'groups' => $this->settings->notificationList($request->input('vendor'))
                ->map(fn ($rows) => $rows->map->only(['key', 'title', 'sub_title', 'push_notification_status', 'mail_status', 'sms_status'])->values())
                ->all(),
        ]);
    }

    /** type (all | rental | service), key, channel (push_notification_status | mail_status | sms_status). */
    public function toggleNotification(Request $request): JsonResponse
    {
        if (! $this->settings->toggleNotification($request->input('vendor'), (string) $request->input('type'), (string) $request->input('key'), (string) $request->input('channel'))) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'key');
        }

        return $this->notifications($request);
    }
}
