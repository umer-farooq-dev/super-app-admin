<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The note that goes with a cancel / deny reason (Figma "Cancel Note" / "Comment"), kept apart from
 * `cancellation_reason` instead of joined into it. Nullable text, no index: only read with the trip.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('trips', 'cancellation_note')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->text('cancellation_note')->nullable()->after('cancellation_reason');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('trips', 'cancellation_note')) {
            Schema::table('trips', fn (Blueprint $table) => $table->dropColumn('cancellation_note'));
        }
    }
};
