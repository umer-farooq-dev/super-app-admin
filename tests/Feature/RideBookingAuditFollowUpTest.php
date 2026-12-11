<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RideShare\Entities\RideRequest;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideBookingAuditFollowUpTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function trip(): RideRequest
    {
        return $this->ride();
    }

    public function test_a_driver_cannot_bill_a_route_lookup_for_a_trip_that_is_not_theirs(): void
    {
        $trip = $this->trip();
        $other = DeliveryMan::withoutGlobalScopes()
            ->where('is_ride', 1)->where('id', '!=', $trip->driver_id)->firstOrFail();

        $token = 'audit-followup-token';
        DB::table('delivery_men')->where('id', $other->id)->update(['auth_token' => $token]);

        $this->postJson('/api/v1/rideshare/rider/ride/get-routes', [
            'token' => $token,
            'ride_request_id' => $trip->id,
        ])->assertStatus(404)
            ->assertJsonPath('identical_code', 'default_404')
            ->assertJsonPath('errors.0.code', 'trip_request_404');
    }

    public function test_a_bad_token_is_a_different_rejection_from_the_ownership_guard(): void
    {
        $trip = $this->trip();

        $this->postJson('/api/v1/rideshare/rider/ride/get-routes', [
            'token' => 'not-a-real-token',
            'ride_request_id' => $trip->id,
        ])->assertStatus(401);
    }

    public function test_rider_vehicle_ref_id_is_unique_at_the_database_level(): void
    {
        $unique = collect(DB::select('show index from rider_vehicles'))
            ->first(fn ($i) => $i->Column_name === 'ref_id' && (int) $i->Non_unique === 0);

        $this->assertNotNull($unique, 'rider_vehicles.ref_id has no unique index, so a collision is silent');
    }

    public function test_a_ride_is_identified_by_its_auto_increment_id_alone(): void
    {
        $this->assertFalse(
            Schema::hasColumn('ride_requests', 'ref_id'),
            'ref_id is gone: a hand-rolled max()+1 reference cannot collide if it does not exist',
        );

        $auto = collect(DB::select('show create table ride_requests'))->first();

        preg_match('/AUTO_INCREMENT=(\d+)/', implode(' ', (array) $auto), $matches);

        $this->assertGreaterThanOrEqual(
            100000,
            (int) ($matches[1] ?? 0),
            'ride ids are seeded at 100000, the same as trips and service_bookings',
        );
    }

    public function test_the_fleet_endpoint_requires_a_token_and_is_rate_limited(): void
    {
        $route = collect(app('router')->getRoutes())
            ->first(fn ($r) => str_contains($r->uri(), 'drivers-near-me'));

        $this->assertContains('throttle:livetrack-fleet', $route->gatherMiddleware());
        $this->assertContains('auth:api', $route->gatherMiddleware());
        $this->assertNotContains('auth:api', $route->excludedMiddleware());
    }

    public function test_the_fleet_endpoint_turns_anonymous_callers_away(): void
    {
        $this->getJson('/api/v1/rideshare/customer/drivers-near-me?latitude=23.8&longitude=90.4', [
            'zoneId' => (string) DB::table('zones')->value('id'),
            'moduleId' => (string) DB::table('modules')->where('module_type', 'ride-share')->value('id'),
        ])->assertStatus(401);
    }

    public function test_time_tracking_stays_reachable_by_get(): void
    {
        $methods = collect(app('router')->getRoutes())
            ->filter(fn ($r) => str_ends_with($r->uri(), 'rider/time-tracking'))
            ->flatMap(fn ($r) => $r->methods())
            ->unique();

        $this->assertTrue(
            $methods->contains('GET'),
            'the shipped rider app calls this with GET on every home load; POST-only answers 405',
        );
    }
}
