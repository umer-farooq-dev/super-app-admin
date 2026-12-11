<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UNIQUE_KEYS = [
        'store_notification_settings' => ['store_notification_settings_store_key_module_unique', ['store_id', 'key', 'module_type']],
        'notification_settings' => ['notification_settings_type_key_module_unique', ['type', 'key', 'module_type']],
    ];

    public function up(): void
    {
        foreach (self::UNIQUE_KEYS as $table => [$index, $columns]) {
            if (! Schema::hasTable($table) || Schema::hasIndex($table, $index)) {
                continue;
            }

            $duplicateIds = DB::table($table.' as duplicate')
                ->join($table.' as original', function ($join) use ($columns) {
                    foreach ($columns as $column) {
                        $join->on('original.'.$column, '=', 'duplicate.'.$column);
                    }

                    $join->on('original.id', '<', 'duplicate.id');
                })
                ->distinct()
                ->pluck('duplicate.id');

            foreach ($duplicateIds->chunk(1000) as $chunk) {
                DB::table($table)->whereIn('id', $chunk->all())->delete();
            }

            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->unique($columns, $index));
        }
    }

    public function down(): void
    {
        foreach (self::UNIQUE_KEYS as $table => [$index]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $index)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropUnique($index));
            }
        }
    }
};
