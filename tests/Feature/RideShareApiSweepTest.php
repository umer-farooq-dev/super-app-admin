<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SweepsRoutes;
use Tests\TestCase;

/**
 * Hits every readable RideShare API GET route and fails on a server error.
 *
 * RideShareApiShapeTest probes the API too, but for a different purpose and with three
 * deliberate narrowings that leave a hole: it skips `{param}` routes, it takes only GET, and it
 * swallows every throw ("a defect for another test to report"). No such test existed, so an API
 * route could throw indefinitely and the suite stayed green. This is that other test.
 *
 * It complements RideShareAdminPageSweepTest, which covers the admin side. Together they mean a
 * deleted class, method, helper or blade that something still resolves at runtime shows up as a
 * failure rather than as a bug report from a human.
 *
 * Parameterised routes are included -- SweepsRoutes::sweepResolveUris fills each `{id}` from a
 * real row, which is what makes the driver/customer trip endpoints reachable at all. Mutating
 * routes are excluded by name, and every probe runs inside a transaction that is rolled back,
 * so a misclassified route cannot leave a trace.
 */
class RideShareApiSweepTest extends TestCase
{
    use SweepsRoutes;

    public function test_no_rideshare_api_get_route_returns_a_server_error(): void
    {
        $this->ensureMemoryLimit('1024M');

        $credentials = $this->sweepApiCredentials();
        $apiUser = User::find($credentials['auth:api'] ?? 0);
        $zoneId = DB::table('zones')->orderBy('id')->value('id');
        $moduleId = DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id')
            ?: DB::table('modules')->orderBy('id')->value('id');

        $failures = [];
        $probed = 0;
        $skippedMutating = 0;

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $action = (string) $route->getActionName();

            if (! str_starts_with($uri, 'api/')
                || ! in_array('GET', $route->methods(), true)
                || ! str_contains($action, 'Modules\\RideShare\\')) {
                continue;
            }

            if ($this->sweepLooksMutating($uri, (string) $route->getName(), $action)) {
                $skippedMutating++;

                continue;
            }

            $guard = $this->sweepGuardFor($route);
            $credential = $credentials[$guard] ?? null;

            foreach ($this->sweepResolveUris($route) as $resolved) {
                if (str_contains($resolved, '{')) {
                    continue;
                }

                $target = '/'.$resolved;

                if (in_array($guard, ['dm.api', 'serviceman.api'], true) && $credential) {
                    $target .= (str_contains($target, '?') ? '&' : '?').'token='.$credential;
                }

                $probed++;

                DB::beginTransaction();

                try {
                    $test = $guard === 'auth:api' && $apiUser !== null
                        ? $this->actingAs($apiUser, 'api')
                        : $this;

                    $response = $test->getJson($target, [
                        'X-localization' => 'en',
                        'moduleId' => (string) $moduleId,
                        'zoneId' => (string) $zoneId,
                        'Accept' => 'application/json',
                    ]);

                    if ($response->getStatusCode() >= 500) {
                        $failures[] = $resolved.'  ==>  '.$response->getStatusCode().'  '
                            .($response->exception ? explode("\n", $response->exception->getMessage())[0] : '');
                    }
                } catch (\Throwable $e) {
                    // Unlike the shape test, a throw is the finding here, not noise to skip.
                    $failures[] = $resolved.'  ==>  threw  '.explode("\n", $e->getMessage())[0];
                } finally {
                    while (DB::transactionLevel() > 0) {
                        DB::rollBack();
                    }
                }
            }
        }

        fwrite(STDERR, PHP_EOL.'probed '.$probed.' RideShare API GET routes ('
            .$skippedMutating.' skipped as mutating)'.PHP_EOL);

        $this->assertGreaterThanOrEqual(40, $probed, 'the API GET route set shrank unexpectedly');

        $this->assertSame([], $failures,
            "No RideShare API GET route may answer 5xx or throw.\n"
            ."An undefined function, class or relationship here is a deletion that something\n"
            ."still resolves at runtime:\n"
            .implode("\n", $failures));
    }
}
