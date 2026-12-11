<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The self-driven security deposit's movement log. Every movement (paid, claimed, refunded,
 * deducted) writes a `trip_deposit_ledger` row so the admin can trace each amount.
 *
 * The deposit itself lives in `trip_deposits` (2026_10_14_000016). This migration used to add
 * seven `trips.*deposit*` columns; they moved out (14 Oct) and dev databases that ran the old
 * version drop them by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('trip_deposit_ledger')) {
            Schema::create('trip_deposit_ledger', function (Blueprint $table) {
                $table->id();
                $table->foreignId('trip_id')->index();
                // paid | claimed | refunded | deducted
                $table->string('type', 20);
                $table->decimal('amount', 23, 8);
                $table->string('method', 50)->nullable();
                $table->text('note')->nullable();
                // admin | vendor | customer | system
                $table->string('created_by', 20)->default('system');
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_deposit_ledger');
    }
};
