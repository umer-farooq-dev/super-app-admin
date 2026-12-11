<?php

use App\CentralLogics\Helpers;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Helpers::seedRideAdminNotificationSettings();
    }

    public function down(): void
    {
    }
};
