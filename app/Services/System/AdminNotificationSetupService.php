<?php

namespace App\Services\System;

use App\Traits\Notification\NotificationDataSetUpTrait;

/**
 * Puts the admin's notification switches in place: the default rows on first visit, the rows a module adds, and the
 * rows of the add-on modules (rental, service, ride share).
 *
 * The data and the seeding are the {@see NotificationDataSetUpTrait}, which `Helpers` and
 * `StoreNotificationSettings` also use; this class only gives the admin panel a home that is not `Helpers`.
 * The three `seed*AdminNotificationSettings()` methods come straight from the trait and are static.
 * Callers still on `Helpers`: the updater (`UpdateController`) for the two methods below, and a service and a ride share
 * migration for the seeds. The two methods below are the bodies of `Helpers::notificationDataSetup()` and
 * `Helpers::addNewAdminNotificationSetupDataSetup()` (doc section 126), moved verbatim.
 */
class AdminNotificationSetupService
{
    use NotificationDataSetUpTrait;

    public function installDefaults()
    {
        return app(NotificationSettingService::class)->upsertAdminSetupData(self::getAdminNotificationSetupData());
    }

    public function addNewDefaults()
    {
        self::addNewAdminNotificationSetupData();

        return true;
    }
}
