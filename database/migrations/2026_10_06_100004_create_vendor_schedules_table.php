<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The vendor's common opening hours (plan §2.3). Same shape as store_schedule on purpose: the
 * rows are copied into store_schedule for every store that follows them, so every existing
 * "is this store open" query keeps reading store_schedule unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vendor_schedules')) {
            return;
        }

        Schema::create('vendor_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->integer('day');
            $table->time('opening_time')->nullable();
            $table->time('closing_time')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_schedules');
    }
};
