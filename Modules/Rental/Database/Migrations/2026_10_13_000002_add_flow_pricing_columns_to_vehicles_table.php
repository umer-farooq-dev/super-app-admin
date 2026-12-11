<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-flow switches and discounts, the round-way stay charge and bag capacity.
 *
 * Every existing vehicle is driver-driven (`driver_driven_status` defaults to 1) and self-driven
 * starts off. The old `discount_type` / `discount_price` stay where they are for one release and
 * are copied into the driver pair by the backfill migration that follows.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'driver_driven_status', 'self_driven_status',
        'driver_discount_type', 'driver_discount', 'self_discount_type', 'self_discount',
        'round_way_stay_charge', 'bag_capacity',
    ];

    public function up(): void
    {
        if (Schema::hasColumn('vehicles', 'driver_driven_status')) {
            return;
        }

        Schema::table('vehicles', function (Blueprint $table) {
            $table->boolean('driver_driven_status')->default(1)->after('trip_distance');
            $table->boolean('self_driven_status')->default(0)->after('driver_driven_status');
            $table->string('driver_discount_type', 20)->default('percent')->after('discount_price');
            $table->decimal('driver_discount', 23, 8)->default(0)->after('driver_discount_type');
            $table->string('self_discount_type', 20)->default('percent')->after('driver_discount');
            $table->decimal('self_discount', 23, 8)->default(0)->after('self_discount_type');
            $table->decimal('round_way_stay_charge', 23, 8)->default(0)->after('self_discount');
            $table->unsignedSmallInteger('bag_capacity')->nullable()->after('seating_capacity');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                if (Schema::hasColumn('vehicles', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
