<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_store_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('item_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('store_category_id')->nullable();
            $table->decimal('price', 24, 2)->default(0);
            $table->decimal('discount', 24, 2)->default(0);
            $table->string('discount_type', 20)->default('percent');
            $table->integer('stock')->default(0);
            $table->unsignedInteger('maximum_cart_quantity')->nullable();
            $table->json('variations')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();

            $table->unique(['item_id', 'store_id']);
            $table->index('store_id');
            $table->index('store_category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_store_items');
    }
};
