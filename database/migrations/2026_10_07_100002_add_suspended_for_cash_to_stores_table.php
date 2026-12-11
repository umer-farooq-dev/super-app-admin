<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Over the cash-in-hand limit, every store of the vendor is suspended until the cash is paid
 * (multi-store plan, decision #19). Like paused_by_vendor, this flag remembers which stores the
 * limit turned off, so paying brings back exactly those — and switching the vendor back on does
 * not bring back a store the limit is still holding.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stores') && ! Schema::hasColumn('stores', 'suspended_for_cash')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->boolean('suspended_for_cash')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stores') && Schema::hasColumn('stores', 'suspended_for_cash')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('suspended_for_cash');
            });
        }
    }
};
