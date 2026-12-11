<?php

namespace App\Services\Store;

use App\CentralLogics\Helpers;
use App\Models\StoreNotificationSetting;
use App\Services\BaseService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\StoreNotificationSettings;
use Illuminate\Database\Eloquent\Collection;

/**
 * Owns `StoreNotificationSetting` — which alerts a store wants, by channel.
 *
 * Created because nothing owned this model: the vendor panel queried it directly in three places
 * and `StoreNotificationSettings::install()` (a support class, not a service) seeded it.
 */
class StoreNotificationSettingService extends BaseService
{
    /**
     * A store's rows, seeding the defaults the first time it opens the screen.
     *
     * The seeding is not a side effect worth avoiding: without it the page renders empty for a
     * store that has never saved notification preferences.
     */
    public function getForStore(mixed $storeId, string $moduleType): Collection
    {
        if (StoreNotificationSetting::where('store_id', $storeId)->count() === 0) {
            StoreNotificationSettings::install(storeId: $storeId, moduleType: $moduleType);
        }

        return StoreNotificationSetting::where('store_id', $storeId)
            ->where('module_type', $this->moduleTypeKey($moduleType))
            ->get();
    }

    /** One alert's row for a store, or null when the store has none for that key. */
    public function findForStore(mixed $storeId, string $moduleType, mixed $key): ?StoreNotificationSetting
    {
        return StoreNotificationSetting::where('store_id', $storeId)
            ->where('module_type', $this->moduleTypeKey($moduleType))
            ->where('key', $key)
            ->first();
    }

    /**
     * Flip one channel for one alert. Returns false when the store has no row for that key.
     *
     * `$channel` is the label the route passes — `Mail`, `push_notification` or `SMS`.
     */
    public function toggleChannel(mixed $storeId, string $moduleType, mixed $key, string $channel): bool
    {
        $setting = StoreNotificationSetting::where('store_id', $storeId)
            ->where('module_type', $this->moduleTypeKey($moduleType))
            ->where('key', $key)
            ->first();

        if (! $setting) {
            return false;
        }

        $column = match ($channel) {
            'Mail' => 'mail_status',
            'push_notification' => 'push_notification_status',
            'SMS' => 'sms_status',
            default => null,
        };

        if ($column !== null) {
            $setting->{$column} = $setting->{$column} === 'active' ? 'inactive' : 'active';
        }

        // Saved even when the channel is unrecognised, because the old code did: the three ifs did
        // not cover every value and `$data?->save()` ran regardless.
        $setting->save();
        NotificationGate::forgetStore($setting->store_id);

        return true;
    }

    /** Rental and service providers keep their own rows; everything else shares `all`. */
    public function moduleTypeKey(?string $moduleType = null): string
    {
        $moduleType ??= Helpers::get_store_data()->module->module_type;

        return match ($moduleType) {
            'rental' => 'rental',
            'service' => 'service',
            default => 'all',
        };
    }
}
