<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescription_offers', function (Blueprint $table) {
            $table->boolean('stock_reserved')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('prescription_offers', function (Blueprint $table) {
            $table->dropColumn('stock_reserved');
        });
    }
};
