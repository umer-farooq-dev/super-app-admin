<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A rental provider's drivers become the VENDOR's (plan decision #33, extended to drivers
 * 2026-10-18). A driver works in one zone and may drive for any of the vendor's rental providers
 * in it -- no per-provider assignment. `provider_id` stays as history; the backfill takes its
 * provider's vendor and zone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vehicle_drivers')) {
            return;
        }

        Schema::table('vehicle_drivers', function (Blueprint $table) {
            if (! Schema::hasColumn('vehicle_drivers', 'vendor_id')) {
                $table->unsignedBigInteger('vendor_id')->nullable()->index()->after('provider_id');
            }
            if (! Schema::hasColumn('vehicle_drivers', 'zone_id')) {
                $table->unsignedBigInteger('zone_id')->nullable()->index()->after('vendor_id');
            }
        });

        DB::table('vehicle_drivers')
            ->join('stores', 'stores.id', '=', 'vehicle_drivers.provider_id')
            ->update([
                'vehicle_drivers.vendor_id' => DB::raw('stores.vendor_id'),
                'vehicle_drivers.zone_id' => DB::raw('COALESCE(vehicle_drivers.zone_id, stores.zone_id)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('vehicle_drivers', function (Blueprint $table) {
            foreach (['zone_id', 'vendor_id'] as $column) {
                if (Schema::hasColumn('vehicle_drivers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
