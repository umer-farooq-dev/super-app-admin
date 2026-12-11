<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A provider's "Central Duration & Distance Control" (Figma 28792:15994): the shortest and longest
 * rental, in hours, and the shortest and longest trip distance it takes, for every vehicle.
 *
 * Set up only for now — booking does not check them yet — so every provider starts with it off.
 * Some installs name the table `storeConfigs` (see App\Models\StoreConfig), so resolve it.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'rental_trip_limits_status',
        'rental_min_duration_hours', 'rental_max_duration_hours',
        'rental_min_distance', 'rental_max_distance',
    ];

    public function up(): void
    {
        $table = $this->table();
        if (! $table || Schema::hasColumn($table, 'rental_trip_limits_status')) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->boolean('rental_trip_limits_status')->default(0);
            $blueprint->decimal('rental_min_duration_hours', 10, 2)->nullable();
            $blueprint->decimal('rental_max_duration_hours', 10, 2)->nullable();
            $blueprint->decimal('rental_min_distance', 12, 2)->nullable();
            $blueprint->decimal('rental_max_distance', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        $table = $this->table();
        if (! $table) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($table) {
            foreach (self::COLUMNS as $column) {
                if (Schema::hasColumn($table, $column)) {
                    $blueprint->dropColumn($column);
                }
            }
        });
    }

    private function table(): ?string
    {
        foreach (['storeConfigs', 'store_configs'] as $name) {
            if (Schema::hasTable($name)) {
                return $name;
            }
        }

        return null;
    }
};
