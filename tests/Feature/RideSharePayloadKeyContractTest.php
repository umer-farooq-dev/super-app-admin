<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\RideRequestDriver;
use Modules\RideShare\Entities\UserLastLocation;
use Modules\RideShare\Http\Resources\Ride\FareBiddingResource;
use Modules\RideShare\Http\Resources\User\NearbyDriverResource;
use Tests\TestCase;

/**
 * The API snapshot can only pin an endpoint that has rows to render. `bidding-list` and
 * `drivers-near-me` both return an empty list on this database, so a removed key there is invisible
 * to it. These assert the key set on the resource itself, which needs no rows.
 */
class RideSharePayloadKeyContractTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_bidding_payload_keys_are_frozen(): void
    {
        $this->assertSame([
            'id',
            'ride_requests_id',
            'driver',
            'ride_request',
            'customer',
            'bid_fare',
            'customer_avg_rating',
            'driver_avg_rating',
            'is_ignored',
        ], array_keys(FareBiddingResource::make(new RideRequestDriver)->toArray(request())));
    }

    public function test_the_fleet_payload_keys_are_frozen(): void
    {
        $this->assertSame([
            'user_id',
            'type',
            'latitude',
            'longitude',
            'zone_id',
            'category',
        ], array_keys(NearbyDriverResource::make(new UserLastLocation(['type' => 'customer']))->toArray(request())));
    }
}
