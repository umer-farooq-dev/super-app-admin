<?php

namespace App\Services\System;

use App\Models\NotificationSetting;
use App\Support\Notification\NotificationGate;
use App\Services\BaseService;

class NotificationSettingService extends BaseService
{
    /**
     * The admin's per-channel statuses for one actor, keyed by alert key.
     *
     * The vendor's notification screen greys out a channel the admin has switched off globally, so
     * it needs the admin rows beside the store's own.
     */
    public function statusesForActor(string $type): mixed
    {
        return NotificationSetting::where('type', $type)
            ->select(['key', 'mail_status', 'push_notification_status', 'sms_status'])
            ->get()
            ->keyBy('key');
    }

    public function updatePushStatus(mixed $key, mixed $type, mixed $status): void
    {
        $this->settingQuery($key, $type)->update([
            'push_notification_status' => $status,
        ]);
    }
    public function deleteByKeyAndType(mixed $key, mixed $type): void
    {
        $this->settingQuery($key, $type)->delete();
    }
    public function missingForModule(mixed $key, mixed $type, mixed $moduleType): bool
    {
        return $this->settingQuery($key, $type)->where('module_type', $moduleType)->doesntExist();
    }
    public function findOrNewForModule(mixed $key, mixed $type, mixed $moduleType): NotificationSetting
    {
        return NotificationSetting::firstOrNew(['key' => $key, 'type' => $type, 'module_type' => $moduleType]);
    }
    private function settingQuery(mixed $key, mixed $type): mixed
    {
        return NotificationSetting::where('key', $key)->where('type', $type);
    }

    public function upsertAdminSetupData(array $data): bool
    {
        NotificationSetting::upsert($data, ['type', 'key', 'module_type'], ['title', 'sub_title']);
        NotificationGate::flush();

        return true;
    }

    public function panelIsEmpty(): bool
    {
        return NotificationSetting::count() == 0;
    }

    /**
     * The notification matrix for one module, for one audience. `admin` is the default: the
     * screen opens on it when no type is given.
     */
    public function panelMatrixQuery(mixed $moduleType, ?string $userType): mixed
    {
        return NotificationSetting::where('module_type', $moduleType)
            ->when($userType === null || $userType === 'admin', fn ($query) => $query->where('type', 'admin'))
            ->when($userType === 'store', fn ($query) => $query->where('type', 'store'))
            ->when($userType === 'provider', fn ($query) => $query->where('type', 'provider'));
    }

    public function panelFindForToggle(string $userType, string $key): ?NotificationSetting
    {
        return NotificationSetting::where('type', $userType)->where('key', $key)->first();
    }
}
