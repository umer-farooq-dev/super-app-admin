<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\RideRequest;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class SharedRideSecondPickupPathTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function pairedLegs(): array
    {
        $driver = $this->rideDriver();

        $carrier = $this->ride(['current_status' => 'ongoing']);
        $carrier->forceFill([
            'driver_id' => $driver->id,
            'is_shareable' => 1,
            'ongoing_at' => now(),
        ])->save();

        $joining = $this->ride(['current_status' => 'accepted']);
        $joining->forceFill([
            'driver_id' => $driver->id,
            'is_shareable' => 1,
            'shared_ride_id' => $carrier->id,
            'ongoing_at' => null,
        ])->save();

        $carrier->forceFill(['shared_ride_id' => $carrier->id])->save();

        return [$carrier->refresh(), $joining->refresh(), $driver];
    }

    /**
     * match-otp used to refuse the second leg because the carrier was ONGOING, which left
     * `update-status` as the only way to pick the joining passenger up -- and that asks for no OTP
     * at all. A paired leg is the same journey, so it is verified like the first one now.
     */
    public function test_match_otp_starts_the_second_leg_of_a_shared_ride(): void
    {
        [$carrier, $joining, $driver] = $this->pairedLegs();

        $this->postJson('/api/v1/rideshare/rider/ride/match-otp', [
            'ride_request_id' => $joining->id,
            'otp' => $joining->otp,
            'token' => $this->driverToken($driver),
        ], $this->rideApiHeadersJsonZone())->assertStatus(200);

        $this->assertSame('ongoing', $joining->fresh()->current_status);
    }

    public function test_the_second_leg_otp_is_actually_checked(): void
    {
        [$carrier, $joining, $driver] = $this->pairedLegs();

        $response = $this->postJson('/api/v1/rideshare/rider/ride/match-otp', [
            'ride_request_id' => $joining->id,
            'otp' => '0000' === (string) $joining->otp ? '1111' : '0000',
            'token' => $this->driverToken($driver),
        ], $this->rideApiHeadersJsonZone());

        $response->assertStatus(403);

        $this->assertSame('otp_mismatch_403', $response->json('errors.0.code'),
            'the joining passenger was the one rider nobody had to verify');
        $this->assertSame('accepted', $joining->fresh()->current_status);
    }

    public function test_an_unrelated_ride_is_still_refused_while_one_is_running(): void
    {
        [$carrier, $joining, $driver] = $this->pairedLegs();

        $unrelated = $this->ride(['current_status' => 'accepted', 'driver_id' => $driver->id]);

        $response = $this->postJson('/api/v1/rideshare/rider/ride/match-otp', [
            'ride_request_id' => $unrelated->id,
            'otp' => $unrelated->otp,
            'token' => $this->driverToken($driver),
        ], $this->rideApiHeadersJsonZone());

        $response->assertStatus(403);

        $this->assertSame('incomplete_ride_403', $response->json('errors.0.code'),
            'only a leg of the same shared ride may start while another is running');
    }

    public function test_update_status_ongoing_is_the_path_that_starts_the_second_leg(): void
    {
        [$carrier, $joining, $driver] = $this->pairedLegs();

        $response = $this->putJson('/api/v1/rideshare/rider/ride/update-status', [
            'ride_request_id' => $joining->id,
            'status' => 'ongoing',
            'token' => $this->driverToken($driver),
        ], $this->rideApiHeadersJsonZone());

        $response->assertStatus(200);

        $joining = $joining->fresh();

        $this->assertSame('ongoing', $joining->current_status);
        $this->assertNotNull($joining->ongoing_at, 'the matching window and the fare revert both key off this');
    }

    public function test_the_second_leg_starts_without_any_otp_being_checked(): void
    {
        [$carrier, $joining, $driver] = $this->pairedLegs();

        $this->putJson('/api/v1/rideshare/rider/ride/update-status', [
            'ride_request_id' => $joining->id,
            'status' => 'ongoing',
            'token' => $this->driverToken($driver),
        ], $this->rideApiHeadersJsonZone())->assertStatus(200);

        $this->assertSame('ongoing', $joining->fresh()->current_status,
            'leg 2 has no OTP gate at all: whatever driver_otp_confirmation_for_trip is set to, the '
            .'joining passenger is never asked to confirm with a code');
    }
}
