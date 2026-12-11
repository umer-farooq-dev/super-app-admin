<?php

namespace Tests\Feature;

use Tests\TestCase;

class BilledMapEndpointThrottleTest extends TestCase
{
    public function test_every_route_that_can_bill_a_map_provider_is_rate_limited(): void
    {
        $unlimited = [];

        foreach (app('router')->getRoutes() as $route) {
            if (! preg_match('#place-api|geocode-api|distance-api|direction-api|get-routes#', $route->uri())) {
                continue;
            }

            $throttled = array_filter(
                $route->gatherMiddleware(),
                fn ($m) => is_string($m) && str_starts_with($m, 'throttle')
            );

            if (! $throttled) {
                $unlimited[] = $route->uri();
            }
        }

        $this->assertSame([], $unlimited,
            'these reach a billed provider and an unauthenticated caller can miss the cache at will');
    }
}
