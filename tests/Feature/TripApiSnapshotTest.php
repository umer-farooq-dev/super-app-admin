<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideRequest;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class TripApiSnapshotTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    public function test_snapshot(): void
    {
        $m = DB::table('modules')->where('module_type', 'ride-share')->value('id');
        $zone = DB::table('zones')->value('id');
        $out = [];
        $failed = 0;

        foreach ([
            ['current_status' => 'completed', 'payment_status' => 'paid'],
            ['current_status' => 'cancelled', 'cancelled_by' => 'customer', 'cancellation_fee' => 100],
            ['current_status' => 'ongoing', 'payment_status' => 'unpaid'],
            ['current_status' => 'accepted', 'driver_id' => null],
            ['current_status' => 'completed', 'tips' => 25, 'discount_amount' => 40, 'coupon_amount' => 10],
            ['current_status' => 'completed', 'type' => 'parcel'],
        ] as $shape) {
            $this->rideWithLedger($shape);
        }

        $trips = RideRequest::query()->orderBy('id')->limit(30)->get(['id', 'customer_id']);

        foreach ($trips as $trip) {
            $user = User::find($trip->customer_id);
            if (! $user) { continue; }

            $r = $this->actingAs($user, 'api')
                ->withHeaders(['zoneId' => json_encode([$zone]), 'moduleId' => $m, 'Accept' => 'application/json'])
                ->getJson('/api/v1/rideshare/customer/ride/details/'.$trip->id);

            if ($r->getStatusCode() !== 200) {
                $failed++;
                if ($failed === 1) {
                    $e = $r->baseResponse->exception ?? null;
                    fwrite(STDERR, PHP_EOL.'FIRST FAILURE '.$r->getStatusCode().': '.($e ? get_class($e).' :: '.$e->getMessage() : 'no exception'));
                    if ($e) {
                        foreach (array_slice($e->getTrace(), 0, 12) as $fr) {
                            $file = $fr['file'] ?? '';
                            if (str_contains($file, 'RideShare') || str_contains($file, '/app/')) {
                                fwrite(STDERR, PHP_EOL.'    '.basename($file).':'.($fr['line'] ?? '?').'  '.($fr['function'] ?? ''));
                            }
                        }
                    }
                }
                continue;
            }
            $data = $r->json('content.data') ?? $r->json('content');
            if (is_array($data)) { $out[$trip->id] = $data; }
        }

        $path = getenv('SNAP') ?: '/tmp/trip-snapshot.json';
        file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $keys = [];
        foreach ($out as $row) { $keys = array_unique(array_merge($keys, array_keys($row))); }
        sort($keys);

        fwrite(STDERR, PHP_EOL.'captured '.count($out).' trips, '.$failed.' non-200, '.count($keys).' distinct keys');
        fwrite(STDERR, PHP_EOL.implode(', ', $keys).PHP_EOL);
        $this->assertNotEmpty($out, 'no trip rendered');
    }
}
