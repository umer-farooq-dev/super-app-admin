<?php

namespace Tests\Concerns;

use App\Services\System\BusinessSettingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;

/**
 * A rental module, a provider open all week in the first zone, and one vehicle with two units and
 * a driver-driven rate for every type (plus a self-driven hourly one) — built inside the test's
 * transaction, so rental tests need nothing from the developer's database beyond that zone.
 */
trait BuildsRentalFixtures
{
    protected int $moduleId;

    protected int $zoneId;

    protected int $storeId;

    protected int $vehicleId;

    /** A point inside the first zone, found from the zone itself (see pickZonePoint()). */
    protected float $lat;

    protected float $lng;

    protected function buildRentalFixtures(): void
    {
        $this->zoneId = (int) DB::table('zones')->orderBy('id')->value('id');
        if (! $this->zoneId) {
            $this->markTestSkipped('Needs at least one zone.');
        }
        DB::table('zones')->where('id', $this->zoneId)->update(['status' => 1]);
        $this->pickZonePoint();

        $this->moduleId = DB::table('modules')->insertGetId([
            'module_name' => 'Rental test', 'module_type' => 'rental', 'status' => 1, 'stores_count' => 0,
            'theme_id' => 1, 'all_zone_service' => 1, 'slug' => 'rental-test-'.Str::random(6),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->storeId = DB::table('stores')->insertGetId([
            'name' => 'Rental test provider', 'phone' => '01700000000', 'vendor_id' => DB::table('vendors')->value('id'),
            'zone_id' => $this->zoneId, 'module_id' => $this->moduleId, 'status' => 1, 'active' => 1,
            'store_business_model' => 'commission', 'pickup_zone_id' => json_encode([(string) $this->zoneId]),
            'latitude' => $this->lat, 'longitude' => $this->lng, 'minimum_order' => 0, 'tax' => 0,
            'approval_status' => 'approved', 'delivery_time' => '10-20 min', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (range(0, 6) as $day) {
            DB::table('store_schedule')->insert([
                'store_id' => $this->storeId, 'day' => $day, 'opening_time' => '00:00:00', 'closing_time' => '23:59:59',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->vehicleId = DB::table('vehicles')->insertGetId([
            'name' => 'Test sedan', 'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'status' => 1,
            'trip_hourly' => 1, 'hourly_price' => 20, 'trip_distance' => 1, 'distance_price' => 2,
            'driver_driven_status' => 1, 'self_driven_status' => 1,
            'driver_discount_type' => 'percent', 'driver_discount' => 10, 'round_way_stay_charge' => 25,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['A', 'B'] as $plate) {
            DB::table('vehicle_identities')->insert([
                'vehicle_id' => $this->vehicleId, 'provider_id' => $this->storeId,
                'vin_number' => 'VIN'.$plate.Str::random(4), 'license_plate_number' => 'PL'.$plate,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->setPrices([
            ['driver', 'hourly', 20], ['driver', 'day_wise', 80], ['driver', 'monthly', 900],
            ['driver', 'one_way', 2], ['driver', 'round_way', 3], ['self', 'hourly', 15],
        ]);

        DB::table('business_settings')->updateOrInsert(['key' => 'rental_driver_driven'], ['value' => json_encode(['status' => 1, 'types' => RentalTripTypes::DRIVER_TYPES])]);
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven'], ['value' => json_encode(['status' => 1, 'types' => RentalTripTypes::SELF_TYPES])]);
        DB::table('business_settings')->updateOrInsert(['key' => 'guest_checkout_status'], ['value' => '1']);
        // Self-driven deposits are paid online: self-driven is bookable only with digital payment on.
        DB::table('business_settings')->updateOrInsert(['key' => 'digital_payment'], ['value' => json_encode(['status' => 1])]);
        // ... and at least one active payment gateway.
        $this->activatePaymentGateway();
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        BusinessSettingService::forgetCache();
        RentalTripTypes::forget();
    }

    /**
     * The zone's centroid, checked with the same lookup booking uses. Zone geometry is stored with
     * SRID 0 on some installs and 4326 on others, and the axis order follows it, so both orders
     * are tried and the app's own ZoneService decides — a hand-written ST_Contains with a fixed
     * SRID fails outright on MySQL 8 when the two differ.
     */
    protected function pickZonePoint(): void
    {
        try {
            $centroid = DB::table('zones')->where('id', $this->zoneId)
                ->selectRaw('ST_X(ST_Centroid(coordinates)) as x, ST_Y(ST_Centroid(coordinates)) as y')
                ->first();
        } catch (\Throwable) {
            $centroid = null;
        }

        foreach ($centroid ? [[(float) $centroid->y, (float) $centroid->x], [(float) $centroid->x, (float) $centroid->y]] : [] as [$lat, $lng]) {
            if (app(\App\Services\Zone\ZoneService::class)->findContaining([$this->zoneId], $lat, $lng)) {
                [$this->lat, $this->lng] = [$lat, $lng];

                return;
            }
        }

        $this->markTestSkipped('Could not find a point inside the first zone (concave zone?).');
    }

    /**
     * Signs in as an admin the way AdminMiddleware accepts: it logs out a session whose
     * `login_remember_token` isn't the admin's own, or whose `is_logged_in` flag is off, and every
     * page then answers a 302 to the login screen. Defaults to the super admin.
     */
    protected function actingAsRentalAdmin(?\App\Models\Admin $admin = null): static
    {
        $admin ??= \App\Models\Admin::where('role_id', 1)->first() ?? \App\Models\Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'rental-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1,
        ]);
        $admin->forceFill(['is_logged_in' => 1, 'login_remember_token' => $admin->login_remember_token ?: Str::random(40)])->save();

        return $this->actingAs($admin, 'admin')
            ->withSession(['current_module' => $this->moduleId, 'login_remember_token' => $admin->login_remember_token]);
    }

    protected function setPrices(array $rows): void
    {
        foreach ($rows as [$flow, $type, $price]) {
            DB::table('vehicle_prices')->updateOrInsert(
                ['vehicle_id' => $this->vehicleId, 'driven_by' => $flow, 'trip_type' => $type],
                ['price' => $price, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    /** One active payment gateway (stripe), as self-driven needs. */
    protected function activatePaymentGateway(bool $active = true): void
    {
        $updated = DB::table('addon_settings')->where(['key_name' => 'stripe', 'settings_type' => 'payment_config'])->update(['is_active' => $active ? 1 : 0]);
        if (! $updated && $active && ! DB::table('addon_settings')->where(['key_name' => 'stripe', 'settings_type' => 'payment_config'])->exists()) {
            DB::table('addon_settings')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'key_name' => 'stripe', 'settings_type' => 'payment_config',
                'mode' => 'test', 'is_active' => 1, 'live_values' => '{}', 'test_values' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        }
        if (! $active) {
            DB::table('addon_settings')->where('settings_type', 'payment_config')->update(['is_active' => 0]);
        }
        RentalTripTypes::forget();
    }
}
