<?php

namespace Tests\Unit;

use App\Models\Store;
use App\Models\StoreConfig;
use App\Services\System\BusinessSettingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Entities\VehiclePrice;
use Modules\Rental\Support\RentalPriceCalculator;
use Modules\Rental\Support\RentalTripTypes;
use Modules\Rental\Support\TripMeasure;
use Modules\Rental\Support\VehiclePricingInput;
use Tests\TestCase;

/**
 * The single rental fare formula and the three-level type gate (13 Oct plan, steps D1–D9, A1–A4).
 *
 * Vehicles here are built in memory with their `prices` relation set, so the formula is pinned
 * without a database; only the platform-setting cases touch business_settings.
 */
class RentalPriceCalculatorTest extends TestCase
{
    use DatabaseTransactions;

    private function vehicle(array $prices, array $attributes = []): Vehicle
    {
        $vehicle = new Vehicle(array_merge([
            'driver_driven_status' => 1,
            'self_driven_status' => 1,
            'driver_discount_type' => 'percent',
            'driver_discount' => 0,
            'self_discount_type' => 'percent',
            'self_discount' => 0,
            'round_way_stay_charge' => 0,
            'distance_price' => 0,
        ], $attributes));

        $rows = collect();
        foreach ($prices as $key => $price) {
            [$flow, $type] = explode('.', $key);
            $rows->push(new VehiclePrice(['driven_by' => $flow, 'trip_type' => $type, 'price' => $price, 'status' => 1]));
        }
        $vehicle->setRelation('prices', $rows);

        return $vehicle;
    }

    private function measure(string $type, array $input, string $start = '2026-09-03 14:30:00'): TripMeasure
    {
        return TripMeasure::from($type, $input, Carbon::parse($start));
    }

    public function test_hourly_prices_fractional_hours(): void
    {
        $vehicle = $this->vehicle(['driver.hourly' => 20]);
        $base = RentalPriceCalculator::base($vehicle, 'driver', $this->measure('hourly', ['duration' => 3.5]));

        $this->assertEqualsWithDelta(70.0, $base['base'], 0.0001);
    }

    public function test_hourly_accepts_estimated_hours_from_old_clients(): void
    {
        $vehicle = $this->vehicle(['driver.hourly' => 20]);
        $base = RentalPriceCalculator::base($vehicle, 'driver', $this->measure('hourly', ['estimated_hours' => 4]));

        $this->assertEqualsWithDelta(80.0, $base['base'], 0.0001);
    }

    public function test_day_wise_charges_at_least_one_day(): void
    {
        $vehicle = $this->vehicle(['driver.day_wise' => 100]);

        // 10 hours from an old client: the cart used to price this at 0 while booking charged a day.
        $short = RentalPriceCalculator::base($vehicle, 'driver', $this->measure('day_wise', ['estimated_hours' => 10]));
        $three = RentalPriceCalculator::base($vehicle, 'driver', $this->measure('day_wise', ['duration' => 3]));

        $this->assertEqualsWithDelta(100.0, $short['base'], 0.0001);
        $this->assertEqualsWithDelta(300.0, $three['base'], 0.0001);
    }

    public function test_monthly_is_thirty_days_a_month(): void
    {
        $vehicle = $this->vehicle(['driver.monthly' => 900]);
        $measure = $this->measure('monthly', ['duration' => 2]);

        $this->assertEqualsWithDelta(1800.0, RentalPriceCalculator::base($vehicle, 'driver', $measure)['base'], 0.0001);
        $this->assertSame('2026-11-02 14:30:00', $measure->endTime()->format('Y-m-d H:i:s'));
    }

    public function test_one_way_is_rate_times_distance(): void
    {
        $vehicle = $this->vehicle(['driver.one_way' => 2]);
        $measure = $this->measure('one_way', ['distance' => 150, 'destination_time' => 2.5]);

        $this->assertEqualsWithDelta(300.0, RentalPriceCalculator::base($vehicle, 'driver', $measure)['base'], 0.0001);
        $this->assertSame('2026-09-03 17:30:00', $measure->endTime()->format('Y-m-d H:i:s'));
    }

    public function test_round_way_adds_stay_charge_by_calendar_days(): void
    {
        $vehicle = $this->vehicle(['driver.round_way' => 2], ['round_way_stay_charge' => 25]);
        $measure = $this->measure('round_way', ['distance' => 350, 'return_at' => '2026-09-05 09:00:00']);
        $base = RentalPriceCalculator::base($vehicle, 'driver', $measure);

        // 03 Sep → 05 Sep is a two-day stay, as the design labels it.
        $this->assertSame(2, $base['stay_days']);
        $this->assertEqualsWithDelta(50.0, $base['stay_charge'], 0.0001);
        $this->assertEqualsWithDelta(750.0, $base['base'], 0.0001);
        $this->assertSame('2026-09-05 09:00:00', $measure->endTime()->format('Y-m-d H:i:s'));
    }

    public function test_round_way_same_day_return_has_no_stay(): void
    {
        $vehicle = $this->vehicle(['driver.round_way' => 2], ['round_way_stay_charge' => 25]);
        $base = RentalPriceCalculator::base($vehicle, 'driver', $this->measure('round_way', ['distance' => 40, 'return_at' => '2026-09-03 23:00:00']));

        $this->assertSame(0, $base['stay_days']);
        $this->assertEqualsWithDelta(80.0, $base['base'], 0.0001);
    }

    public function test_round_way_overnight_is_one_stay_day(): void
    {
        $measure = $this->measure('round_way', ['distance' => 40, 'return_at' => '2026-09-04 01:00:00'], '2026-09-03 23:00:00');

        $this->assertSame(1, $measure->stayDays());
    }

    public function test_switched_off_type_prices_at_zero(): void
    {
        $vehicle = $this->vehicle(['driver.hourly' => 20]);
        $vehicle->prices->first()->status = 0;

        $this->assertSame(0.0, $vehicle->priceFor('driver', 'hourly'));
    }

    public function test_each_flow_uses_its_own_discount(): void
    {
        $vehicle = $this->vehicle(['driver.hourly' => 20, 'self.hourly' => 15], [
            'driver_discount_type' => 'percent', 'driver_discount' => 10,
            'self_discount_type' => 'amount', 'self_discount' => 5,
        ]);
        $measure = $this->measure('hourly', ['duration' => 2]);

        $this->assertEqualsWithDelta(72.0, RentalPriceCalculator::lineTotal($vehicle, 'driver', $measure, 2), 0.0001);
        $this->assertEqualsWithDelta(50.0, RentalPriceCalculator::lineTotal($vehicle, 'self', $measure, 2), 0.0001);
    }

    public function test_amount_discount_never_exceeds_base(): void
    {
        $this->assertSame(10.0, RentalPriceCalculator::discountAmount(10, 'amount', 25));
    }

    public function test_legacy_distance_wise_prices_from_snapshot(): void
    {
        $snapshot = ['distance_price' => 3, 'discount_type' => 'amount', 'discount_price' => 4];
        $measure = $this->measure('distance_wise', ['distance' => 10]);

        $this->assertEqualsWithDelta(30.0, RentalPriceCalculator::baseFromSnapshot($snapshot, $measure)['base'], 0.0001);
        $this->assertSame(['amount', 4.0], RentalPriceCalculator::discount($snapshot, 'driver'));
    }

    public function test_old_clients_are_driver_driven_and_distance_wise_reads_as_one_way(): void
    {
        $this->assertSame(['driver', 'one_way', true], RentalTripTypes::normalize(null, 'distance_wise'));
        $this->assertSame(['self', 'hourly', false], RentalTripTypes::normalize('self', 'hourly'));
    }

    public function test_one_way_and_round_way_are_never_self_driven(): void
    {
        $vehicle = $this->vehicle(['self.one_way' => 2]);

        $this->assertFalse(RentalTripTypes::vehicleAllows($vehicle, 'self', 'one_way'));
    }

    public function test_bookable_needs_platform_provider_and_vehicle(): void
    {
        $this->setPlatform(['status' => 1, 'types' => ['hourly', 'one_way']]);

        $store = new Store;
        $store->setRelation('storeConfig', new StoreConfig(['rental_driver_driven_status' => 1, 'rental_driver_driven_types' => json_encode(['hourly'])]));
        $vehicle = $this->vehicle(['driver.hourly' => 20, 'driver.one_way' => 2, 'driver.day_wise' => 80]);
        $vehicle->setRelation('provider', $store);

        $this->assertTrue(RentalTripTypes::bookable($vehicle, 'driver', 'hourly'));
        $this->assertFalse(RentalTripTypes::bookable($vehicle, 'driver', 'one_way'), 'provider has one-way off');
        $this->assertFalse(RentalTripTypes::bookable($vehicle, 'driver', 'day_wise'), 'platform has day-wise off');

        $vehicle->driver_driven_status = 0;
        $this->assertFalse(RentalTripTypes::bookable($vehicle, 'driver', 'hourly'), 'vehicle has the flow off');
    }

    public function test_store_without_config_row_offers_every_driver_type(): void
    {
        $store = new Store;
        $store->setRelation('storeConfig', null);

        $this->assertTrue(RentalTripTypes::providerAllows($store, 'driver', 'round_way'));
        $this->assertFalse(RentalTripTypes::providerAllows($store, 'self', 'hourly'));
    }

    public function test_self_driven_opens_with_the_admin_switch(): void
    {
        $store = new Store;
        $store->setRelation('storeConfig', new StoreConfig(['rental_self_driven_status' => 1]));
        $vehicle = $this->vehicle(['self.hourly' => 15]);
        $vehicle->setRelation('provider', $store);

        DB::table('addon_settings')->where('settings_type', 'payment_config')->update(['is_active' => 0]);
        $this->setPlatform(['status' => 1], 'digital_payment');
        $this->setPlatform(['status' => 1, 'types' => ['hourly']], 'rental_self_driven');
        // Digital payment on but no active gateway: the deposit can't be paid online.
        $this->assertFalse(RentalTripTypes::selfDrivenBookable());

        DB::table('addon_settings')->where(['key_name' => 'stripe', 'settings_type' => 'payment_config'])->update(['is_active' => 1]);
        RentalTripTypes::forget();
        $this->assertTrue(RentalTripTypes::bookable($vehicle, 'self', 'hourly'));
        $this->assertTrue(RentalTripTypes::selfDrivenBookable());

        // Its deposit is paid online: no digital payment, no self-driven booking.
        $this->setPlatform(['status' => 0], 'digital_payment');
        $this->assertFalse(RentalTripTypes::selfDrivenBookable());
        $this->setPlatform(['status' => 1], 'digital_payment');

        $this->setPlatform(['status' => 0, 'types' => ['hourly']], 'rental_self_driven');
        $this->assertFalse(RentalTripTypes::bookable($vehicle, 'self', 'hourly'));
        $this->assertFalse(RentalTripTypes::selfDrivenBookable());
    }

    public function test_old_bulk_sheet_reads_as_driver_rates(): void
    {
        $pricing = VehiclePricingInput::fromSheetRow(['TripHourly' => 1, 'HourlyPrice' => 12, 'TripDistance' => 1, 'DistancePrice' => 2, 'DiscountType' => 'amount', 'DiscountPrice' => 1]);
        $rows = collect($pricing['rows'])->where('status', 1)->pluck('price', 'trip_type')->all();

        $this->assertTrue($pricing['legacy']);
        $this->assertEquals(['hourly' => 12.0, 'one_way' => 2.0], $rows);
        $this->assertSame(['amount', 1.0], $pricing['discounts']['driver']);
    }

    public function test_new_bulk_sheet_reads_every_flow_and_type(): void
    {
        $pricing = VehiclePricingInput::fromSheetRow([
            'DriverDrivenStatus' => 1, 'SelfDrivenStatus' => 1,
            'DriverMonthlyPrice' => 900, 'DriverRoundWayPrice' => 3, 'SelfHourlyPrice' => 15,
            'RoundWayStayCharge' => 20,
        ]);
        $rows = collect($pricing['rows'])->where('status', 1)->map(fn ($row) => $row['driven_by'].'.'.$row['trip_type'])->values()->all();

        $this->assertFalse($pricing['legacy']);
        $this->assertEqualsCanonicalizing(['driver.monthly', 'driver.round_way', 'self.hourly'], $rows);
        $this->assertSame(20.0, $pricing['round_way_stay_charge']);
    }

    private function setPlatform(array $value, string $key = 'rental_driver_driven'): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        BusinessSettingService::forgetCache();
        RentalTripTypes::forget();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }
}
