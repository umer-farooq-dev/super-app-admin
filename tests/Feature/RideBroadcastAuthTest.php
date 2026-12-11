<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideRequest;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Phase 9, C5. These endpoints signed whatever channel name they were handed, so every
 * authorization class under Broadcasting/ was decorative for anyone calling them directly.
 */
class RideBroadcastAuthTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        // Channels register on whichever driver was live at boot. Swapping the driver here builds a
        // fresh broadcaster, so the module's definitions have to be re-declared on it.
        require base_path('Modules/RideShare/Routes/channels.php');
    }

    private function trip(): RideRequest
    {
        return $this->ride();
    }

    private function otherDriverToken(RideRequest $trip): ?string
    {
        return DB::table('delivery_men')
            ->where('is_ride', 1)
            ->where('id', '!=', $trip->driver_id)
            ->whereNotNull('auth_token')
            ->value('auth_token');
    }

    public function test_a_driver_cannot_subscribe_to_another_trips_location(): void
    {
        $trip = $this->trip();
        $token = $this->otherDriverToken($trip);

        $this->assertNotNull($token, 'need a second driver to attempt the subscription');

        $this->postJson('/api/v1/rideshare/rider/broadcasting/deliveryman-auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-driver-location-updated.'.$trip->id,
        ], ['Authorization' => 'Bearer '.$token])
            ->assertStatus(403);
    }

    public function test_the_trips_own_driver_still_can(): void
    {
        $trip = $this->trip();
        $token = DB::table('delivery_men')->where('id', $trip->driver_id)->value('auth_token');

        if (! $token) {
            $token = 'livetrack-broadcast-probe';
            DB::table('delivery_men')->where('id', $trip->driver_id)->update(['auth_token' => $token]);
        }

        $this->postJson('/api/v1/rideshare/rider/broadcasting/deliveryman-auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-driver-location-updated.'.$trip->id,
        ], ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertSee('auth', false);
    }

    public function test_an_invented_channel_is_refused(): void
    {
        $trip = $this->trip();
        $token = DB::table('delivery_men')->where('id', $trip->driver_id)->value('auth_token')
            ?: DB::table('delivery_men')->whereNotNull('auth_token')->value('auth_token');

        $this->postJson('/api/v1/rideshare/rider/broadcasting/deliveryman-auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-there-is-no-such-channel.1',
        ], ['Authorization' => 'Bearer '.$token])
            ->assertStatus(403);
    }

    public function test_a_bad_token_is_still_refused(): void
    {
        $this->postJson('/api/v1/rideshare/rider/broadcasting/deliveryman-auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-driver-location-updated.1',
        ], ['Authorization' => 'Bearer not-a-token'])
            ->assertStatus(403);
    }

    public function test_a_customer_whose_id_matches_a_driver_id_is_not_mistaken_for_them(): void
    {
        $trip = $this->trip();

        $customer = \App\Models\User::find($trip->driver_id);

        if (! $customer) {
            $this->markTestSkipped('no customer shares an id with this trip driver');
        }

        $channel = new \Modules\RideShare\Broadcasting\DriverLocationUpdatedChannel;

        $this->assertFalse($channel->join($customer, $trip->id),
            'users.id and delivery_men.id are separate sequences and 114 values overlap, so a bare '
            .'id comparison let one person read the other one\'s trip');

        $this->assertTrue($channel->join(\Modules\RideShare\Entities\Rider::find($trip->driver_id), $trip->id));
    }
}
