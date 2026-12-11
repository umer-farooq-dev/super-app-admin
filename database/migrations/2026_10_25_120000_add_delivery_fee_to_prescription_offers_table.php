<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescription_offers', function (Blueprint $table) {
            $table->decimal('distance', 10, 3)->nullable()->after('stock_reserved');
            $table->decimal('delivery_fee', 24, 2)->nullable()->after('distance');
        });
    }

    public function down(): void
    {
        Schema::table('prescription_offers', function (Blueprint $table) {
            $table->dropColumn(['distance', 'delivery_fee']);
        });
    }
};
