<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescription_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('module_id');
            $table->unsignedBigInteger('zone_id');
            $table->string('order_type', 20);
            $table->json('images');
            $table->text('instructions')->nullable();
            $table->json('address')->nullable();
            $table->string('latitude', 50)->nullable();
            $table->string('longitude', 50)->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('assigned_store_id')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index(['module_id', 'zone_id', 'status']);
            $table->index('assigned_store_id');
        });

        Schema::create('prescription_offers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('prescription_request_id');
            $table->unsignedBigInteger('store_id');
            $table->string('status', 20)->default('submitted');
            $table->timestamps();

            $table->unique(['prescription_request_id', 'store_id']);
            $table->index('store_id');
        });

        Schema::create('prescription_offer_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('prescription_offer_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('type', 20);
            $table->unsignedBigInteger('item_id')->nullable();
            $table->string('variant', 191)->nullable();
            $table->string('name', 191)->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->decimal('price', 24, 2)->nullable();
            $table->decimal('discount', 24, 2)->default(0);
            $table->string('discount_type', 20)->default('percent');
            $table->timestamps();

            $table->index('prescription_offer_id');
            $table->index('parent_id');
            $table->index('item_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_offer_items');
        Schema::dropIfExists('prescription_offers');
        Schema::dropIfExists('prescription_requests');
    }
};
