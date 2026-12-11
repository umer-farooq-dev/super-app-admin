<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A provider's servicemen become the VENDOR's, assigned to one or more of that vendor's Service
 * stores (plan decision #33 / F5) — the shape delivery men took in the migration before this one
 * and employees took in #25.
 *
 * `vendor_serviceman_stores` is the assignment. `servicemen.provider_id` stays as history and the
 * data migration fills the pivot and `vendor_id` from it.
 *
 * Unlike delivery men there is no platform-owned counterpart here: every serviceman belongs to a
 * provider, so every row migrates.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('servicemen')) {
            return;
        }

        if (! Schema::hasColumn('servicemen', 'vendor_id')) {
            Schema::table('servicemen', function (Blueprint $table) {
                $table->unsignedBigInteger('vendor_id')->nullable()->index()->after('provider_id');
            });
        }

        if (! Schema::hasTable('vendor_serviceman_stores')) {
            Schema::create('vendor_serviceman_stores', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('serviceman_id');
                $table->unsignedBigInteger('store_id')->index();
                $table->timestamps();

                $table->unique(['serviceman_id', 'store_id']);
            });
        }

        $this->backfill();
    }

    /**
     * Each serviceman takes its provider's vendor, that one store in the pivot, and the store's
     * zone where it had none — the zone is what decides which stores may be ticked (F1).
     */
    private function backfill(): void
    {
        $rows = DB::table('servicemen')
            ->join('stores', 'stores.id', '=', 'servicemen.provider_id')
            ->whereNotNull('servicemen.provider_id')
            ->select([
                'servicemen.id',
                'servicemen.zone_id',
                'stores.id as store_id',
                'stores.vendor_id',
                'stores.zone_id as store_zone_id',
            ])
            ->get();

        $now = now();

        foreach ($rows as $row) {
            DB::table('servicemen')->where('id', $row->id)->update([
                'vendor_id' => $row->vendor_id,
                'zone_id' => $row->zone_id ?: $row->store_zone_id,
            ]);

            DB::table('vendor_serviceman_stores')->updateOrInsert(
                ['serviceman_id' => $row->id, 'store_id' => $row->store_id],
                ['created_at' => $now, 'updated_at' => $now]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_serviceman_stores');

        if (Schema::hasTable('servicemen') && Schema::hasColumn('servicemen', 'vendor_id')) {
            Schema::table('servicemen', function (Blueprint $table) {
                $table->dropColumn('vendor_id');
            });
        }
    }
};
