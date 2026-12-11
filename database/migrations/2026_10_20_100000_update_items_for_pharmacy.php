<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id')->nullable()->change();
            $table->text('short_description')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        DB::table('items')->whereNull('store_id')->delete();

        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('short_description');
            $table->unsignedBigInteger('store_id')->nullable(false)->change();
        });
    }
};
