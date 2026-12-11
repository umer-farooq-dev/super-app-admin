<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Widens the trip-type enums to the new types and adds the flow, duration and return time.
 *
 * `distance_wise` stays in the enum for good: trips booked before this release keep it, and only
 * new bookings are refused it. `driven_by` defaults to `driver`, which is how every existing row is
 * backfilled — all trips before this release were driver-driven — without a data script.
 *
 * down() refuses once a new type is in use: narrowing the enum would silently blank those rows.
 */
return new class extends Migration
{
    private const TYPES = "'hourly','distance_wise','day_wise','monthly','one_way','round_way'";

    private const LEGACY_TYPES = "'hourly','distance_wise','day_wise'";

    private const ENUM_COLUMNS = [
        'rental_cart_user_data' => 'rental_type',
        'trips' => 'trip_type',
        'trip_details' => 'rental_type',
    ];

    private const FLOW_TABLES = ['rental_cart_user_data', 'trips', 'trip_details', 'trip_transactions'];

    private const MEASURE_TABLES = ['rental_cart_user_data', 'trips', 'trip_details'];

    public function up(): void
    {
        foreach (self::ENUM_COLUMNS as $table => $column) {
            DB::statement("ALTER TABLE {$table} MODIFY {$column} ENUM(".self::TYPES.") DEFAULT 'hourly'");
        }

        foreach (self::FLOW_TABLES as $table) {
            if (Schema::hasColumn($table, 'driven_by')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->enum('driven_by', ['driver', 'self'])->default('driver');
            });
        }

        foreach (self::MEASURE_TABLES as $table) {
            if (Schema::hasColumn($table, 'duration')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                // The length in the trip type's own unit: hours (3.5 allowed), days or months.
                // Null on legacy rows, which carry their length in `estimated_hours` instead.
                $blueprint->decimal('duration', 10, 2)->nullable();
                $blueprint->dateTime('return_at')->nullable();
            });
        }

        if (! Schema::hasColumn('trips', 'stay_days')) {
            Schema::table('trips', function (Blueprint $blueprint) {
                $blueprint->unsignedInteger('stay_days')->default(0);
            });
            Schema::table('trip_details', function (Blueprint $blueprint) {
                $blueprint->unsignedInteger('stay_days')->default(0);
                $blueprint->double('stay_charge', 23, 8)->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach (self::ENUM_COLUMNS as $table => $column) {
            $inUse = DB::table($table)->whereIn($column, ['monthly', 'one_way', 'round_way'])->exists();
            if ($inUse) {
                throw new RuntimeException("{$table}.{$column} holds trip types this rollback would erase; refusing to narrow the enum.");
            }
        }

        foreach (self::ENUM_COLUMNS as $table => $column) {
            DB::statement("ALTER TABLE {$table} MODIFY {$column} ENUM(".self::LEGACY_TYPES.") DEFAULT 'hourly'");
        }

        Schema::table('trip_details', fn (Blueprint $blueprint) => $blueprint->dropColumn(['stay_days', 'stay_charge']));
        Schema::table('trips', fn (Blueprint $blueprint) => $blueprint->dropColumn('stay_days'));

        foreach (self::MEASURE_TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn(['duration', 'return_at']));
        }

        foreach (self::FLOW_TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('driven_by'));
        }
    }
};
