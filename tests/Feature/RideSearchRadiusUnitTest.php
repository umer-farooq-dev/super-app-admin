<?php

namespace Tests\Feature;

use App\Services\System\DistanceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RideSearchRadiusUnitTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_service_converts_the_admins_figure_back_to_kilometres(): void
    {
        $distance = app(DistanceService::class);

        if ($distance->unit() === DistanceService::KM) {
            $this->assertSame(5.0, $distance->toKilometres(5), 'on a km install the figure passes through');

            return;
        }

        $this->assertEqualsWithDelta(8.0467, $distance->toKilometres(5), 0.001,
            '5 miles is 8.05 km; the driver search compares against a haversine in kilometres');
    }

    public function test_converting_both_ways_returns_the_original(): void
    {
        $distance = app(DistanceService::class);

        $this->assertEqualsWithDelta(7.0, $distance->convert($distance->toKilometres(7)), 0.01);
    }

    public function test_every_search_radius_reader_converts(): void
    {
        $raw = [];

        foreach ($this->ridesharePhpFiles() as $file) {
            $source = file_get_contents($file);

            if (preg_match("/(?<!toKilometres\()\(float\) \(get_cache\('search_radius'/", $source)) {
                $raw[] = basename($file);
            }
        }

        $this->assertSame([], $raw, 'a raw search_radius is kilometres, but the admin typed the configured unit');
    }

    /** @return list<string> */
    private function ridesharePhpFiles(): array
    {
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/RideShare'))) as $entry) {
            if ($entry->isFile() && str_ends_with($entry->getFilename(), '.php')) {
                $files[] = $entry->getPathname();
            }
        }

        return $files;
    }

    public function test_the_driver_search_no_longer_treats_the_radius_as_kilometres(): void
    {
        foreach ([
            'Modules/RideShare/Http/Controllers/Api/V1/Rider/Ride/RideRequestController.php',
            'Modules/RideShare/Http/Controllers/Api/V1/Customer/Ride/RideRequestController.php',
            'Modules/RideShare/Services/Ride/RideRequestService.php',
        ] as $file) {
            $source = file_get_contents(base_path($file));

            $this->assertStringContainsString('toKilometres(get_cache(\'search_radius\')', $source,
                "{$file}: the admin enters the radius in the configured unit, but the haversine is in km");
        }
    }
}
