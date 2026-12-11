<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Services\Ride\SharedRideMatchService;
use Modules\RideShare\Support\BusinessConfigCache;
use Tests\TestCase;

/**
 * The shared ride form offers three thresholds and nothing else.
 *
 * Every field on this screen gates matching, so an extra one is not a cosmetic surplus: a saved
 * value goes on deciding which passengers are merged, with no obvious way back. The count is
 * asserted rather than the three names alone, which is what catches a fourth input being added.
 */
class SharedRideSettingsPageTest extends TestCase
{
    use DatabaseTransactions;

    private const KEYS = [
        'shared_ride_max_additional_pickup_distance',
        'shared_ride_min_route_overlap_percent',
        'shared_ride_max_pickup_wait_minutes',
    ];

    protected function tearDown(): void
    {
        BusinessConfigCache::flush();

        parent::tearDown();
    }

    private function asAdmin(): static
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ]);
    }

    private function page(): string
    {
        return $this->asAdmin()
            ->get(route('admin.business-settings.ride-fare.shared-rides'))
            ->assertStatus(200)
            ->getContent();
    }

    public function test_the_page_carries_exactly_the_three_matching_thresholds(): void
    {
        $page = $this->page();

        preg_match_all('/name="(shared_ride_[a-z_]+)"/', $page, $matches);
        $fields = array_values(array_unique($matches[1]));
        sort($fields);

        $expected = self::KEYS;
        sort($expected);

        $this->assertSame($expected, $fields, 'this screen takes the three matching thresholds and nothing else');
    }

    public function test_the_page_follows_the_approved_layout(): void
    {
        $page = $this->page();

        foreach ([
            'Shared Trip Matching Thresholds',
            'Setup Additional Pickup Distance',
            'Setup Route Overlap Percentage',
            'Setup Pickup Time',
            // The lang file renders this one as "Save information"; the rest of the panel's save
            // buttons read the same, so the mock's title case is not followed here on purpose.
            'Save information',
        ] as $copy) {
            $this->assertStringContainsString($copy, $page, $copy.' is part of the approved design');
        }

        $this->assertStringContainsString('srs-panel', $page, 'the thresholds sit in the grouped panels');
    }

    public function test_saving_the_three_thresholds_is_what_the_matcher_reads(): void
    {
        $this->asAdmin()->post(
            route('admin.business-settings.ride-fare.store').'?type='.SHARED_RIDE_SETTINGS,
            [
                'type' => SHARED_RIDE_SETTINGS,
                'shared_ride_max_additional_pickup_distance' => 3,
                'shared_ride_min_route_overlap_percent' => 55,
                'shared_ride_max_pickup_wait_minutes' => 20,
            ],
        )->assertRedirect();

        BusinessConfigCache::flush();

        $thresholds = app(SharedRideMatchService::class)->matchingThresholds();

        $this->assertSame(3.0, round($thresholds['max_detour_km'], 2));
        $this->assertSame(55.0, $thresholds['min_overlap_percent']);
        $this->assertSame(['max_detour_km', 'min_overlap_percent'], array_keys($thresholds),
            'matching is governed only by the shared ride settings');
    }

    public function test_the_carrier_head_start_is_a_constant_now_that_the_form_cannot_set_it(): void
    {
        $this->assertDatabaseMissing('data_settings', [
            'key' => 'shared_ride_carrier_head_start_seconds',
            'type' => 'ride_share_business_settings',
        ]);

        $this->assertStringNotContainsString('shared_ride_carrier_head_start_seconds', $this->page());
    }
}
