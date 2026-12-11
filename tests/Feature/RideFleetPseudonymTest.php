<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\UserLastLocation;
use Modules\RideShare\Http\Resources\User\NearbyDriverResource;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideFleetPseudonymTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function location(): UserLastLocation
    {
        return $this->driverLocation();
    }

    private function idSeenBy(User $viewer, UserLastLocation $location): int
    {
        $this->actingAs($viewer, 'api');

        return NearbyDriverResource::make($location)->toArray(request())['user_id'];
    }

    public function test_the_fleet_list_does_not_name_the_driver(): void
    {
        $location = $this->location();
        $viewer = User::firstOrFail();

        $this->assertNotSame((int) $location->user_id, $this->idSeenBy($viewer, $location),
            'a stable real id lets anyone follow a named driver across polls');
    }

    public function test_one_customer_sees_the_same_driver_under_the_same_id(): void
    {
        $location = $this->location();
        $viewer = User::firstOrFail();

        $this->assertSame($this->idSeenBy($viewer, $location), $this->idSeenBy($viewer, $location),
            'the marker has to stay put between polls or the map flickers');
    }

    public function test_two_customers_see_the_same_driver_under_different_ids(): void
    {
        $location = $this->location();
        $one = User::firstOrFail();
        $two = User::where('id', '!=', $one->id)->firstOrFail();

        $this->assertNotSame($this->idSeenBy($one, $location), $this->idSeenBy($two, $location),
            'a shared pseudonym would let two accounts correlate and rebuild the fleet');
    }

    public function test_the_payload_shape_is_unchanged(): void
    {
        $location = $this->location();
        $this->actingAs(User::firstOrFail(), 'api');

        $this->assertSame(
            ['user_id', 'type', 'latitude', 'longitude', 'zone_id', 'category'],
            array_keys(NearbyDriverResource::make($location)->toArray(request())),
            'the customer app reads these keys; only user_id changes value, never the shape'
        );
    }
}
