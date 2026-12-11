<?php

namespace Tests\Feature;

use App\Services\System\DistanceService;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Routing\RouteResult;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\RideRouteService;
use Tests\TestCase;

/**
 * getRoutes() feeds every fare estimate and both apps' ETA display. It now runs through the
 * LiveTrack library; the payload it hands back must not have moved by a digit.
 */
class RideRoutePayloadTest extends TestCase
{
    /** The arithmetic the helper carried before the package existed. */
    private function legacy(int $distance, int $durationSec, int $trafficSec, ?string $polyline): array
    {
        $convert_to_bike = 1.2;
        $format = fn ($km) => app(DistanceService::class)->format($km);

        return [
            [
                'distance' => (double) round(($distance / 1000), 2),
                'distance_text' => $format($distance / 1000),
                'duration' => number_format((($durationSec / 60) / $convert_to_bike), 2).' min',
                'duration_sec' => (int) ($durationSec / $convert_to_bike),
                'duration_in_traffic_sec' => (int) ($trafficSec / $convert_to_bike),
                'eta_at' => ride_eta_at($durationSec / $convert_to_bike),
                'status' => 'OK',
                'drive_mode' => 'TWO_WHEELER',
                'encoded_polyline' => $polyline,
            ],
            [
                'distance' => (double) round(($distance / 1000), 2),
                'distance_text' => $format($distance / 1000),
                'duration' => number_format(($durationSec / 60), 2).' min',
                'duration_sec' => (int) $durationSec,
                'duration_in_traffic_sec' => (int) $trafficSec,
                'eta_at' => ride_eta_at($durationSec),
                'status' => 'OK',
                'drive_mode' => 'DRIVE',
                'encoded_polyline' => $polyline,
            ],
        ];
    }

    public function test_the_payload_matches_the_arithmetic_it_replaced(): void
    {
        $this->freezeTime();

        $service = app(RideRouteService::class);

        foreach ([
            [8432, 1260, 1520, 'abc_polyline'],
            [100, 100, 100, 'x'],
            [0, 0, 0, null],
            [15000, 37, 41, 'p'],
            [999, 7, 7, 'q'],
        ] as [$meters, $duration, $traffic, $polyline]) {
            $this->assertSame(
                $this->legacy($meters, $duration, $traffic, $polyline),
                $service->shape(new RouteResult($meters, $duration, $traffic, $polyline)),
                "distance {$meters} m, duration {$duration} s: shape, values and key order must all hold"
            );
        }
    }

    public function test_a_failure_still_reads_the_way_callers_expect(): void
    {
        $service = app(RideRouteService::class);

        $this->assertSame(
            ['error' => 'No route found', 'error_code' => 'no_route'],
            $service->shape(RouteResult::failed('no_route')),
        );
        $this->assertSame(
            ['error' => 'API request failed', 'error_code' => 'http_500'],
            $service->shape(RouteResult::failed('http_500')),
        );
        $this->assertSame(
            ['error' => 'API request failed', 'error_code' => 'missing_api_key'],
            $service->shape(RouteResult::failed('missing_api_key')),
            'the caller needs the cause to tell a misconfigured key from an unroutable pair',
        );
    }

    public function test_the_second_identical_request_costs_nothing(): void
    {
        Http::fake(['*' => Http::response(['routes' => [[
            'distanceMeters' => 4321, 'duration' => '600s', 'staticDuration' => '700s',
            'polyline' => ['encodedPolyline' => '_p~iF~ps|U'],
        ]]])]);

        $service = app(RideRouteService::class);
        $origin = [23.7806, 90.4152];
        $destination = [23.7906, 90.4252];

        $first = $service->compute($origin, $destination, scope: 'test-scope');
        $second = $service->compute($origin, $destination, scope: 'test-scope');

        $this->assertSame(4321, $first->distanceMeters);
        $this->assertSame(4321, $second->distanceMeters);
        $this->assertFalse($first->fromCache);
        $this->assertTrue($second->fromCache, 'the whole point of the phase: ask the provider once');

        Http::assertSentCount(1);
    }

    public function test_no_call_asks_google_for_every_field(): void
    {
        Http::fake(['*' => Http::response(['routes' => [[
            'distanceMeters' => 1, 'duration' => '1s', 'polyline' => ['encodedPolyline' => 'a'],
        ]]])]);

        app(RideRouteService::class)->compute([23.1, 90.1], [23.2, 90.2], scope: 'mask-check');

        Http::assertSent(function ($request) {
            $mask = $request->header('X-Goog-FieldMask')[0] ?? '';

            $this->assertNotSame('*', $mask,
                'a wildcard mask bills the most expensive SKU each API offers');

            return true;
        });
    }

    public function test_every_lookup_is_announced_so_the_saving_can_be_counted(): void
    {
        Http::fake(['*' => Http::response(['routes' => [[
            'distanceMeters' => 10, 'duration' => '10s', 'polyline' => ['encodedPolyline' => 'a'],
        ]]])]);

        $billed = 0;
        $cached = 0;

        \Illuminate\Support\Facades\Event::listen(
            \Modules\RideShare\Lib\LiveTrack\Events\RouteLookup::class,
            function (\Modules\RideShare\Lib\LiveTrack\Events\RouteLookup $event) use (&$billed, &$cached) {
                $event->billed() ? $billed++ : $cached++;
            }
        );

        $service = app(RideRouteService::class);

        for ($i = 0; $i < 5; $i++) {
            $service->compute([23.5, 90.5], [23.6, 90.6], scope: 'telemetry');
        }

        $this->assertSame(1, $billed, 'five identical asks, one charge');
        $this->assertSame(4, $cached);
    }

    public function test_the_motorcycle_strategy_is_a_setting_not_a_constant(): void
    {
        $service = app(RideRouteService::class);
        $car = new RouteResult(10000, 1200, 1300, 'car-line');

        config(['livetrack.motorcycle.strategy' => 'approximate']);
        $approximate = $service->shape($car);

        $this->assertSame('TWO_WHEELER', $approximate[0]['drive_mode']);
        $this->assertSame((int) (1200 / 1.2), $approximate[0]['duration_sec'],
            'the default divides the car duration, exactly as this system always has');
        $this->assertSame(10.0, $approximate[0]['distance'], 'and reuses the car distance');

        config(['livetrack.motorcycle.strategy' => 'provider']);
        $bike = new RouteResult(9200, 1050, 1100, 'bike-line');
        $real = $service->shape($car, $bike);

        $this->assertSame(1050, $real[0]['duration_sec'], 'a real motorcycle route keeps its own duration');
        $this->assertSame(9.2, $real[0]['distance'], 'and its own distance');
        $this->assertSame('bike-line', $real[0]['encoded_polyline']);

        $this->assertSame(1200, $real[1]['duration_sec'], 'the car entry is untouched either way');
    }

    public function test_the_divisor_itself_is_configurable(): void
    {
        config(['livetrack.motorcycle.strategy' => 'approximate', 'livetrack.motorcycle.duration_divisor' => 1.5]);

        $shaped = app(RideRouteService::class)->shape(new RouteResult(1000, 600, 600, 'x'));

        $this->assertSame(400, $shaped[0]['duration_sec'],
            '1.2 was a magic number in the middle of a fare calculation; a different city may want a different one');
    }

    public function test_no_second_call_is_made_unless_the_strategy_asks_for_one(): void
    {
        Http::fake(['*' => Http::response(['routes' => [[
            'distanceMeters' => 5, 'duration' => '5s', 'polyline' => ['encodedPolyline' => 'a'],
        ]]])]);

        config(['livetrack.motorcycle.strategy' => 'approximate']);

        $this->assertNull(
            app(RideRouteService::class)->motorcycleRoute([23.1, 90.1], [23.2, 90.2], scope: 'strategy-off'),
            'the default must never buy a second route'
        );

        Http::assertNothingSent();
    }

    public function test_two_rides_that_differ_only_by_their_stops_do_not_share_a_route(): void
    {
        Http::fake(['*' => Http::response(['routes' => [[
            'distanceMeters' => 4321, 'duration' => '600s', 'staticDuration' => '700s',
            'polyline' => ['encodedPolyline' => '_p~iF~ps|U'],
        ]]])]);

        $service = app(RideRouteService::class);
        $origin = [23.7806, 90.4152];
        $destination = [23.7906, 90.4252];

        $service->compute($origin, $destination, [[23.7850, 90.4200]], scope: 'stops-scope');
        $service->compute($origin, $destination, [[23.7999, 90.4399]], scope: 'stops-scope');

        Http::assertSentCount(2);
    }

    public function test_a_ride_hands_its_stops_to_the_route_call(): void
    {
        $ride = new RideRequest;
        $ride->stops = [
            ['coordinates' => [23.785, 90.42], 'address' => 'first', 'is_reached' => false],
            ['coordinates' => [23.79, 90.425], 'address' => 'second', 'is_reached' => false],
        ];

        $this->assertSame([[23.785, 90.42], [23.79, 90.425]], $ride->intermediateRoutePoints(),
            'reading the dropped intermediate_coordinates column sent every ride an empty waypoint list');

        $empty = new RideRequest;

        $this->assertSame([], $empty->intermediateRoutePoints());
    }
}
