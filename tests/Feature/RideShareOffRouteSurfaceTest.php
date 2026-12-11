<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideSafetyAlert;
use Modules\RideShare\Entities\Rider;
use Modules\RideShare\Entities\UserLevel;
use Modules\RideShare\Events\CustomerReferralRewarded;
use Modules\RideShare\Events\ReviewSubmitted;
use Modules\RideShare\Events\RiderLevelChanged;
use Modules\RideShare\Events\RiderVehicleRequestReviewed;
use Modules\RideShare\Events\RiderWithdrawReviewed;
use Modules\RideShare\Events\SafetyAlertResolved;
use Modules\RideShare\Events\RideBidUpdated;
use Modules\RideShare\Events\RideDispatchNotified;
use Modules\RideShare\Events\RidePaymentReceived;
use Modules\RideShare\Events\RideStatusChanged;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideShareOffRouteSurfaceTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function trip(): RideRequest
    {
        return $this->ride();
    }

    public function test_every_listener_runs_on_a_real_row(): void
    {
        Queue::fake();
        Http::fake();

        $trip = $this->trip();
        $driver = Rider::findOrFail($trip->driver_id);
        $alert = RideSafetyAlert::first();
        $level = UserLevel::first();
        $offers = DB::table('ride_request_drivers')->limit(2)->get();

        $events = [
            'RideStatusChanged' => fn () => RideStatusChanged::dispatch($trip, 'customer_trip_accepted'),
            'RideStatusChanged(driver)' => fn () => RideStatusChanged::dispatch($trip, 'driver_trip_accepted', true),
            'RidePaymentReceived' => fn () => RidePaymentReceived::dispatch($trip, true, 'cash'),
            'RideBidUpdated(placed)' => fn () => RideBidUpdated::dispatch($trip, 'placed', $driver),
            'RideBidUpdated(accepted)' => fn () => RideBidUpdated::dispatch($trip, 'accepted', $driver),
            'RideBidUpdated(rejected)' => fn () => RideBidUpdated::dispatch($trip, 'rejected', $driver, $trip->id),
            'ReviewSubmitted' => fn () => ReviewSubmitted::dispatch($trip, 'customer'),
            'RideDispatchNotified' => fn () => RideDispatchNotified::dispatch($trip, 'driver_trip_request_canceled', $offers),
            'CustomerReferralRewarded' => fn () => CustomerReferralRewarded::dispatch($trip->customer, 10),
            'RiderWithdrawReviewed' => fn () => RiderWithdrawReviewed::dispatch($driver, true),
            'RiderVehicleRequestReviewed' => fn () => RiderVehicleRequestReviewed::dispatch($driver->vehicle, 'approved'),
        ];

        if ($level) {
            $events['RiderLevelChanged'] = fn () => RiderLevelChanged::dispatch($driver, $level, 'no_rewards', 0);
        }
        if ($alert) {
            $events['SafetyAlertResolved'] = fn () => SafetyAlertResolved::dispatch($alert);
        }

        $broken = [];
        foreach ($events as $name => $fire) {
            try {
                $fire();
            } catch (\Throwable $e) {
                $broken[] = $name.'  ==>  '.get_class($e).': '.$e->getMessage();
            }
        }

        $this->assertSame([], $broken,
            "A listener threw on a real row. Nothing routes to these, so no page probe reaches them:\n"
            .implode("\n", $broken));
    }

    public function test_every_broadcasting_channel_class_loads(): void
    {
        $broken = [];
        foreach (glob(base_path('Modules/RideShare/Broadcasting/*.php')) as $file) {
            $class = 'Modules\\RideShare\\Broadcasting\\'.basename($file, '.php');
            if (! class_exists($class)) {
                $broken[] = $class.'  ==>  does not autoload';
            }
        }
        $this->assertSame([], $broken, implode("\n", $broken));
    }

    public function test_the_scheduled_cancel_command_runs(): void
    {
        Queue::fake();
        Http::fake();

        $this->assertSame(0, Artisan::call('trip-request:cancel'));
    }

    public function test_every_export_class_loads(): void
    {
        $broken = [];
        foreach (glob(base_path('Modules/RideShare/Exports/*.php')) as $file) {
            $class = 'Modules\\RideShare\\Exports\\'.basename($file, '.php');
            if (! class_exists($class)) {
                $broken[] = $class.'  ==>  does not autoload';
            }
        }
        $this->assertSame([], $broken, implode("\n", $broken));
    }
}
