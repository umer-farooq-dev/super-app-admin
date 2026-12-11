<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for lookups that load testing against the multi-million-row perf database caught
 * scanning whole tables. `foreignId()` without `constrained()` creates no index, which is how
 * most of these columns ended up bare.
 *
 * varchar(255) columns are indexed by prefix, for the reason 2026_09_01_100001 gives: whole,
 * each costs 1022 bytes of key under utf8mb4, past the 767-byte limit InnoDB still enforces
 * under the COMPACT row format (MariaDB 10.1 and older, and hosts that set
 * innodb_default_row_format). The prefixes are lossless for every value in use: order_status and
 * order_type are under 32 characters, settings keys under 64, and data_settings.type under 32.
 *
 * Core tables only. The ride_requests indexes from the same load test live in the RideShare
 * module's own migration, for the reason 2026_09_01_100001 gives: a core migration guarded with
 * hasTable() is recorded as run while the module is off and never creates them once it is on.
 *
 * Every index is guarded against an equivalent index an install may already carry. Names are
 * unique to this migration, so down() only ever drops what up() could have created.
 *
 * The orders index can take minutes on a large table (2026_09_01_100001 measured ~5.5 min for
 * one over 2M rows), longer than the web updater's 180 s limit. A run cut off part-way is safe to
 * repeat: up() skips every index that already exists. Large installs should run
 * `php artisan migrate --force` from a shell before using the web updater.
 */
return new class extends Migration
{
    private const INDEXES = [
        'data_settings' => [
            'data_settings_key_type_index' => ['key(64)', 'type(32)'],
        ],
        'business_settings' => [
            'business_settings_key_index' => ['key(64)'],
        ],
        'admin_promotional_banners' => [
            'admin_promotional_banners_status_index' => ['status'],
        ],
        // Last on purpose: on millions of orders this can take minutes, so the cheap
        // indexes above are already in place if a run is cut off here.
        'orders' => [
            // The dispatch "ongoing" badge and counters: active statuses are a small slice of a table
            // that is almost entirely delivered history. No index is added for the "searching for a
            // deliveryman" badge: on 2.5M orders MySQL preferred an index merge over a dedicated
            // (module, deliveryman, type, status) index, and forcing it was slower.
            'orders_module_status_index' => ['module_id', 'order_status(32)'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $name => $columns) {
                $bare = array_map(fn (string $column) => preg_replace('/\(\d+\)$/', '', $column), $columns);

                if (! Schema::hasColumns($table, $bare) || Schema::hasIndex($table, $bare) || Schema::hasIndex($table, $name)) {
                    continue;
                }

                // Raw, not Blueprint::index(): the builder has no way to express a prefix
                // length. Both MySQL and MariaDB accept this form.
                DB::statement('ALTER TABLE `'.$table.'` ADD INDEX `'.$name.'` ('.$this->columnList($columns).')');
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (array_keys($indexes) as $name) {
                if (Schema::hasIndex($table, $name)) {
                    DB::statement('ALTER TABLE `'.$table.'` DROP INDEX `'.$name.'`');
                }
            }
        }
    }

    /** Column list for an ADD INDEX, where an entry may carry a prefix length as name(n). */
    private function columnList(array $columns): string
    {
        return implode(', ', array_map(function (string $column) {
            return preg_match('/^(\w+)\((\d+)\)$/', $column, $m)
                ? '`'.$m[1].'`('.$m[2].')'
                : '`'.$column.'`';
        }, $columns));
    }
};
