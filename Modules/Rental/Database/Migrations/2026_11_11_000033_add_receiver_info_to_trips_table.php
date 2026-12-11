<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The person who receives the trip when it is not the customer: {name, phone, email}, given at
 * booking. Nullable JSON text, no index: only read with the trip.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('trips', 'receiver_info')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->text('receiver_info')->nullable()->after('user_info');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('trips', 'receiver_info')) {
            Schema::table('trips', fn (Blueprint $table) => $table->dropColumn('receiver_info'));
        }
    }
};
