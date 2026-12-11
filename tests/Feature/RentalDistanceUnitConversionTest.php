<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Services\RentalDistanceUnitConverter;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * QA Admin Issues row 28: changing the distance unit left rental rates as typed, so "50 per mile"
 * became "50 per km" and the fare no longer added up.
 */
class RentalDistanceUnitConversionTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
    }

    private function price(string $flow, string $type): float
    {
        return (float) DB::table('vehicle_prices')->where(['vehicle_id' => $this->vehicleId, 'driven_by' => $flow, 'trip_type' => $type])->value('price');
    }

    public function test_per_distance_rates_follow_the_unit_and_time_rates_do_not(): void
    {
        $this->setPrices([['driver', 'one_way', 100], ['driver', 'round_way', 50]]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['distance_price' => 100]);

        $this->assertTrue(app(RentalDistanceUnitConverter::class)->convert('mi', 'km'));

        // 100 per mile is 62.1371 per km (a km is shorter, so it costs less).
        $this->assertEqualsWithDelta(62.1371, $this->price('driver', 'one_way'), 0.0001);
        $this->assertEqualsWithDelta(31.0686, $this->price('driver', 'round_way'), 0.0001);
        $this->assertEqualsWithDelta(62.1371, (float) DB::table('vehicles')->where('id', $this->vehicleId)->value('distance_price'), 0.0001);
        $this->assertSame(20.0, $this->price('driver', 'hourly'));
        $this->assertSame(80.0, $this->price('driver', 'day_wise'));
        $this->assertSame(900.0, $this->price('driver', 'monthly'));
        $this->assertSame(25.0, (float) DB::table('vehicles')->where('id', $this->vehicleId)->value('round_way_stay_charge'));
    }

    public function test_switching_there_and_back_gives_the_same_fare_per_trip_distance(): void
    {
        $this->setPrices([['driver', 'one_way', 100]]);

        app(RentalDistanceUnitConverter::class)->convert('mi', 'km');
        app(RentalDistanceUnitConverter::class)->convert('km', 'mi');

        $this->assertEqualsWithDelta(100.0, $this->price('driver', 'one_way'), 0.001);

        // 10 mi at 100/mi = 16.09344 km at the converted per-km rate.
        app(RentalDistanceUnitConverter::class)->convert('mi', 'km');
        $this->assertEqualsWithDelta(1000.0, $this->price('driver', 'one_way') * 16.09344, 0.01);
    }

    public function test_provider_distance_limits_are_converted_the_other_way(): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], ['rental_min_distance' => 10, 'rental_max_distance' => 100]);

        app(RentalDistanceUnitConverter::class)->convert('mi', 'km');

        $config = DB::table('store_configs')->where('store_id', $this->storeId)->first();
        $this->assertEqualsWithDelta(16.09, (float) $config->rental_min_distance, 0.01);
        $this->assertEqualsWithDelta(160.93, (float) $config->rental_max_distance, 0.01);
    }

    public function test_a_provider_without_limits_stays_without_limits(): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], ['rental_min_distance' => null, 'rental_max_distance' => null]);

        app(RentalDistanceUnitConverter::class)->convert('km', 'mi');

        $config = DB::table('store_configs')->where('store_id', $this->storeId)->first();
        $this->assertNull($config->rental_min_distance);
        $this->assertNull($config->rental_max_distance);
    }

    public function test_trips_without_a_recorded_unit_keep_the_unit_they_were_booked_in(): void
    {
        $tripId = DB::table('trips')->whereNull('charges_snapshot')->value('id')
            ?? DB::table('trips')->whereRaw("JSON_EXTRACT(charges_snapshot, '$.distance_unit') IS NULL")->value('id');
        if (! $tripId) {
            $this->markTestSkipped('Needs a trip without a recorded distance unit.');
        }
        $booked = DB::table('trips')->whereRaw("JSON_EXTRACT(charges_snapshot, '$.distance_unit') IS NOT NULL")->first(['id', 'charges_snapshot']);

        app(RentalDistanceUnitConverter::class)->convert('mi', 'km');

        $this->assertSame('mi', json_decode(DB::table('trips')->where('id', $tripId)->value('charges_snapshot'), true)['distance_unit']);
        if ($booked) {
            $this->assertSame($booked->charges_snapshot, DB::table('trips')->where('id', $booked->id)->value('charges_snapshot'));
        }
    }

    public function test_nothing_changes_when_the_unit_is_the_same_or_unknown(): void
    {
        $this->setPrices([['driver', 'one_way', 100]]);

        $this->assertFalse(app(RentalDistanceUnitConverter::class)->convert('mi', 'mi'));
        $this->assertFalse(app(RentalDistanceUnitConverter::class)->convert('mi', 'nm'));
        $this->assertSame(100.0, $this->price('driver', 'one_way'));
    }
}
