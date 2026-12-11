<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Charges settled when a trip completes (charges plan, step 2): extra time for a late return, the
 * fuel and toll the provider enters when the customer bears them. All are added to the fare, which
 * is paid after the trip ends.
 *
 * `charges_snapshot` keeps the vehicle's charge terms as they were at booking, so a provider
 * changing a rate later doesn't change what an existing trip owes. Every column defaults to
 * nothing owed, so trips booked before this change settle exactly as they did.
 */
return new class extends Migration
{
    private const TRIP_COLUMNS = [
        'charges_snapshot', 'returned_at', 'extra_time_minutes', 'extra_time_charge', 'extra_time_tax',
        'fuel_cost', 'toll_cost', 'pass_through_amount', 'settlement_note', 'settled_at',
    ];

    private const TRANSACTION_COLUMNS = ['extra_time_amount', 'pass_through_amount'];

    public function up(): void
    {
        if (! Schema::hasColumn('trips', 'charges_snapshot')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->json('charges_snapshot')->nullable();
                $table->timestamp('returned_at')->nullable();
                $table->unsignedInteger('extra_time_minutes')->default(0);
                $table->decimal('extra_time_charge', 23, 8)->default(0);
                $table->decimal('extra_time_tax', 23, 8)->default(0);
                $table->decimal('fuel_cost', 23, 8)->default(0);
                $table->decimal('toll_cost', 23, 8)->default(0);
                // Fuel and toll: the provider's in full, outside commission and tax.
                $table->decimal('pass_through_amount', 23, 8)->default(0);
                $table->text('settlement_note')->nullable();
                $table->timestamp('settled_at')->nullable();
            });
        }

        if (! Schema::hasColumn('trip_transactions', 'extra_time_amount')) {
            Schema::table('trip_transactions', function (Blueprint $table) {
                $table->decimal('extra_time_amount', 23, 8)->default(0);
                $table->decimal('pass_through_amount', 23, 8)->default(0);
            });
        }
    }

    public function down(): void
    {
        foreach (['trips' => self::TRIP_COLUMNS, 'trip_transactions' => self::TRANSACTION_COLUMNS] as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($name, $columns) {
                foreach ($columns as $column) {
                    if (Schema::hasColumn($name, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
