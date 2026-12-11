<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money is one vendor wallet, so the payout method and each disbursement line belong to the
 * vendor (plan §2.4, decision #17). Before this a vendor's whole balance was paid to whichever
 * store's method the loop reached first. store_id stays (already nullable) as history.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['disbursement_withdrawal_methods', 'disbursement_details'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'vendor_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('vendor_id')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['disbursement_withdrawal_methods', 'disbursement_details'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'vendor_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('vendor_id');
                });
            }
        }
    }
};
