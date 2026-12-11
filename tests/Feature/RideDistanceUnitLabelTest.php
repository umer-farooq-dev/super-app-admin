<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\System\DistanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideFare;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideDistanceUnitLabelTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function asAdmin(): static
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ]);
    }

    private function unit(): string
    {
        return app(DistanceService::class)->unitLabel();
    }

    public function test_no_ride_share_blade_hardcodes_a_distance_unit(): void
    {
        $offenders = [];

        foreach (glob(base_path('Modules/RideShare/Resources/views/**/*.blade.php'), GLOB_BRACE) ?: [] as $file) {
            $offenders = array_merge($offenders, $this->scan($file));
        }

        foreach ($this->bladesUnder(base_path('Modules/RideShare/Resources/views')) as $file) {
            $offenders = array_merge($offenders, $this->scan($file));
        }

        $this->assertSame([], array_values(array_unique($offenders)),
            'these print a fixed unit, so they read "km" on a miles install');
    }

    /** @return list<string> */
    private function scan(string $file): array
    {
        $source = file_get_contents($file);
        $hits = [];

        foreach (["translate('messages.Km')", "translate('kilometers')", 'each kilometer'] as $needle) {
            if (str_contains($source, $needle)) {
                $hits[] = basename($file).' => '.$needle;
            }
        }

        return $hits;
    }

    /** @return list<string> */
    private function bladesUnder(string $dir): array
    {
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir)) as $entry) {
            if ($entry->isFile() && str_ends_with($entry->getFilename(), '.blade.php')) {
                $files[] = $entry->getPathname();
            }
        }

        return $files;
    }

    public function test_the_shared_ride_settings_page_prints_the_configured_unit(): void
    {
        $this->asAdmin()
            ->get(route('admin.business-settings.ride-fare.shared-rides'))
            ->assertStatus(200)
            ->assertSee('Maximum Additional Pickup Distance ('.$this->unit().')', false);
    }

    public function test_the_invoice_prints_a_converted_distance_not_raw_kilometres(): void
    {
        $trip = $this->ride(['actual_distance' => 16, 'estimated_distance' => 16]);

        $this->assertSame(app(DistanceService::class)->format(16), $trip->actual_distance_label,
            '16 stored kilometres must print in the configured unit');

        $invoice = file_get_contents(base_path('Modules/RideShare/Resources/views/admin/trip-management/invoice.blade.php'));

        $this->assertStringContainsString('actual_distance_label', $invoice);
        $this->assertStringNotContainsString("{{\$data->actual_distance}}", $invoice,
            'the invoice renders to PDF, so this is asserted on the template: a raw figure here is kilometres labelled whatever the blade says');
    }

    public function test_the_fare_form_labels_follow_the_setting(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();

        $this->asAdmin()
            ->get(route('admin.ride-share.fare.trip.create', $fare->zone_id))
            ->assertStatus(200)
            ->assertSee('Added to the base fare for every '.$this->unit(), false);
    }
}
