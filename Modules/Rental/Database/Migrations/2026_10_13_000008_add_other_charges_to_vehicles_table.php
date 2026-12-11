<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A vehicle's "other charges" from the Price & charge setup step (Figma 28792:3531): whether the
 * customer pays fuel and tolls, the security deposit and the extra-time charge per flow.
 *
 * Set up and shown only for now — no fare reads them until the deposit / extra-time phase, so
 * every existing vehicle simply starts with them off.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'customer_bears_fuel_cost', 'customer_bears_toll_cost',
        'security_deposit_status', 'security_deposit',
        'extra_time_charge_status', 'extra_time_charge_unit', 'driver_extra_time_charge', 'self_extra_time_charge',
    ];

    public function up(): void
    {
        if (Schema::hasColumn('vehicles', 'customer_bears_fuel_cost')) {
            return;
        }

        Schema::table('vehicles', function (Blueprint $table) {
            $table->boolean('customer_bears_fuel_cost')->default(0)->after('round_way_stay_charge');
            $table->boolean('customer_bears_toll_cost')->default(0)->after('customer_bears_fuel_cost');
            $table->boolean('security_deposit_status')->default(0)->after('customer_bears_toll_cost');
            $table->decimal('security_deposit', 23, 8)->default(0)->after('security_deposit_status');
            $table->boolean('extra_time_charge_status')->default(0)->after('security_deposit');
            $table->string('extra_time_charge_unit', 20)->default('minute')->after('extra_time_charge_status');
            $table->decimal('driver_extra_time_charge', 23, 8)->default(0)->after('extra_time_charge_unit');
            $table->decimal('self_extra_time_charge', 23, 8)->default(0)->after('driver_extra_time_charge');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                if (Schema::hasColumn('vehicles', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
