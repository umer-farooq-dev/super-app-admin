<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Services\User\UserLastLocationService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Pins the `type` filter on `user_last_locations`.
 *
 * `users.id` and `delivery_men.id` are separate sequences over the same numeric range, so a
 * customer and a driver routinely share an id. The table keys on `(user_id, type)` for exactly
 * that reason, and a lookup that drops the type can return the other person's row — which the
 * customer location endpoint then overwrites, flipping a driver's row to `type = customer` and
 * removing them from `nearestAvailableDrivers()` without a trace.
 */
class RideShareLastLocationTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function service(): UserLastLocationService
    {
        return app(UserLastLocationService::class);
    }

    private function sharedId(): int
    {
        $rider = $this->collidingRider();

        $this->driverLocation($rider);

        return (int) $rider->id;
    }

    public function test_a_lookup_without_a_type_can_return_the_other_persons_row(): void
    {
        $shared = $this->sharedId();

        $this->assertSame('rider', $this->service()->forUser($shared)?->type,
            'this is why the type has to be passed');
    }

    public function test_a_customer_lookup_never_sees_a_riders_row(): void
    {
        $shared = $this->sharedId();

        $this->assertNull($this->service()->forUser($shared, 'customer'));
        $this->assertNotNull($this->service()->forUser($shared, 'rider'));
    }

    public function test_the_two_sides_keep_separate_rows(): void
    {
        $shared = $this->sharedId();
        $rider = $this->service()->forUser($shared, 'rider');

        $this->service()->create([
            'user_id' => $shared,
            'type' => 'customer',
            'latitude' => 1.5,
            'longitude' => 2.5,
            'zone_id' => $rider->zone_id,
        ]);

        $this->assertEquals(1.5, $this->service()->forUser($shared, 'customer')->latitude);
        $this->assertEquals($rider->latitude, $this->service()->forUser($shared, 'rider')->latitude,
            'the rider row is untouched');
    }

    public function test_a_second_row_for_the_same_side_is_rejected(): void
    {
        $shared = $this->sharedId();
        $rider = $this->service()->forUser($shared, 'rider');

        $this->expectException(\Illuminate\Database\QueryException::class);

        DB::table('user_last_locations')->insert([
            'user_id' => $shared,
            'type' => 'rider',
            'latitude' => 9,
            'longitude' => 9,
            'zone_id' => $rider->zone_id,
        ]);
    }
}
