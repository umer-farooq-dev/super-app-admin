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

        self::seedPrescriptionNotificationSettings();
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_settings')) {
            return;
        }

        DB::table('notification_settings')->whereIn('key', ['store_prescription_request', 'customer_prescription_offer'])->delete();

        if (Schema::hasTable('store_notification_settings')) {
            DB::table('store_notification_settings')->where('key', 'store_prescription_request')->delete();
        }
    }
};
