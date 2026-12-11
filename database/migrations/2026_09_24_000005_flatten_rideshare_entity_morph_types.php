<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $map = [
            'Modules\\RideShare\\Entities\\BusinessManagement\\CancellationReason' => 'Modules\\RideShare\\Entities\\CancellationReason',
            'Modules\\RideShare\\Entities\\BusinessManagement\\SafetyAlertReason' => 'Modules\\RideShare\\Entities\\SafetyAlertReason',
            'Modules\\RideShare\\Entities\\BusinessManagement\\SafetyPrecaution' => 'Modules\\RideShare\\Entities\\SafetyPrecaution',
            'Modules\\RideShare\\Entities\\FareManagement\\RideFare' => 'Modules\\RideShare\\Entities\\RideFare',
            'Modules\\RideShare\\Entities\\PromotionManagement\\AppliedCoupon' => 'Modules\\RideShare\\Entities\\AppliedCoupon',
            'Modules\\RideShare\\Entities\\PromotionManagement\\RideCoupon' => 'Modules\\RideShare\\Entities\\RideCoupon',
            'Modules\\RideShare\\Entities\\PromotionManagement\\RideDiscount' => 'Modules\\RideShare\\Entities\\RideDiscount',
            'Modules\\RideShare\\Entities\\PromotionManagement\\RidePromotionTarget' => 'Modules\\RideShare\\Entities\\RidePromotionTarget',
            'Modules\\RideShare\\Entities\\ReviewModule\\RideReview' => 'Modules\\RideShare\\Entities\\RideReview',
            'Modules\\RideShare\\Entities\\TransactionManagement\\RideTransaction' => 'Modules\\RideShare\\Entities\\RideTransaction',
            'Modules\\RideShare\\Entities\\TripManagement\\RideRequest' => 'Modules\\RideShare\\Entities\\RideRequest',
            'Modules\\RideShare\\Entities\\TripManagement\\RideRequestDriver' => 'Modules\\RideShare\\Entities\\RideRequestDriver',
            'Modules\\RideShare\\Entities\\TripManagement\\RideSafetyAlert' => 'Modules\\RideShare\\Entities\\RideSafetyAlert',
            'Modules\\RideShare\\Entities\\UserManagement\\Rider' => 'Modules\\RideShare\\Entities\\Rider',
            'Modules\\RideShare\\Entities\\UserManagement\\RiderDetail' => 'Modules\\RideShare\\Entities\\RiderDetail',
            'Modules\\RideShare\\Entities\\UserManagement\\RiderLoyaltyPointHistory' => 'Modules\\RideShare\\Entities\\RiderLoyaltyPointHistory',
            'Modules\\RideShare\\Entities\\UserManagement\\RiderReferralHistory' => 'Modules\\RideShare\\Entities\\RiderReferralHistory',
            'Modules\\RideShare\\Entities\\UserManagement\\TimeLog' => 'Modules\\RideShare\\Entities\\TimeLog',
            'Modules\\RideShare\\Entities\\UserManagement\\TimeTrack' => 'Modules\\RideShare\\Entities\\TimeTrack',
            'Modules\\RideShare\\Entities\\UserManagement\\UserLastLocation' => 'Modules\\RideShare\\Entities\\UserLastLocation',
            'Modules\\RideShare\\Entities\\UserManagement\\UserLevel' => 'Modules\\RideShare\\Entities\\UserLevel',
            'Modules\\RideShare\\Entities\\UserManagement\\UserLevelHistory' => 'Modules\\RideShare\\Entities\\UserLevelHistory',
            'Modules\\RideShare\\Entities\\VehicleManagement\\RiderVehicle' => 'Modules\\RideShare\\Entities\\RiderVehicle',
            'Modules\\RideShare\\Entities\\VehicleManagement\\RiderVehicleBrand' => 'Modules\\RideShare\\Entities\\RiderVehicleBrand',
            'Modules\\RideShare\\Entities\\VehicleManagement\\RiderVehicleCategory' => 'Modules\\RideShare\\Entities\\RiderVehicleCategory',
            'Modules\\RideShare\\Entities\\VehicleManagement\\RiderVehicleModel' => 'Modules\\RideShare\\Entities\\RiderVehicleModel',
        ];

        $columns = [
            'order_taxes' => 'order_type',
            'storages' => 'data_type',
            'translations' => 'translationable_type',
        ];

        foreach ($columns as $table => $column) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach ($map as $old => $new) {
                DB::table($table)->where($column, $old)->update([$column => $new]);
            }
        }
    }

    public function down(): void
    {
    }
};
