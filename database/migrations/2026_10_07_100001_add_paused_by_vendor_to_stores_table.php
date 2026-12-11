<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Switching a vendor off hides every store they own (multi-store plan, decision #8). Customer
 * queries filter on stores.status in many places, so the switch sets each live store's status
 * to 0 rather than relying on one scope. This flag remembers which stores the switch turned off,
 * so switching the vendor back on restores exactly those — not ones the admin had turned off
 * on their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stores') && ! Schema::hasColumn('stores', 'paused_by_vendor')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->boolean('paused_by_vendor')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stores') && Schema::hasColumn('stores', 'paused_by_vendor')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('paused_by_vendor');
            });
        }
    }
};
