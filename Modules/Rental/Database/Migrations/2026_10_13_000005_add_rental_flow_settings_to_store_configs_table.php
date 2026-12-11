<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provider-level switches for the two rental flows, beside Service's booking settings on the same
 * table. The type lists are JSON and null means "every type of that flow" — a store that never
 * opened its settings, or has no store_configs row at all, behaves exactly as before.
 *
 * Some installs name the table `storeConfigs` (see App\Models\StoreConfig), so resolve it.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'rental_driver_driven_status', 'rental_driver_driven_types',
        'rental_self_driven_status', 'rental_self_driven_types',
    ];

    public function up(): void
    {
        $table = $this->table();
        if (! $table || Schema::hasColumn($table, 'rental_driver_driven_status')) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) {
            $blueprint->boolean('rental_driver_driven_status')->default(1);
            $blueprint->json('rental_driver_driven_types')->nullable();
            $blueprint->boolean('rental_self_driven_status')->default(0);
            $blueprint->json('rental_self_driven_types')->nullable();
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
