<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery men and servicemen stay the vendor's, but are no longer assigned to stores (decision
 * #33, revised 2026-10-18): one works for every eligible store of their vendor in their own zone,
 * decided when an order or booking is matched. The assignment pivots go.
 *
 * down() puts them back and refills each from the row's original store_id / provider_id.
 */
return new class extends Migration
{
    private const PIVOTS = [
        'vendor_deliveryman_stores' => ['delivery_man_id', 'delivery_men', 'store_id'],
        'vendor_serviceman_stores' => ['serviceman_id', 'servicemen', 'provider_id'],
    ];

    public function up(): void
    {
        foreach (array_keys(self::PIVOTS) as $pivot) {
            Schema::dropIfExists($pivot);
        }
    }

    public function down(): void
    {
        foreach (self::PIVOTS as $pivot => [$foreignKey, $table, $storeColumn]) {
            if (Schema::hasTable($pivot) || ! Schema::hasTable($table)) {
                continue;
            }

            Schema::create($pivot, function (Blueprint $blueprint) use ($foreignKey) {
                $blueprint->id();
                $blueprint->unsignedBigInteger($foreignKey);
                $blueprint->unsignedBigInteger('store_id')->index();
                $blueprint->timestamps();
                $blueprint->unique([$foreignKey, 'store_id']);
            });

            DB::table($pivot)->insertUsing(
                [$foreignKey, 'store_id', 'created_at', 'updated_at'],
                DB::table($table)->whereNotNull('vendor_id')->whereNotNull($storeColumn)
                    ->select(['id', $storeColumn, DB::raw('NOW()'), DB::raw('NOW()')])
            );
        }
    }
};
