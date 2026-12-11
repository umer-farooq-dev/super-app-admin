<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_configs', function (Blueprint $table) {
            $table->boolean('repeat_order')->default(1);
        });

        if (! DB::table('business_settings')->where('key', 'repeat_order_status')->exists()) {
            DB::table('business_settings')->insert(['key' => 'repeat_order_status', 'value' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('store_configs', function (Blueprint $table) {
            $table->dropColumn('repeat_order');
        });

        DB::table('business_settings')->where('key', 'repeat_order_status')->delete();
    }
};
