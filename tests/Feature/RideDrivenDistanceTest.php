<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Modules\RideShare\Services\Ride\RideRequestService;
use Modules\RideShare\Services\Ride\RideTrackingService;
use ReflectionMethod;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideDrivenDistanceTest extends TestCase
{
    use BuildsRideFixtures;
    use DatabaseTransactions;

    public function test_billable_km_follows_driven_distance_within_limits(): void
    {
        $this->assertSame(1.0, $this->billable(drivenMetres: 0, routeKm: 1.0));
        $this->assertSame(0.8, $this->billable(drivenMetres: 800, routeKm: 1.0));
        $this->assertSame(1.2, $this->billable(drivenMetres: 1200, routeKm: 1.0));
        $this->assertSame(1.5, $this->billable(drivenMetres: 3000, routeKm: 1.0));
        $this->assertSame(1.0, $this->billable(drivenMetres: 300, routeKm: 1.0));
    }

    public function test_parked_car_adds_no_distance(): void
    {
        $ride = $this->ongoingRide();

        foreach ([0, 5, -5, 8, -8, 3, -3, 6] as $step => $noise) {
            $this->send($ride->driver_id, 23.8 + $noise / 100000, 5 * ($step + 1));
        }

        $this->assertSame(0.0, (float) $ride->fresh()->driven_distance);
    }

    public function test_real_movement_is_counted_and_a_spike_is_not(): void
    {
        $ride = $this->ongoingRide();

        foreach ([23.8, 23.801, 23.802, 23.803] as $step => $latitude) {
            $this->send($ride->driver_id, $latitude, 10 * ($step + 1));
        }

        $counted = (float) $ride->fresh()->driven_distance;
        $this->assertGreaterThan(200.0, $counted);

        $this->send($ride->driver_id, 23.9, 41);
        $this->send($ride->driver_id, 23.9, 42);

        $this->assertSame($counted, (float) $ride->fresh()->driven_distance);
    }

    public function test_wrong_device_clock_does_not_stop_the_odometer(): void
    {
        $ride = $this->ongoingRide();

        $this->send($ride->driver_id, 23.8, 10);
        $this->send($ride->driver_id, 23.801, 20, deviceOffsetMs: 3600000);
        $this->send($ride->driver_id, 23.802, 30);
        $this->send($ride->driver_id, 23.803, 40);

        $this->assertGreaterThan(200.0, (float) $ride->fresh()->driven_distance);
    }

    public function test_odometer_saved_in_the_old_format_is_replaced(): void
    {
        $ride = $this->ongoingRide();
        Cache::put('ride_driver_odometer:'.$ride->driver_id, ['latitude' => 23.8, 'longitude' => 90.4, 'seen_ms' => 1000], 60);

        $this->send($ride->driver_id, 23.801, 10);

        $this->assertArrayHasKey('seen_at', Cache::get('ride_driver_odometer:'.$ride->driver_id));
    }

    public function test_going_to_pick_up_the_second_passenger_is_not_counted(): void
    {
        $ride = $this->ongoingRide();
        $this->makeRide(['driver_id' => $ride->driver_id, 'current_status' => ACCEPTED]);

        foreach ([23.8, 23.801, 23.802, 23.803] as $step => $latitude) {
            $this->send($ride->driver_id, $latitude, 10 * ($step + 1));
        }

        $this->assertSame(0.0, (float) $ride->fresh()->driven_distance);
    }

    private function billable(int $drivenMetres, float $routeKm): float
    {
        $ride = $this->makeRide(['driven_distance' => $drivenMetres]);

        return (new ReflectionMethod(RideRequestService::class, 'billableKm'))
            ->invoke(app(RideRequestService::class), $ride, $routeKm);
    }

    private function ongoingRide(): mixed
    {
        $driver = $this->rideDriver();
        $ride = $this->makeRide(['driver_id' => $driver->id, 'current_status' => ONGOING, 'ongoing_at' => now()]);

        Cache::forget('ride_driver_odometer:'.$driver->id);
        Cache::forget('ride_driver_points:'.$driver->id);

        return $ride;
    }

    private function send(int $driverId, float $latitude, int $seconds, int $deviceOffsetMs = 0): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-01 12:00:00')->addSeconds($seconds));

        app(RideTrackingService::class)->rememberPoints($driverId, [[
            'latitude' => $latitude,
            'longitude' => 90.4,
            'speed_mps' => null,
            'heading' => null,
            'accuracy_m' => null,
            'device_time_ms' => $seconds * 1000 + $deviceOffsetMs,
        ]]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }
}
