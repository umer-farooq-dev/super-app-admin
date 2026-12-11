<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per vehicle × flow × trip type.
 *
 * The flow split (driver-driven / self-driven) multiplied the number of prices a vehicle carries
 * from three to eight, plus a stay charge, so they moved out of `vehicles` into rows. The unique
 * key is what makes the backfill and every save an upsert; the second index serves search, which
 * filters on flow + type + enabled and sorts by price.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vehicle_prices')) {
            return;
        }

        Schema::create('vehicle_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id');
            $table->enum('driven_by', ['driver', 'self']);
            $table->enum('trip_type', ['hourly', 'day_wise', 'monthly', 'one_way', 'round_way']);
            $table->decimal('price', 23, 8)->default(0);
            $table->boolean('status')->default(0);
            $table->timestamps();

            $table->unique(['vehicle_id', 'driven_by', 'trip_type'], 'vehicle_prices_vehicle_flow_type_unique');
            $table->index(['driven_by', 'trip_type', 'status', 'price'], 'vehicle_prices_search_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_prices');
    }
};
