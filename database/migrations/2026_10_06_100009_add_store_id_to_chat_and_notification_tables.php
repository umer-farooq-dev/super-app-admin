<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer chat is per store and a vendor's notifications say which store they are about
 * (plan decisions #27, #33).
 *
 * user_infos gets one row per store (store_id set) plus one vendor-level row (store_id null) for
 * "Contact with Admin". Conversations already point at user_infos ids, so per-store identities
 * give per-store threads without touching the conversations table.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['user_infos', 'user_notifications'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'store_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('store_id')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['user_infos', 'user_notifications'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'store_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('store_id');
                });
            }
        }
    }
};
