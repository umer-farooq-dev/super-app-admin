<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `zone_id` was added to 2026_10_18_100000_make_drivers_vendor_wide after its first version had
 * already run on some databases, so those never got the column. This adds it where it is missing
 * and fills it from the driver's provider, the same backfill the original does.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vehicle_drivers') || Schema::hasColumn('vehicle_drivers', 'zone_id')) {
            return;
        }

        Schema::table('vehicle_drivers', function (Blueprint $table) {
            $table->unsignedBigInteger('zone_id')->nullable()->index()->after('vendor_id');
        });

        DB::table('vehicle_drivers')
            ->join('stores', 'stores.id', '=', 'vehicle_drivers.provider_id')
            ->whereNull('vehicle_drivers.zone_id')
            ->update(['vehicle_drivers.zone_id' => DB::raw('stores.zone_id')]);
    }

    public function down(): void
    {
        // The column belongs to 2026_10_18_100000_make_drivers_vendor_wide, whose down() drops it.
    }
};
