<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('delivery_men', 'user_level_id')) {
            return;
        }

        Schema::table('delivery_men', function (Blueprint $table) {
            $table->dropColumn('user_level_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('delivery_men', 'user_level_id')) {
            return;
        }

        Schema::table('delivery_men', function (Blueprint $table) {
            $table->unsignedBigInteger('user_level_id')->nullable();
        });

        if (Schema::hasTable('rider_details')) {
            foreach (DB::table('rider_details')->whereNotNull('user_level_id')->get(['user_id', 'user_level_id']) as $row) {
                DB::table('delivery_men')->where('id', $row->user_id)->update(['user_level_id' => $row->user_level_id]);
            }
        }
    }
};
