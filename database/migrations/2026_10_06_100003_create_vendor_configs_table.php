<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings decided once per vendor and forced onto every store (plan §2.3).
 *
 * The store columns these mirror stay the ones every reader uses; VendorSettingsMap copies these
 * values down on change and on store creation. Defaults match the store-column defaults so a
 * vendor created before the write-through runs behaves like a fresh store.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vendor_configs')) {
            return;
        }

        Schema::create('vendor_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id')->unique();
            $table->boolean('item_section')->default(true);
            $table->boolean('reviews_section')->default(true);
            $table->boolean('pos_system')->default(false);
            $table->boolean('self_delivery_system')->default(false);
            $table->boolean('can_edit_order')->default(false);
            $table->boolean('website_builder_status')->default(false);
            $table->boolean('store_specific_hours')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_configs');
    }
};
