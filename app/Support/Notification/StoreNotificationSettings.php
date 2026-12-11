<?php

namespace App\Support\Notification;

use App\Models\Store;
use App\Models\StoreNotificationSetting;
use App\Models\Vendor;
use App\Services\Vendor\VendorSettingsService;
use App\Traits\Notification\NotificationDataSetUpTrait;

class StoreNotificationSettings
{
    use NotificationDataSetUpTrait;

    private const UNIQUE_BY = ['store_id', 'key', 'module_type'];

    private const UPDATE_COLUMNS = ['title', 'sub_title'];

    public static function install(mixed $storeId, string $moduleType = 'core'): bool
    {
        $rows = match ($moduleType) {
            'rental' => self::getRentalStoreNotificationSetupData($storeId),
            'service' => self::getServiceStoreNotificationSetupData($storeId),
            default => self::getStoreNotificationSetupData($storeId),
        };

        $existing = StoreNotificationSetting::where('store_id', $storeId)->pluck('id')->all();
        StoreNotificationSetting::upsert($rows, self::UNIQUE_BY, self::UPDATE_COLUMNS);

        // Notification choices are the vendor's (multi-store plan, decision #23): a store's
        // freshly seeded defaults give way to them. Rows that were already there keep whatever
        // was chosen on them — a reinstall must not reset a choice.
        $seeded = StoreNotificationSetting::where('store_id', $storeId)->whereNotIn('id', $existing)->pluck('id')->all();
        $vendorId = Store::withoutGlobalScopes()->whereKey($storeId)->value('vendor_id');
        if ($seeded && $vendor = Vendor::find($vendorId)) {
            app(VendorSettingsService::class)->copyNotificationSettings($vendor, [$storeId], $seeded);
        }

        NotificationGate::forgetStore($storeId);

        return true;
    }
}
