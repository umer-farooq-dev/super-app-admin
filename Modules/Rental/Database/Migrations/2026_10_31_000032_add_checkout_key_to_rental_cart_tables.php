<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One checkout draft per device rather than per customer (31 Oct): a customer signed in on web and
 * app at once checks out on each without one booking — or one "Book now" — replacing the other's.
 * Rows written before this, and by clients that send no key, keep `checkout_key` null and share
 * one draft as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['rental_carts', 'rental_cart_user_data'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                if (! Schema::hasColumn($table, 'checkout_key')) {
                    $blueprint->string('checkout_key', 64)->nullable()->after('is_guest');
                    $blueprint->index(['user_id', 'is_guest', 'checkout_key'], $table.'_owner_checkout_key_index');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['rental_carts', 'rental_cart_user_data'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                if (Schema::hasColumn($table, 'checkout_key')) {
                    $blueprint->dropIndex($table.'_owner_checkout_key_index');
                    $blueprint->dropColumn('checkout_key');
                }
            });
        }
    }
};
