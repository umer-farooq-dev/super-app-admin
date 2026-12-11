<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pharmacy_store_items', function (Blueprint $table) {
            $table->boolean('recommended')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('pharmacy_store_items', function (Blueprint $table) {
            $table->dropColumn('recommended');
        });
    }
};
