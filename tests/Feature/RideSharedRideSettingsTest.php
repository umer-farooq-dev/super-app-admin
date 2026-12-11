<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RideSharedRideSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private const KEYS = [
        'shared_ride_max_additional_pickup_distance',
        'shared_ride_min_route_overlap_percent',
        'shared_ride_max_pickup_wait_minutes',
    ];

    private function asAdmin(): static
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ]);
    }

    private function saved(string $key): ?string
    {
        return DB::table('data_settings')->where('key', $key)->value('value');
    }

    public function test_the_shared_rides_tab_renders(): void
    {
        $this->asAdmin()
            ->get(route('admin.business-settings.ride-fare.shared-rides'))
            ->assertStatus(200)
            ->assertSee('shared_ride_max_additional_pickup_distance', false)
            ->assertSee('shared_ride_min_route_overlap_percent', false)
            ->assertSee('shared_ride_max_pickup_wait_minutes', false);
    }

    public function test_the_thresholds_round_trip(): void
    {
        $this->asAdmin()->post(
            route('admin.business-settings.ride-fare.store').'?type='.SHARED_RIDE_SETTINGS,
            [
                'type' => SHARED_RIDE_SETTINGS,
                'shared_ride_max_additional_pickup_distance' => 2.5,
                'shared_ride_min_route_overlap_percent' => 60,
                'shared_ride_max_pickup_wait_minutes' => 5,
            ]
        )->assertRedirect();

        $this->assertSame('2.5', (string) $this->saved('shared_ride_max_additional_pickup_distance'));
        $this->assertSame('60', (string) $this->saved('shared_ride_min_route_overlap_percent'));
        $this->assertSame('5', (string) $this->saved('shared_ride_max_pickup_wait_minutes'));

        $this->asAdmin()
            ->get(route('admin.business-settings.ride-fare.shared-rides'))
            ->assertStatus(200)
            ->assertSee('value="2.5"', false)
            ->assertSee('value="60"', false);
    }

    public function test_an_overlap_over_one_hundred_percent_is_refused(): void
    {
        $this->asAdmin()->post(
            route('admin.business-settings.ride-fare.store').'?type='.SHARED_RIDE_SETTINGS,
            [
                'type' => SHARED_RIDE_SETTINGS,
                'shared_ride_max_additional_pickup_distance' => 2,
                'shared_ride_min_route_overlap_percent' => 150,
                'shared_ride_max_pickup_wait_minutes' => 5,
            ]
        )->assertSessionHasErrors('shared_ride_min_route_overlap_percent');
    }

    public function test_a_two_thousand_kilometre_detour_is_refused(): void
    {
        $this->asAdmin()->post(
            route('admin.business-settings.ride-fare.store').'?type='.SHARED_RIDE_SETTINGS,
            [
                'type' => SHARED_RIDE_SETTINGS,
                'shared_ride_max_additional_pickup_distance' => 2000,
                'shared_ride_min_route_overlap_percent' => 60,
                'shared_ride_max_pickup_wait_minutes' => 5,
            ]
        )->assertSessionHasErrors('shared_ride_max_additional_pickup_distance');
    }
}
