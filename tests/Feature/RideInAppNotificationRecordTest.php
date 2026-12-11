<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Events\RideStatusChanged;
use Modules\RideShare\Listeners\SendRideStatusNotification;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideInAppNotificationRecordTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function recordsFor(int|string $userId): int
    {
        return DB::table('user_notifications')->where('user_id', $userId)->count();
    }

    public function test_a_customer_with_no_push_token_still_gets_the_in_app_record(): void
    {
        $trip = $this->ride(['current_status' => 'accepted']);
        $customer = $trip->customer;

        $customer->forceFill(['cm_firebase_token' => null])->save();

        $before = $this->recordsFor($customer->id);

        app(SendRideStatusNotification::class)->handle(
            new RideStatusChanged($trip->fresh(), 'customer_driver_on_the_way')
        );

        $this->assertSame($before + 1, $this->recordsFor($customer->id),
            'the in-app inbox is the only history a customer with push off ever sees');
    }

    public function test_a_disabled_message_still_records_nothing(): void
    {
        $trip = $this->ride(['current_status' => 'accepted']);
        $customer = $trip->customer;

        DB::table('notification_messages')->updateOrInsert(
            ['module_type' => 'ride-share', 'key' => 'customer_driver_on_the_way'],
            ['message' => 'off', 'status' => 0, 'updated_at' => now(), 'created_at' => now()],
        );

        $before = $this->recordsFor($customer->id);

        app(SendRideStatusNotification::class)->handle(
            new RideStatusChanged($trip->fresh(), 'customer_driver_on_the_way')
        );

        $this->assertSame($before, $this->recordsFor($customer->id),
            'an admin turning the message off must still silence it completely');
    }

    public function test_a_missing_recipient_does_not_fatal(): void
    {
        $trip = $this->ride(['current_status' => 'accepted']);

        $trip->forceFill(['driver_id' => null])->save();

        app(SendRideStatusNotification::class)->handle(
            new RideStatusChanged($trip->fresh(), 'driver_ride_request_accepted', true)
        );

        $this->assertTrue(true, 'recording against a null recipient used to be guarded only by the token check');
    }

    public function test_a_tokenless_recipient_stays_in_the_fan_out_target_list(): void
    {
        $trip = $this->ride(['current_status' => 'pending']);
        $driver = $trip->driver;

        $this->assertNotNull($driver, 'the fixture needs a driver to fan out to');

        $driver->forceFill(['fcm_token' => null, 'status' => 1])->save();

        $targets = rideFanOutTargets([$driver->fresh()], 'driver');

        $this->assertArrayHasKey($driver->id, $targets,
            'dropping them here is what silenced their in-app row too');
        $this->assertNull($targets[$driver->id]);
    }
}
