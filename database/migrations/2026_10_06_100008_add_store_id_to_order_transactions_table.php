<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The store wallet view and per-store earnings read this (plan §2.4, decision #18). Until now a
 * transaction knew only its vendor, and OrderTransaction::store() joined on vendor_id — with two
 * stores it returned whichever came first. Backfilled from orders by the data migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_transactions') && ! Schema::hasColumn('order_transactions', 'store_id')) {
            Schema::table('order_transactions', function (Blueprint $table) {
                $table->unsignedBigInteger('store_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_transactions') && Schema::hasColumn('order_transactions', 'store_id')) {
            Schema::table('order_transactions', function (Blueprint $table) {
                $table->dropColumn('store_id');
            });
        }
    }
};
