<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-managed reasons a trip can be cancelled with, per user type — the rental counterpart of
 * order_cancel_reasons (same columns), kept apart so each module manages its own list. Trips keep
 * storing the chosen text in trips.cancellation_reason, so existing trips need no backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trip_cancel_reasons')) {
            return;
        }

        Schema::create('trip_cancel_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('reason', 255);
            $table->string('user_type', 50)->index();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_cancel_reasons');
    }
};
