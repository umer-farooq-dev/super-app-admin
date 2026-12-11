<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('banners', 'time_period')) {
            return;
        }

        Schema::table('banners', function (Blueprint $table) {
            $table->string('time_period')->nullable()->after('type');
            $table->dateTime('start_date')->nullable()->after('time_period');
            $table->dateTime('end_date')->nullable()->after('start_date');
            $table->decimal('total_redirection', 10, 2)->default(0)->after('end_date');
            $table->unsignedBigInteger('zone_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('banners', 'time_period')) {
            return;
        }

        Schema::table('banners', function (Blueprint $table) {
            $table->dropColumn(['time_period', 'start_date', 'end_date', 'total_redirection']);
        });
    }
};
