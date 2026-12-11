<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Copies every vehicle's old single price set into `vehicle_prices` as its driver-driven prices.
 *
 *   trip_hourly    + hourly_price    → (driver, hourly)
 *   trip_day_wise  + day_wise_price  → (driver, day_wise)
 *   trip_distance  + distance_price  → (driver, one_way)
 *   —                               → (driver, round_way), price 0, off
 *
 * Distance pricing seeds one-way only: round-way carries a stay charge and a return leg the vendor
 * never priced, so it stays off until they set it (decided 13 Oct). Monthly and every self-driven
 * row are left absent — absent reads as "not offered". The old discount pair becomes the driver
 * discount, keeping its type, so amount discounts don't silently turn into percentages.
 *
 * insertOrIgnore on the unique key makes a re-run a no-op, and rows a vendor has already saved
 * through the new forms are never overwritten.
 */
return new class extends Migration
{
    private const CHUNK = 500;

    public function up(): void
    {
        DB::table('vehicles')->orderBy('id')->chunkById(self::CHUNK, function ($vehicles) {
            $now = now();
            $rows = [];

            foreach ($vehicles as $vehicle) {
                $rows[] = $this->row($vehicle->id, 'hourly', $vehicle->hourly_price, $vehicle->trip_hourly, $now);
                $rows[] = $this->row($vehicle->id, 'day_wise', $vehicle->day_wise_price ?? 0, $vehicle->trip_day_wise ?? 0, $now);
                $rows[] = $this->row($vehicle->id, 'one_way', $vehicle->distance_price, $vehicle->trip_distance, $now);
                $rows[] = $this->row($vehicle->id, 'round_way', 0, 0, $now);
            }

            DB::table('vehicle_prices')->insertOrIgnore($rows);

            foreach ($vehicles as $vehicle) {
                if ((float) $vehicle->driver_discount > 0) {
                    continue;
                }

                DB::table('vehicles')->where('id', $vehicle->id)->update([
                    'driver_discount_type' => in_array($vehicle->discount_type, ['percent', 'amount'], true) ? $vehicle->discount_type : 'percent',
                    'driver_discount' => (float) $vehicle->discount_price,
                ]);
            }
        });
    }

    public function down(): void
    {
        // The rows are derived from columns that still exist; dropping the table (migration
        // 000001's down) is the rollback. Nothing to undo here on its own.
    }

    private function row(int $vehicleId, string $type, mixed $price, mixed $enabled, $now): array
    {
        $price = (float) $price;

        return [
            'vehicle_id' => $vehicleId,
            'driven_by' => 'driver',
            'trip_type' => $type,
            'price' => $price,
            // An enabled type with no price could never be booked; carry it as off.
            'status' => (int) ((bool) $enabled && $price > 0),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
};
