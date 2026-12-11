<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A vendor becomes an account that owns many stores
 * (Documentation/multi-store/multi-store-implementation.md §2.1).
 *
 * approval_status separates "has the admin approved this account" from vendors.status, which
 * today carries both meanings (null pending · 0 denied · 1 approved). After the data migration
 * status means only the admin's on/off switch. The zone and address are the vendor's own
 * operating location from the new registration form, independent of any store's.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vendors')) {
            return;
        }

        Schema::table('vendors', function (Blueprint $table) {
            if (! Schema::hasColumn('vendors', 'approval_status')) {
                $table->string('approval_status', 20)->nullable()->index();
            }
            if (! Schema::hasColumn('vendors', 'denied_at')) {
                $table->timestamp('denied_at')->nullable();
            }
            if (! Schema::hasColumn('vendors', 'zone_id')) {
                $table->unsignedBigInteger('zone_id')->nullable()->index();
            }
            if (! Schema::hasColumn('vendors', 'address')) {
                $table->text('address')->nullable();
            }
            if (! Schema::hasColumn('vendors', 'latitude')) {
                $table->string('latitude')->nullable();
            }
            if (! Schema::hasColumn('vendors', 'longitude')) {
                $table->string('longitude')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('vendors')) {
            return;
        }

        Schema::table('vendors', function (Blueprint $table) {
            foreach (['approval_status', 'denied_at', 'zone_id', 'address', 'latitude', 'longitude'] as $column) {
                if (Schema::hasColumn('vendors', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
