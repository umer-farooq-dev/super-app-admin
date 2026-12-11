<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A trip that needs a security deposit is held until the deposit is paid (21 Oct): it exists so
 * the payment can point at it, but nobody sees it (the `placed` global scope on Trips).
 *
 *  - `awaiting_deposit`: 1 while held. Existing rows are 0, so every trip booked before keeps its
 *    old behaviour (visible, provider confirms once the deposit is paid).
 *  - `hold`: the fingerprint of the checkout draft the trip was booked from (a different draft
 *    clears the hold) and the booking side effects deferred to payment; null once placed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            if (! Schema::hasColumn('trips', 'awaiting_deposit')) {
                $table->boolean('awaiting_deposit')->default(0);
            }
            if (! Schema::hasColumn('trips', 'hold')) {
                $table->json('hold')->nullable();
            }
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->index(['user_id', 'awaiting_deposit'], 'trips_user_awaiting_deposit_index');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropIndex('trips_user_awaiting_deposit_index');
            $table->dropColumn(['awaiting_deposit', 'hold']);
        });
    }
};
