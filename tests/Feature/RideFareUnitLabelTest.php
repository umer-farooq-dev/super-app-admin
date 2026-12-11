<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Services\System\DistanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RideFareUnitLabelTest extends TestCase
{
    use DatabaseTransactions;

    private function withUnit(string $unit): string
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'distance_unit'], ['value' => $unit]);
        Helpers::clearBusinessSettingsCache();
        app(DistanceService::class)->forgetUnit();

        return app(DistanceService::class)->unitLabel();
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        app(DistanceService::class)->forgetUnit();

        parent::tearDown();
    }

    public function test_the_unit_label_follows_the_configured_distance_unit(): void
    {
        foreach (['km', 'mi'] as $unit) {
            $this->assertSame($unit, $this->withUnit($unit));
        }
    }

    public function test_the_view_does_not_hard_code_a_distance_unit(): void
    {
        $blade = file_get_contents(
            base_path('Modules/RideShare/Resources/views/admin/fare-management/trip/create.blade.php')
        );

        preg_match("/'name' => 'base_fare_per_km',.*?\],/s", $blade, $m);
        $line = $m[0] ?? '';

        $this->assertStringContainsString('$distanceUnitLabel', $line);

        foreach (['kilometre', 'kilometer', 'per-km', 'per-mi', 'mile'] as $literal) {
            $this->assertStringNotContainsString($literal, strtolower($line),
                "the fare label must not hard-code \"$literal\"");
        }
    }

    public function test_the_view_is_given_the_unit_label(): void
    {
        $provider = file_get_contents(app_path('Providers/AppServiceProvider.php'));

        $this->assertStringContainsString(
            "'ride-share::admin.fare-management.trip.create'",
            $provider,
            'the view composer must still share $distanceUnitLabel with this view',
        );
    }
}
