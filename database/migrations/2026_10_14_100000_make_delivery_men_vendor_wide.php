<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A store's delivery men become the VENDOR's, assigned to one or more of that vendor's stores
 * (plan decision #33 / F1–F5), the same shape employees took in #25.
 *
 * `vendor_deliveryman_stores` is the assignment. `delivery_men.store_id` stays as history and the
 * data migration fills the pivot and `vendor_id` from it.
 *
 * Only the vendor's own couriers move. A `zone_wise` row is the PLATFORM's — the admin hires it
 * and any store in the zone may use it — so it keeps a null `vendor_id` and gets no pivot row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('delivery_men')) {
            return;
        }

        if (! Schema::hasColumn('delivery_men', 'vendor_id')) {
            Schema::table('delivery_men', function (Blueprint $table) {
                $table->unsignedBigInteger('vendor_id')->nullable()->index()->after('store_id');
            });
        }

        if (! Schema::hasTable('vendor_deliveryman_stores')) {
            Schema::create('vendor_deliveryman_stores', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('delivery_man_id');
                $table->unsignedBigInteger('store_id')->index();
                $table->timestamps();

                $table->unique(['delivery_man_id', 'store_id']);
            });
        }

        $this->backfill();
    }

    /**
     * Every store-owned courier takes its store's vendor, that one store in the pivot, and the
     * store's zone where it had none — F1 reads the zone to decide which stores may be ticked,
     * and a row with no zone could never be assigned anywhere.
     */
    private function backfill(): void
    {
        $rows = DB::table('delivery_men')
            ->join('stores', 'stores.id', '=', 'delivery_men.store_id')
            ->whereNotNull('delivery_men.store_id')
            ->where('delivery_men.type', '!=', 'zone_wise')
            ->select([
                'delivery_men.id',
                'delivery_men.zone_id',
                'stores.id as store_id',
                'stores.vendor_id',
                'stores.zone_id as store_zone_id',
            ])
            ->get();

        $now = now();

        foreach ($rows as $row) {
            DB::table('delivery_men')->where('id', $row->id)->update([
                'vendor_id' => $row->vendor_id,
                'zone_id' => $row->zone_id ?: $row->store_zone_id,
            ]);

            DB::table('vendor_deliveryman_stores')->updateOrInsert(
                ['delivery_man_id' => $row->id, 'store_id' => $row->store_id],
                ['created_at' => $now, 'updated_at' => $now]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_deliveryman_stores');

        if (Schema::hasTable('delivery_men') && Schema::hasColumn('delivery_men', 'vendor_id')) {
            Schema::table('delivery_men', function (Blueprint $table) {
                $table->dropColumn('vendor_id');
            });
        }

        // `store_id` and `zone_id` are left as they are: both were already nullable, and the
        // zone filled in above is correct whichever way this runs.
    }
};
