<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RidePortSweepTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    public function test_no_ride_endpoint_answers_5xx(): void
    {
        $zone = (string) DB::table('zones')->value('id');
        $module = (string) DB::table('modules')->where('module_type', 'ride-share')->value('id');
        $headers = ['zoneId' => $zone, 'moduleId' => $module];

        $ride = $this->ride(['current_status' => 'ongoing']);
        $customer = User::find($ride->customer_id);
        $driver = DeliveryMan::withoutGlobalScopes()->find($ride->driver_id);
        $token = 'port-sweep-token';
        DB::table('delivery_men')->where('id', $driver->id)->update(['auth_token' => $token]);

        $customerCases = [
            ['GET', 'customer/ride/ride-resume-status', []],
            ['GET', 'customer/ride/list-running', ['limit' => 5, 'offset' => 1]],
            ['GET', 'customer/ride/list-history', ['limit' => 5, 'offset' => 1]],
            ['GET', 'customer/ride/details/'.$ride->id, []],
            ['GET', 'customer/ride/bidding-list/'.$ride->id, ['limit' => 5, 'offset' => 1]],
            ['GET', 'customer/drivers-near-me', ['latitude' => 23.81, 'longitude' => 90.41]],
            ['DELETE', 'customer/ride/delete', ['ride_request_id' => $ride->id]],
            ['PUT', 'customer/ride/ignore-bidding', ['bidding_id' => 1]],
            ['PUT', 'customer/ride/update-status/'.$ride->id, ['status' => 'cancelled']],
        ];

        $riderCases = [
            ['GET', 'rider/ride/all-ride-list', []],
            ['GET', 'rider/ride/list', ['limit' => 5, 'offset' => 1]],
            ['GET', 'rider/ride/details/'.$ride->id, []],
            ['GET', 'rider/ride/details/'.$ride->id, ['type' => 'overview']],
            ['GET', 'rider/ride/pending-ride-list', ['limit' => 5, 'offset' => 1]],
            ['GET', 'rider/ride/overview', ['filter' => 'today']],
            ['GET', 'rider/ride/overview', []],
            ['GET', 'rider/ride/last-ride-details', []],
            ['PUT', 'rider/ride/arrival-time', ['ride_request_id' => $ride->id]],
            ['PUT', 'rider/ride/coordinate-arrival', ['ride_request_id' => $ride->id, 'is_reached' => 'destination']],
            ['PUT', 'rider/ride/idle-time', ['ride_request_id' => $ride->id, 'idle_min' => 2.5]],
            ['POST', 'rider/ride/match-otp', ['ride_request_id' => $ride->id, 'otp' => '0000']],
            ['POST', 'rider/ride/bid', ['ride_request_id' => $ride->id, 'bid_fare' => 100]],
            ['PUT', 'rider/ride/update-status', ['ride_request_id' => $ride->id, 'status' => 'completed']],
            ['POST', 'rider/ride/trip-action', ['ride_request_id' => $ride->id, 'action' => 'rejected']],
            ['GET', 'rider/ride/pending-ride-list', []],
        ];

        $bad = [];
        $seen = [];

        foreach ($customerCases as [$verb, $uri, $params]) {
            $r = $this->actingAs($customer, 'api')->json($verb, '/api/v1/rideshare/'.$uri, $params, $headers);
            $seen[] = sprintf('%-6s %-46s %d', $verb, $uri, $r->status());
            if ($r->status() >= 500) {
                $bad[] = sprintf('%s %s -> %d %s', $verb, $uri, $r->status(), substr((string) $r->getContent(), 0, 200));
            }
        }

        foreach ($riderCases as [$verb, $uri, $params]) {
            $r = $this->json($verb, '/api/v1/rideshare/'.$uri, $params + ['token' => $token], $headers);
            $seen[] = sprintf('%-6s %-46s %d', $verb, $uri, $r->status());
            if ($r->status() >= 500) {
                $bad[] = sprintf('%s %s -> %d %s', $verb, $uri, $r->status(), substr((string) $r->getContent(), 0, 200));
            }
        }

        $this->assertSame([], $bad, "5xx on:\n".implode("\n", $bad));
    }
}
