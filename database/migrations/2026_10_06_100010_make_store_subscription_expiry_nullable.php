<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A paid plan is charged when a store is created but its period starts at approval (plan
 * decisions #14, #15). Between the two the subscription row exists with no expiry yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('store_subscriptions') && Schema::hasColumn('store_subscriptions', 'expiry_date')) {
            Schema::table('store_subscriptions', function (Blueprint $table) {
                $table->date('expiry_date')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Left nullable: subscriptions awaiting approval have no expiry, and forcing NOT NULL
        // back would fail on them.
    }
};
