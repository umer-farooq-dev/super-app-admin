<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The admin order list pages one module's orders by `schedule_at DESC`. With no index on that
 * pair, MySQL scanned all 2.4M orders and sorted the module's ~780k to keep 25 (3.5s on the perf
 * dataset). Indexed, it reads the module's orders already in date order and stops after a page.
 *
 * Both columns are fixed-width (bigint, timestamp), so no prefix is needed. On a large orders
 * table the build takes a while -- the web updater's 180s limit applies (see
 * 2026_11_16_000001_add_missing_lookup_indexes); a run cut off part-way is safe to repeat.
 */
return new class extends Migration
{
    private const NAME = 'orders_module_schedule_index';

    private const COLUMNS = ['module_id', 'schedule_at'];

    public function up(): void
    {
        if (! Schema::hasTable('orders') || ! Schema::hasColumns('orders', self::COLUMNS)) {
            return;
        }

        if (Schema::hasIndex('orders', self::COLUMNS) || Schema::hasIndex('orders', self::NAME)) {
            return;
        }

        DB::statement('ALTER TABLE `orders` ADD INDEX `'.self::NAME.'` (`module_id`, `schedule_at`)');
    }

    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasIndex('orders', self::NAME)) {
            DB::statement('ALTER TABLE `orders` DROP INDEX `'.self::NAME.'`');
        }
    }
};
