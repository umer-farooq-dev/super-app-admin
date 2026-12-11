<?php

namespace Tests\Feature;

use App\Services\System\DistanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Services\Ride\RideRequestService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideCancelFareTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function fareCard(): RideFare
    {
        return (new RideFare)->forceFill([
            'base_fare' => 100,
            'base_fare_per_km' => 30,
            'cancellation_fee_percent' => 10,
            'min_cancellation_fee' => 30,
            'idle_fee_per_min' => 0,
            'ride_delay_fee_per_min' => 0,
        ]);
    }

    private function cancelled(array $overrides): array
    {
        $ride = $this->makeRide($overrides + [
            'current_status' => 'cancelled',
            'actual_distance' => 12,
            'idle_time' => 0,
            'drop_coordinates' => null,
        ]);

        return app(RideRequestService::class)->calculateFinalFare($ride, $this->fareCard());
    }

    private function vatMultiplier(): float
    {
        return 1 + (float) (ride_tax_percentage('ride_module')['totalTaxPercent'] ?? 0) / 100;
    }

    public function test_a_customer_cancelling_after_pickup_pays_base_plus_distance_plus_a_fee_on_the_distance_part(): void
    {
        $result = $this->cancelled(['ongoing_at' => now()->subMinutes(10), 'cancelled_by' => 'customer']);

        $distanceFare = 30 * app(DistanceService::class)->chargeable(12);
        $fee = max(0.10 * $distanceFare, 30);

        $this->assertEqualsWithDelta(100 + $distanceFare, $result['actual_fare'], 0.01);
        $this->assertEqualsWithDelta($fee, $result['cancellation_fee'], 0.01);
        $this->assertEqualsWithDelta((100 + $distanceFare + $fee) * $this->vatMultiplier(), $result['final_fare'], 0.02);
    }

    public function test_a_customer_cancelling_before_pickup_pays_nothing(): void
    {
        $result = $this->cancelled(['ongoing_at' => null, 'cancelled_by' => 'customer']);

        $this->assertSame(0.0, (float) $result['actual_fare']);
        $this->assertSame(0.0, (float) $result['cancellation_fee']);
        $this->assertSame(0.0, (float) $result['final_fare']);
    }

    public function test_a_driver_cancelling_after_pickup_charges_the_customer_nothing(): void
    {
        $result = $this->cancelled(['ongoing_at' => now()->subMinutes(10), 'cancelled_by' => 'driver']);

        $this->assertSame(0.0, (float) $result['actual_fare']);
        $this->assertSame(0.0, (float) $result['cancellation_fee']);
        $this->assertSame(0.0, (float) $result['final_fare']);
    }
}
