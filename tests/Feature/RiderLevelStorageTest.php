<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RideShare\Entities\Rider;
use Modules\RideShare\Entities\UserLevel;
use Tests\TestCase;

class RiderLevelStorageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_level_lives_on_rider_details_not_delivery_men(): void
    {
        $this->assertTrue(
            Schema::hasColumn('rider_details', 'user_level_id'),
            'rider_details is the module\'s own table and is where a driver level belongs'
        );

        $this->assertFalse(
            Schema::hasColumn('delivery_men', 'user_level_id'),
            'delivery_men is a CORE table; a module column on it breaks core running without the addon'
        );
    }

    public function test_the_level_relation_resolves_through_rider_details(): void
    {
        $row = DB::table('rider_details')->whereNotNull('user_level_id')->first();

        $this->assertNotNull($row, 'no rider carries a level to check');

        $rider = Rider::findOrFail($row->user_id);

        $this->assertNotNull($rider->level, 'DeliveryMan::level must resolve through rider_details');
        $this->assertSame((int) $row->user_level_id, (int) $rider->level->id);
        $this->assertSame((int) $row->user_level_id, (int) $rider->user_level_id);
    }

    public function test_the_level_roster_counts_its_riders(): void
    {
        $row = DB::table('rider_details')->whereNotNull('user_level_id')->first();
        $expected = DB::table('rider_details')
            ->where('user_level_id', $row->user_level_id)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('delivery_men')
                ->whereColumn('delivery_men.id', 'rider_details.user_id'))
            ->count();

        $level = UserLevel::withCount('users')->findOrFail($row->user_level_id);

        $this->assertSame($expected, $level->users_count,
            'UserLevel::users drives the rider-level admin screen; it must count through rider_details');
    }

    public function test_the_dm_profile_payload_keeps_its_rider_level_key(): void
    {
        $row = DB::table('rider_details')->whereNotNull('user_level_id')->first();

        $rider = DB::table('delivery_men')->where('id', $row->user_id)->first();

        $this->assertNotNull($rider, 'no rider row behind the levelled rider_details row');

        DB::table('delivery_men')->where('id', $rider->id)->update([
            'is_delivery' => 1,
            'auth_token' => $rider->auth_token ?: 'rider-level-probe-token',
        ]);

        $token = DB::table('delivery_men')->where('id', $rider->id)->value('auth_token');

        $body = $this->getJson('/api/v1/delivery-man/profile?token='.$token)->assertOk()->json();

        $payload = data_get($body, 'content') ?? $body;

        $this->assertArrayHasKey('rider_level', $payload,
            'the shipped DM app reads rider_level; the key must survive the column move');
        $this->assertSame((int) $row->user_level_id, (int) data_get($payload, 'rider_level.id'),
            'rider_level must now be resolved through rider_details');
    }

    public function test_no_rider_points_at_a_level_that_does_not_exist(): void
    {
        $orphans = DB::table('rider_details')
            ->whereNotNull('user_level_id')
            ->whereNotIn('user_level_id', DB::table('user_levels')->pluck('id'))
            ->count();

        $this->assertSame(0, $orphans, 'the backfill left a rider_details row pointing at a missing user_level');
    }

    public function test_every_driver_that_had_a_level_still_has_one(): void
    {
        $this->assertGreaterThanOrEqual(44, DB::table('rider_details')->whereNotNull('user_level_id')->count(),
            '44 drivers carried a level on delivery_men before the move, so none may have been lost. '
            .'Greater-than, not equal: a rider registering afterwards legitimately adds a row, and an '
            .'exact count re-breaks every time one does.');
    }
}
