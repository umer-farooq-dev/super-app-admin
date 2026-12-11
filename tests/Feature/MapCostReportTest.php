<?php

namespace Tests\Feature;

use App\Events\MapApiCalled;
use App\Listeners\System\RecordMapApiUsage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MapCostReportTest extends TestCase
{
    use DatabaseTransactions;

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        // The same path the suite redirects the channel to, so this test reads what the listener
        // under test actually wrote rather than whatever is in the real ledger.
        $this->logFile = str_replace(
            '.log',
            '-'.now()->format('Y-m-d').'.log',
            self::costLogPath('map-usage'),
        );

        if (File::exists($this->logFile)) {
            File::move($this->logFile, $this->logFile.'.testbak');
        }
    }

    protected function tearDown(): void
    {
        File::delete($this->logFile);

        if (File::exists($this->logFile.'.testbak')) {
            File::move($this->logFile.'.testbak', $this->logFile);
        }

        parent::tearDown();
    }

    private function write(array $entries): void
    {
        $lines = array_map(
            fn (array $entry) => '['.now()->toDateTimeString().'] local.INFO: '
                .($entry['api'] ?? null ? 'map_api_call ' : 'route_lookup ')
                .json_encode($entry),
            $entries,
        );

        File::put($this->logFile, implode(PHP_EOL, $lines).PHP_EOL);
    }

    private function route(array $overrides = []): array
    {
        return $overrides + [
            'provider' => 'google',
            'scope' => 'rider_navigation:ride:77:v1',
            'purpose' => 'rider_navigation',
            'ride_request_id' => '77',
            'customer_id' => 501,
            'travel_mode' => 'DRIVE',
            'with_steps' => true,
            'billed' => true,
            'error' => null,
        ];
    }

    private function places(array $overrides = []): array
    {
        return $overrides + [
            'api' => 'place_autocomplete',
            'billed' => true,
            'error' => null,
            'module_id' => 4,
            'customer_id' => 501,
            'actor' => 'customer',
        ];
    }

    public function test_the_overall_report_counts_the_places_endpoints_too(): void
    {
        $this->write([
            $this->route(),
            $this->route(['billed' => false]),
            $this->places(),
            $this->places(['api' => 'geocode']),
        ]);

        $rendered = $this->renderedReport(['--days' => 1]);

        $this->assertStringContainsString('place_autocomplete', $rendered,
            'keying the log reader off {"provider" skipped every places call, which is the half of '
            .'the bill this report exists to show');
        $this->assertStringContainsString('geocode', $rendered);
        $this->assertMatchesRegularExpression('/map calls\s*\|\s*4/', $rendered);
        $this->assertMatchesRegularExpression('/billed\s*\|\s*3/', $rendered);
    }

    public function test_one_ride_can_be_costed_on_its_own(): void
    {
        $this->write([
            $this->route(),
            $this->route(['scope' => 'rider_navigation:ride:77:v2', 'billed' => false]),
            $this->route(['scope' => 'customer_tracking:ride:77:v2', 'purpose' => 'customer_tracking']),
            $this->route(['scope' => 'bid_accept:ride:77:v1', 'purpose' => 'bid_accept']),
            $this->route(['scope' => 'rider_navigation:ride:99:v1', 'ride_request_id' => '99']),
        ]);

        $rendered = $this->renderedReport(['--days' => 1, '--ride' => '77']);

        $this->assertStringContainsString('Ride 77', $rendered);
        $this->assertMatchesRegularExpression('/map calls\s*\|\s*4/', $rendered,
            'the other ride must not leak into this one — that was the original bug class');
        $this->assertMatchesRegularExpression('/billed\s*\|\s*3/', $rendered);
        $this->assertStringContainsString('customer_tracking', $rendered);
        $this->assertStringContainsString('bid_accept', $rendered);
    }

    public function test_search_calls_are_shown_apart_from_the_rides_own_total(): void
    {
        $this->write([
            $this->route(),
            $this->places(),
            $this->places(['api' => 'place_details']),
        ]);

        $rendered = $this->renderedReport(['--days' => 1, '--ride' => '77']);

        $this->assertMatchesRegularExpression('/map calls\s*\|\s*1/', $rendered,
            'autocomplete fires per keystroke across every module, so folding it into one ride\'s '
            .'total would be a guess dressed up as a number');
        $this->assertStringContainsString('not part of the ride total', $rendered);
        $this->assertStringContainsString('place_details', $rendered);
    }

    public function test_a_ride_with_no_recorded_call_says_so_rather_than_printing_zeroes(): void
    {
        $this->write([$this->route()]);

        $rendered = $this->renderedReport(['--days' => 1, '--ride' => '404']);

        $this->assertStringContainsString('No map call is attributed to ride 404', $rendered);
    }

    /**
     * The synthetic fixtures above prove the arithmetic. This proves the reader can parse a line the
     * real logger wrote, which is the part that silently broke before: the parser was keyed to one
     * record's first JSON key.
     */
    public function test_the_report_reads_a_line_the_real_logger_wrote(): void
    {
        app(RecordMapApiUsage::class)->handle(new MapApiCalled(api: 'place_details', fromCache: false));
        app(RecordMapApiUsage::class)->handle(new MapApiCalled(api: 'place_details', fromCache: true));

        $rendered = $this->renderedReport(['--days' => 1]);

        $this->assertMatchesRegularExpression('/map calls\s*\|\s*2/', $rendered);
        $this->assertMatchesRegularExpression('/billed\s*\|\s*1/', $rendered);
        $this->assertStringContainsString('place_details', $rendered);
    }

    private function renderedReport(array $options): string
    {
        Artisan::call('rideshare:map-usage', $options);

        return Artisan::output();
    }
}
