<?php

namespace Tests\Feature;

use App\Events\MapApiCalled;
use App\Listeners\System\RecordMapApiUsage;
use App\Services\System\MapService;
use App\Support\Cache\ApiCache;
use App\Models\User;
use Modules\RideShare\Entities\RiderDetail;
use Modules\RideShare\Entities\RideRequestDriver;
use Modules\RideShare\Services\Ride\SafetyAlertService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\RideShare\Lib\LiveTrack\Events\RouteLookup;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class MapApiUsageLogTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function maps(): MapService
    {
        return app(MapService::class);
    }

    private function recorded(): array
    {
        return collect(Event::dispatched(MapApiCalled::class))
            ->map(fn (array $pair) => [$pair[0]->api, $pair[0]->billed(), $pair[0]->error])
            ->all();
    }

    public function test_a_paid_geocode_is_recorded_as_billed(): void
    {
        Event::fake([MapApiCalled::class]);
        Http::fake(['maps.googleapis.com/*' => Http::response([
            'status' => 'OK',
            'results' => [['formatted_address' => 'Gulshan, Dhaka']],
        ])]);

        $this->maps()->resolveCoordinates(23.7801 + mt_rand(1, 9999) / 1e6, 90.4152);

        $this->assertSame([['geocode', true, null]], $this->recorded(),
            'a paid call that nothing records is a bill nobody can account for');
    }

    public function test_the_same_geocode_served_from_cache_is_recorded_as_not_billed(): void
    {
        Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => []])]);

        $latitude = 23.7801 + mt_rand(1, 9999) / 1e6;
        $this->maps()->resolveCoordinates($latitude, 90.4152);

        Event::fake([MapApiCalled::class]);
        Http::fake();

        $this->maps()->resolveCoordinates($latitude, 90.4152);

        $this->assertSame([['geocode', false, null]], $this->recorded(),
            'a cache hit and a paid call are indistinguishable without this flag, and the whole '
            .'cost claim is the ratio between them');
    }

    public function test_a_failed_geocode_carries_the_providers_own_status(): void
    {
        Event::fake([MapApiCalled::class]);
        Http::fake(['maps.googleapis.com/*' => Http::response(['status' => 'OVER_QUERY_LIMIT'])]);

        $this->maps()->resolveCoordinates(23.7801 + mt_rand(1, 9999) / 1e6, 90.4152);

        $this->assertSame([['geocode', true, 'OVER_QUERY_LIMIT']], $this->recorded(),
            'a quota wall has to be visible in the cost log, not only in the customer-facing error');
    }

    /**
     * The other four endpoints go through curl, not the Http client, so a billed call cannot be
     * faked — it would reach Google for real. The cache branch exercises the reporting without
     * any network at all, which is what this is proving: that each endpoint reports at all.
     */
    public static function cachedEndpoints(): array
    {
        return [
            'autocomplete' => ['place_autocomplete'],
            'place details' => ['place_details'],
            'distance matrix' => ['distance_matrix'],
            'directions' => ['directions'],
        ];
    }

    #[DataProvider('cachedEndpoints')]
    public function test_every_map_endpoint_reports_its_cache_hits(string $api): void
    {
        $seed = mt_rand(100000, 999999);
        $origin = ['lat' => 23.78, 'lng' => 90.4152 + $seed / 1e6];
        $destination = ['lat' => 23.79, 'lng' => 90.4252];

        $key = match ($api) {
            'place_autocomplete' => 'place_autocomplete_'.md5('gulshan'.$seed.'_en'),
            'place_details' => 'place_details_'.md5('place-'.$seed),
            'distance_matrix' => 'distance_api_'.md5(
                round($origin['lat'], 5).'_'.round($origin['lng'], 5).'_'
                .round($destination['lat'], 5).'_'.round($destination['lng'], 5).'_DRIVE'
            ),
            'directions' => 'direction_api_'.md5(
                round($origin['lat'], 5).'_'.round($origin['lng'], 5).'_'
                .round($destination['lat'], 5).'_'.round($destination['lng'], 5).'_DRIVE'
            ),
        };

        ApiCache::put('map_lookup', $key, ['cached' => true], now()->addMinutes(5));

        Event::fake([MapApiCalled::class]);

        match ($api) {
            'place_autocomplete' => $this->maps()->searchPlaces('gulshan'.$seed, 'en'),
            'place_details' => $this->maps()->findPlace('place-'.$seed),
            'distance_matrix' => $this->maps()->routeMatrix($origin, $destination, 'DRIVE'),
            'directions' => $this->maps()->computeRoute($origin, $destination, 'DRIVE'),
        };

        $this->assertSame([[$api, false, null]], $this->recorded(),
            $api.' was one of the five paid endpoints with no cost record at all');
    }

    /**
     * Accepting a bid buys no route at all.
     *
     * It used to buy a pickup-to-driver route for `driver_arrival_time`, and that column had no
     * reader anywhere in the tree. The value could not have been used even if something read it:
     * `duration` arrives already in minutes as a string, so dividing by 60 again stored hours; the
     * leg was reversed, pickup to driver rather than driver to pickup; and `$arrival[0]` is the
     * TWO_WHEELER entry whatever the vehicle category. One billed Directions call per accepted
     * ride, for a number nothing consumed.
     */
    public function test_accepting_a_bid_buys_no_route(): void
    {
        $ride = $this->ride(['current_status' => 'pending']);
        $driver = $this->rideDriver();

        $ride->forceFill(['driver_id' => null, 'is_shareable' => 0, 'driver_arrival_time' => null])->save();
        $this->driverLocation($driver, 23.78, 90.4152);

        RideRequestDriver::query()->updateOrCreate(
            ['ride_request_id' => $ride->id, 'driver_id' => $driver->id],
            ['state' => RideRequestDriver::BID, 'bid_fare' => $ride->estimated_fare],
        );

        RiderDetail::query()->where('user_id', $driver->id)->update(['availability_status' => 'available']);

        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode([[23.78, 90.4152], [23.79, 90.4152]])],
        ]]])]);

        $scopes = [];
        Event::listen(RouteLookup::class, function (RouteLookup $event) use (&$scopes) {
            $scopes[] = $event->scope;
        });

        $this->actingAs(User::findOrFail($ride->customer_id), 'api')->postJson(
            '/api/v1/rideshare/customer/ride/trip-action',
            ['ride_request_id' => $ride->id, 'driver_id' => $driver->id, 'action' => 'accepted'],
            $this->rideApiHeadersJsonZone(),
        );

        $accepted = $ride->fresh();

        $this->assertSame($driver->id, $accepted->driver_id, 'the accept itself still has to go through');
        $this->assertSame('accepted', $accepted->current_status);
        $this->assertSame([], $scopes, 'accepting a bid must not buy a route');
        $this->assertNull($accepted->driver_arrival_time, 'nothing reads this column, so nothing should write it');
    }

    /** The driver-side accept had the same call, with its own scope, and loses it the same way. */
    public function test_a_driver_accepting_a_ride_buys_no_route(): void
    {
        $ride = $this->ride(['current_status' => 'pending']);
        $driver = $this->rideDriver();

        $ride->forceFill(['driver_id' => null, 'is_shareable' => 0, 'driver_arrival_time' => null])->save();
        $this->driverLocation($driver, 23.78, 90.4152);

        RiderDetail::query()->where('user_id', $driver->id)->update([
            'availability_status' => 'available',
            'is_online' => 1,
            'ride_count' => 0,
        ]);

        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode([[23.78, 90.4152], [23.79, 90.4152]])],
        ]]])]);

        $scopes = [];
        Event::listen(RouteLookup::class, function (RouteLookup $event) use (&$scopes) {
            $scopes[] = $event->scope;
        });

        $status = $this->postJson('/api/v1/rideshare/rider/ride/trip-action', [
            'token' => $this->driverToken($driver),
            'ride_request_id' => $ride->id,
            'action' => 'accepted',
        ], $this->rideApiHeadersJsonZone())->status();

        $this->assertSame(200, $status, 'the accept itself still has to go through');
        $this->assertSame($driver->id, $ride->fresh()->driver_id);
        $this->assertSame([], $scopes, 'a driver accepting a ride must not buy a route');
        $this->assertNull($ride->fresh()->driver_arrival_time);
    }

    /**
     * The one map call that bypassed MapService entirely.
     *
     * A safety alert reverse-geocoded through its own `Http::get`, which meant it was billed,
     * uncached and uncounted — twice per alert, once when raised and once when resolved.
     */
    public function test_a_safety_alert_address_lookup_is_counted_and_cached(): void
    {
        $ride = $this->ride(['current_status' => 'ongoing']);
        $latitude = 23.78 + mt_rand(1, 9999) / 1e6;

        Http::fake(['maps.googleapis.com/*' => Http::response([
            'status' => 'OK',
            'results' => [['formatted_address' => 'Banani, Dhaka']],
        ])]);

        Event::fake([MapApiCalled::class]);

        $alert = app(SafetyAlertService::class)->recordAlert([
            'ride_request_id' => $ride->id,
            'sent_by' => $ride->customer_id,
            'sent_by_type' => 'customer',
            'ride_status' => 'ongoing',
            'lat' => $latitude,
            'lng' => 90.4152,
        ]);

        $this->assertSame('Banani, Dhaka', $alert->alert_location,
            'the address still has to be resolved, not just counted');
        $this->assertSame([['geocode', true, null]], $this->recorded(),
            'this call reached Google through its own Http::get and nothing recorded it');

        Event::fake([MapApiCalled::class]);
        Http::fake();

        app(SafetyAlertService::class)->recordAlert([
            'ride_request_id' => $ride->id,
            'sent_by' => $ride->customer_id,
            'sent_by_type' => 'customer',
            'ride_status' => 'ongoing',
            'lat' => $latitude,
            'lng' => 90.4152,
        ]);

        $this->assertSame([['geocode', false, null]], $this->recorded(),
            'the direct call had no cache at all, so the same coordinates were bought twice');
    }

    public function test_an_alert_without_coordinates_buys_nothing(): void
    {
        $ride = $this->ride(['current_status' => 'ongoing']);

        Event::fake([MapApiCalled::class]);
        Http::fake();

        $alert = app(SafetyAlertService::class)->recordAlert([
            'ride_request_id' => $ride->id,
            'sent_by' => $ride->customer_id,
            'sent_by_type' => 'customer',
            'ride_status' => 'ongoing',
        ]);

        $this->assertSame('N/A', $alert->alert_location);
        $this->assertSame([], $this->recorded(),
            'the direct call asked Google for "latlng=," and paid for the N/A it got back');
    }

    public function test_the_log_entry_names_the_actor_and_the_module(): void
    {
        $captured = [];

        Log::shouldReceive('channel')->with('map_usage')->andReturnSelf();
        Log::shouldReceive('info')->andReturnUsing(function (string $message, array $context = []) use (&$captured) {
            $captured[] = ['message' => $message, 'context' => $context];
        });

        app(RecordMapApiUsage::class)->handle(new MapApiCalled(api: 'place_autocomplete', fromCache: false));

        $this->assertSame('map_api_call', $captured[0]['message']);

        $context = $captured[0]['context'];

        $this->assertSame('place_autocomplete', $context['api']);
        $this->assertTrue($context['billed']);
        $this->assertSame('guest', $context['actor'],
            'autocomplete runs hottest before anyone has logged in, so a guest call still has to be '
            .'counted rather than dropped');
        $this->assertArrayHasKey('module_id', $context);
        $this->assertArrayHasKey('at', $context);
    }
}
