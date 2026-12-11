<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'user_notifications_user_id_updated_at_index' => ['user_id', 'updated_at'],
        'user_notifications_vendor_id_updated_at_index' => ['vendor_id', 'updated_at'],
        'user_notifications_delivery_man_id_updated_at_index' => ['delivery_man_id', 'updated_at'],
        'user_notifications_serviceman_id_updated_at_index' => ['serviceman_id', 'updated_at'],
    ];

    private const SUPERSEDED = [
        'user_notifications_serviceman_id_index',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('user_notifications')) {
            return;
        }

        foreach (self::INDEXES as $name => $columns) {
            if (Schema::hasIndex('user_notifications', $name)) {
                continue;
            }

            if (! Schema::hasColumns('user_notifications', $columns)) {
                continue;
            }

            Schema::table('user_notifications', fn (Blueprint $table) => $table->index($columns, $name));
        }

        foreach (self::SUPERSEDED as $name) {
            if (Schema::hasIndex('user_notifications', $name)) {
                Schema::table('user_notifications', fn (Blueprint $table) => $table->dropIndex($name));
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_notifications')) {
            return;
        }

        if (Schema::hasColumn('user_notifications', 'serviceman_id')
            && ! Schema::hasIndex('user_notifications', 'user_notifications_serviceman_id_index')) {
            Schema::table('user_notifications', fn (Blueprint $table) => $table->index('serviceman_id', 'user_notifications_serviceman_id_index'));
        }

        foreach (array_keys(self::INDEXES) as $name) {
            if (Schema::hasIndex('user_notifications', $name)) {
                Schema::table('user_notifications', fn (Blueprint $table) => $table->dropIndex($name));
            }
        }
    }
};
