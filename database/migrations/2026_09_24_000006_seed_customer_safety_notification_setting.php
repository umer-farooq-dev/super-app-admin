<?php

use App\Traits\Notification\NotificationDataSetUpTrait;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use NotificationDataSetUpTrait;

    public function up(): void
    {
        if (! Schema::hasTable('notification_settings')) {
            return;
        }

        self::seedRideAdminNotificationSettings();
    }

    public function down(): void
    {
    }
};
