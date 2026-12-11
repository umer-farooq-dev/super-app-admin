<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\UserLastLocation;
use Modules\RideShare\Services\User\UserLastLocationService;
use Tests\TestCase;

/**
 * A driver pings every few seconds for a whole trip. The read half of a read-then-update bought
 * nothing, because the row is keyed by user and type.
 */
class RideLocationUpsertTest extends TestCase
{
    use DatabaseTransactions;

    private ?int $zoneId = null;

    private function payload(float $latitude): array
    {
        // Resolved once: looking it up inside the payload would put a query inside the measurement.
        $this->zoneId ??= DB::table('zones')->value('id');

        return [
            'type' => 'rider',
            'latitude' => $latitude,
            'longitude' => 90.4152,
            'zone_id' => $this->zoneId,
        ];
    }

    public function test_a_ping_costs_one_query_less_than_it_did(): void
    {
        $service = app(UserLastLocationService::class);
        $userId = DB::table('delivery_men')->value('id');

        $service->upsertFor($userId, 'rider', $this->payload(23.7800));

        $ping = $this->payload(23.7810);
        $again = $this->payload(23.7820);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $service->upsertFor($userId, 'rider', $ping);
        $upsert = count(DB::getQueryLog());

        DB::flushQueryLog();
        $last = $service->forUser($userId, 'rider');
        $last ? $service->update($last->id, $again) : $service->create($again);
        $readThenUpdate = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(2, $upsert, 'a lookup and a write, nothing else');
        $this->assertSame(3, $readThenUpdate,
            'the path this replaces read the row, then read it again inside update() before writing');

        // ~555 pings on a 37-minute ride at 4 s, so one query each is worth having.
        $this->assertLessThan($readThenUpdate, $upsert);
    }

    public function test_the_first_ping_creates_and_the_next_updates_the_same_row(): void
    {
        $service = app(UserLastLocationService::class);
        $userId = DB::table('delivery_men')->orderByDesc('id')->value('id');

        UserLastLocation::where('user_id', $userId)->where('type', 'rider')->delete();

        $created = $service->upsertFor($userId, 'rider', $this->payload(23.7800));
        $updated = $service->upsertFor($userId, 'rider', $this->payload(23.7900));

        $this->assertSame($created->id, $updated->id, 'one row per driver, not one per ping');
        $this->assertSame(1, UserLastLocation::where('user_id', $userId)->where('type', 'rider')->count());
        $this->assertEqualsWithDelta(23.7900, (float) $updated->latitude, 0.0001);
    }

    public function test_a_customer_and_a_driver_keep_separate_rows(): void
    {
        $service = app(UserLastLocationService::class);
        $id = DB::table('delivery_men')->value('id');

        $rider = $service->upsertFor($id, 'rider', $this->payload(23.7800));
        $customer = $service->upsertFor($id, 'customer', ['type' => 'customer'] + $this->payload(23.7800));

        $this->assertNotSame($rider->id, $customer->id,
            'the key is user and type together; collapsing them would have one overwrite the other');
    }
}
