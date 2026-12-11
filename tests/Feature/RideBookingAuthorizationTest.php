<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Http\Resources\Ride\RideRequestResource;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Phase 9, C1/C2/C3/C8. Each of these endpoints took an id from the request and acted on it, with
 * no check that the caller had anything to do with the trip.
 */
class RideBookingAuthorizationTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function trip(): RideRequest
    {
        return $this->ride();
    }

    /** Someone who is not the customer and not the driver of the given trip. */
    private function stranger(RideRequest $trip): User
    {
        return User::where('id', '!=', $trip->customer_id)->firstOrFail();
    }

    private function headers(): array
    {
        return [
            'zoneId' => (string) DB::table('zones')->value('id'),
            'moduleId' => (string) DB::table('modules')->where('module_type', 'ride-share')->value('id'),
        ];
    }

    public function test_a_stranger_cannot_cancel_someone_elses_ride(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => ONGOING])->save();

        $this->actingAs($this->stranger($trip), 'api')
            ->putJson('/api/v1/rideshare/customer/ride/update-status/'.$trip->id, ['status' => 'cancelled'], $this->headers())
            ->assertStatus(404);

        $this->assertSame(ONGOING, $trip->refresh()->current_status,
            'the ride must be untouched; cancelling fires the cancellation fee and the ledger write');
    }

    public function test_the_status_field_only_accepts_the_two_it_handles(): void
    {
        $trip = $this->trip();

        $this->actingAs(User::find($trip->customer_id), 'api')
            ->putJson('/api/v1/rideshare/customer/ride/update-status/'.$trip->id, ['status' => 'anything'], $this->headers())
            ->assertStatus(422);

        $this->assertNotSame('anything', $trip->refresh()->current_status,
            'an unvalidated status reached stampStatus() and was written verbatim');
    }

    public function test_a_stranger_cannot_accept_a_bid_on_someone_elses_ride(): void
    {
        $trip = $this->trip();
        $driverId = DB::table('delivery_men')->where('is_ride', 1)->value('id');

        $this->actingAs($this->stranger($trip), 'api')
            ->postJson('/api/v1/rideshare/customer/ride/trip-action', [
                'ride_request_id' => $trip->id,
                'driver_id' => $driverId,
                'action' => 'accepted',
            ], $this->headers())
            ->assertStatus(404);
    }

    public function test_a_missing_trip_is_refused_rather_than_fatal(): void
    {
        $this->actingAs($this->stranger($this->trip()), 'api')
            ->postJson('/api/v1/rideshare/customer/ride/trip-action', [
                'ride_request_id' => 99999999,
                'driver_id' => DB::table('delivery_men')->value('id'),
                'action' => 'accepted',
            ], $this->headers())
            ->assertStatus(404);
    }

    /**
     * 404, not 403: every ride controller now answers on the core envelope, where a ride the
     * caller is not a party to gives `default_404` instead of the module's old habit of returning
     * a *_404 body under an HTTP 403. The refusal is what these tests guard; the status is a
     * contract change, and the assertion below is the one that matters -- the ride stays unpaid.
     */
    public function test_a_stranger_cannot_settle_someone_elses_trip(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => COMPLETED, 'payment_status' => 'unpaid'])->save();

        $this->actingAs($this->stranger($trip), 'api')
            ->getJson('/api/v1/rideshare/customer/ride/payment?ride_request_id='.$trip->id.'&payment_method=cash', $this->headers())
            ->assertStatus(404);

        $this->assertSame('unpaid', $trip->refresh()->payment_status,
            'settling credits the driver and the admin; a stranger must not be able to');
    }

    public function test_a_trip_that_has_not_finished_cannot_be_paid(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['current_status' => ACCEPTED, 'payment_status' => 'unpaid', 'paid_fare' => 0])->save();

        $this->actingAs(User::find($trip->customer_id), 'api')
            ->getJson('/api/v1/rideshare/customer/ride/payment?ride_request_id='.$trip->id.'&payment_method=cash', $this->headers())
            ->assertOk();

        $this->assertSame('unpaid', $trip->refresh()->payment_status,
            'paying an accepted trip froze payment_status at whatever paid_fare happened to be, often 0');
    }

    public function test_the_final_fare_guard_holds_on_a_driverless_trip(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['driver_id' => null, 'current_status' => COMPLETED])->save();

        $this->actingAs($this->stranger($trip), 'api')
            ->getJson('/api/v1/rideshare/customer/ride/final-fare?ride_request_id='.$trip->id, $this->headers())
            ->assertStatus(404);
    }

    public function test_a_stranger_cannot_read_someone_elses_ride_details(): void
    {
        $trip = $this->trip();

        $this->actingAs($this->stranger($trip), 'api')
            ->getJson('/api/v1/rideshare/customer/ride/details/'.$trip->id, $this->headers())
            ->assertStatus(404);
    }

    public function test_the_ride_details_payload_gives_the_otp_only_to_the_owning_customer(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['otp' => '4321'])->save();

        $this->actingAs(User::find($trip->customer_id), 'api')
            ->getJson('/api/v1/rideshare/customer/ride/details/'.$trip->id, $this->headers())
            ->assertStatus(200)
            ->assertJsonPath('content.otp', '4321');
    }

    public function test_the_payload_withholds_the_otp_from_anyone_who_is_not_that_customer(): void
    {
        $trip = $this->trip();
        $trip->forceFill(['otp' => '4321'])->save();

        $payload = RideRequestResource::make($trip)->toArray(request());

        $this->assertNull($payload['otp'],
            'the driver has to submit this otp to start the ride; serialising it to them makes the check theatre');
    }
}
