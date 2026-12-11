<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Set when admin turns a vehicle off, so the vendor can't switch it back on. Customer queries keep
 * reading `status` (a suspended vehicle is also status 0).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('vehicles', 'admin_suspended')) {
            Schema::table('vehicles', function (Blueprint $table) {
                $table->tinyInteger('admin_suspended')->default(0)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicles', 'admin_suspended')) {
            Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('admin_suspended'));
        }
    }
};
