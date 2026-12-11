<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two fields the Vehicle Category design marks required, neither of which had anywhere to live.
 *
 * `map_icon` is a second image, shown on the live map during a trip while `image` stays the
 * catalogue picture. They are separate files with separate size limits, so they are separate
 * columns rather than one reused for both.
 *
 * `priority` orders the categories on the customer homepage. 3 and 4 are reserved for Shared Trip
 * and Scheduled Ride; that rule is enforced in the form, not here, because it is product policy and
 * a CHECK constraint would have to be dropped the day the policy changes.
 *
 * This table is shared: `is_delivery` rows belong to the core delivery screen, `is_ride` rows to
 * RideShare. That is why the migration sits in core and why both columns are NULLABLE with no
 * default — a delivery vehicle type has no map icon and no homepage position, and defaulting
 * `priority` to 0 would hand every one of them the first slot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('d_m_vehicles', function (Blueprint $table) {
            if (! Schema::hasColumn('d_m_vehicles', 'map_icon')) {
                $table->string('map_icon')->nullable()->after('image');
            }

            if (! Schema::hasColumn('d_m_vehicles', 'priority')) {
                $table->unsignedTinyInteger('priority')->nullable()->after('is_ride');
            }
        });
    }

    public function down(): void
    {
        Schema::table('d_m_vehicles', function (Blueprint $table) {
            if (Schema::hasColumn('d_m_vehicles', 'map_icon')) {
                $table->dropColumn('map_icon');
            }

            if (Schema::hasColumn('d_m_vehicles', 'priority')) {
                $table->dropColumn('priority');
            }
        });
    }
};
