<?php

use App\Traits\Notification\NotificationDataSetUpTrait;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use NotificationDataSetUpTrait;

    public function up(): void
    {
        if (! Schema::hasTable('notification_settings')) {
            return;
        }

        self::seedPharmacyRestockNotificationSetting();
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_settings')) {
            return;
        }

        DB::table('notification_settings')->where('key', 'customer_pharmacy_restock')->delete();
    }
};
