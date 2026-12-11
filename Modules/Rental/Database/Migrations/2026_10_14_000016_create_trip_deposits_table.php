<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The self-driven security deposit gets its own table (14 Oct, option 3): one row per trip that
 * asks for a deposit, holding the payment, the customer's claim and the admin's approval.
 * `trips` carries none of it, so the big table stays lean and the Deposit Request list reads only
 * this one.
 *
 * status: unpaid | paid (held) | claimed (under review) | settled (approved)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trip_deposits')) {
            return;
        }

        Schema::create('trip_deposits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('trip_id')->unique();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('provider_id')->nullable();
            $table->decimal('amount', 23, 8);
            $table->string('status', 20)->default('unpaid');
            $table->string('payment_method', 50)->nullable();
            $table->string('transaction_reference', 191)->nullable();
            $table->timestamp('paid_at')->nullable();
            // The customer's claim: wallet | offline (+ the offline method and its customer fields).
            $table->string('claim_method', 20)->nullable();
            $table->text('claim_info')->nullable();
            $table->timestamp('claimed_at')->nullable();
            // The admin's approval.
            $table->decimal('refunded_amount', 23, 8)->default(0);
            $table->decimal('deduction_amount', 23, 8)->default(0);
            $table->text('deduction_reason')->nullable();
            $table->string('approved_by', 20)->nullable();
            $table->unsignedBigInteger('approved_by_id')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            // Deposit Request list (status tabs, newest claim first) and the provider's views.
            $table->index(['status', 'claimed_at'], 'trip_deposits_status_claimed_index');
            $table->index(['provider_id', 'status'], 'trip_deposits_provider_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_deposits');
    }
};
