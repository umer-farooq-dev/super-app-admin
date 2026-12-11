<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('repeat_type', ['weekly', 'monthly', 'custom'])->nullable();
            $table->unsignedBigInteger('parent_order_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['parent_order_id']);
            $table->dropColumn(['repeat_type', 'parent_order_id']);
        });
    }
};
