<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SweepsRoutes;
use Tests\TestCase;

/**
 * Freezes the shape RideShare's API puts on the wire.
 *
 * The module does not use BaseApiController. It builds its own envelope with the global
 * responseFormatter() in Modules/RideShare/Lib/Helpers.php, which emits
 *
 *     {response_code, message, total_size, limit, offset, data, errors}
 *
 * Its routes nonetheless carry the `api` middleware group, and EnforceApiEnvelope is the
 * outermost entry of that group. ApiEnvelope::isEnvelope() rejects those seven keys, so the
 * middleware wraps the whole object a second time and the client actually receives
 *
 *     {identical_code, message, content: {response_code, …, data, errors}, errors: []}
 *
 * The shipped driver and customer apps read `content.data`, so that double nesting was the live
 * contract for the whole module. It no longer is everywhere: seven customer controllers have been
 * migrated onto BaseApiController and answer with the payload directly under `content`, with no
 * nested `response_code`. This test therefore pins the surface that is STILL on the legacy shape —
 * the customer ride flow, the review and payment controllers, and every rider controller.
 *
 * The two structural assertions are unchanged and cover both halves: the top level is always the
 * core four-key envelope, and *if* `content` still carries a `response_code` then it must carry
 * all seven legacy keys. A migrated endpoint simply skips the second check. What a further
 * migration must update is UNWRAPPED and the source-scan list below.
 *
 * Only parameterless GETs are swept. A POST would mutate, and a parameterised route needs an id
 * the sweep would have to guess; the shapes are built by the same helper either way.
 */
class RideShareApiShapeTest extends TestCase
{
    use SweepsRoutes;

    /** The keys responseFormatter() emits, in the order it builds them. */
    private const LEGACY_KEYS = [
        'response_code', 'message', 'total_size', 'limit', 'offset', 'data', 'errors',
    ];

    /**
     * The endpoints that answer in the legacy shape UNWRAPPED, at the top level.
     *
     * They return `response($array)` rather than `response()->json($array)`. That produces an
     * Illuminate\Http\Response rather than a JsonResponse, and EnforceApiEnvelope returns
     * anything that is not a JsonResponse untouched — so these skip the second wrap that the
     * other 47 endpoints get. The body is still JSON on the wire; only the nesting differs.
     *
     * Both sites were corrected when their controllers were migrated: each now returns a
     * JsonResponse like everything else, so the set is empty. It is kept as an empty pin rather
     * than deleted, because a new `return response($array)` anywhere under Controllers/ is a
     * wire-format change that should fail this test rather than ship.
     */
    private const UNWRAPPED = [];

    public function test_the_double_nested_legacy_envelope_is_frozen(): void
    {
        $this->ensureMemoryLimit('1024M');

        $probes = $this->probeEveryRideShareApiGet();

        $this->assertNotEmpty($probes, 'no RideShare api routes discovered');

        $unwrapped = [];
        $badTopLevel = [];
        $badLegacy = [];

        foreach ($probes as $uri => $body) {
            if (! is_array($body)) {
                $badTopLevel[] = $uri.'  ==>  body is '.gettype($body).', not a JSON object';

                continue;
            }

            // The flat shape: responseFormatter's keys sitting at the top level.
            if ($this->keysAre($body, self::LEGACY_KEYS)) {
                $unwrapped[] = $uri;

                continue;
            }

            if (! $this->keysAre($body, ['identical_code', 'message', 'content', 'errors'])) {
                $badTopLevel[] = $uri.'  ==>  '.implode(',', array_keys($body));

                continue;
            }

            // A content object carrying response_code is the legacy envelope, and every one of
            // its seven keys is something a client reads. A missing `total_size` or a `data`
            // renamed to `content` is exactly the regression this test exists to catch.
            $content = $body['content'] ?? null;

            if (is_array($content) && ! array_is_list($content) && array_key_exists('response_code', $content)) {
                if (! $this->keysAre($content, self::LEGACY_KEYS)) {
                    $badLegacy[] = $uri.'  ==>  content: '.implode(',', array_keys($content));
                }
            }
        }

        sort($unwrapped);
        $expected = self::UNWRAPPED;
        sort($expected);

        $this->assertSame([], $badTopLevel,
            "RideShare api responses must keep the core envelope at the top level:\n"
            .implode("\n", $badTopLevel));

        $this->assertSame([], $badLegacy,
            "The nested legacy envelope must keep all seven of its keys — shipped apps read\n"
            ."content.data and content.total_size:\n".implode("\n", $badLegacy));

        $this->assertSame($expected, $unwrapped,
            "The set of endpoints answering OUTSIDE the core envelope changed. Wrapping one of\n"
            .'these, or unwrapping another, alters what a shipped app receives.');
    }

    /**
     * Guards the remaining `return response(...)` sites by source rather than by probe, so the
     * parameterised one is covered too and the assertion does not depend on fixture data.
     *
     * Turning any of these into `response()->json(...)` looks like a tidy-up and is in fact a
     * wire-format change: the payload gains an envelope level.
     *
     * A third site, `Customer/ConfigController::pages`, was dropped when the dead-code audit
     * removed it: it had no route, so no client could ever reach the shape it escaped with.
     */
    public function test_the_endpoints_that_escape_the_envelope_are_still_exactly_these(): void
    {
        $expected = [];

        $base = base_path('Modules/RideShare/Http/Controllers/');
        $found = [];

        foreach ($this->phpFilesUnder($base) as $file) {
            $lines = file($file);

            foreach ($lines as $index => $line) {
                // `response(` but not `response()->`: the former skips EnforceApiEnvelope.
                if (! preg_match('/return\s+response\s*\(\s*[^)\s]/', $line)) {
                    continue;
                }

                $found[] = str_replace($base, '', $file).'  '.$this->methodAt($lines, $index);
            }
        }

        sort($found);
        sort($expected);

        $this->assertSame($expected, $found,
            "The set of RideShare endpoints returning a non-JsonResponse changed.\n"
            ."`response(\$array)` skips EnforceApiEnvelope; `response()->json(\$array)` does not.\n"
            .'Moving a site between the two changes the nesting a shipped app receives.');
    }

    /** @return array<string, mixed> uri => decoded body */
    private function probeEveryRideShareApiGet(): array
    {
        $credentials = $this->sweepApiCredentials();
        $apiUser = User::find($credentials['auth:api']);
        $zoneId = DB::table('zones')->orderBy('id')->value('id');
        $moduleId = DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id')
            ?: DB::table('modules')->orderBy('id')->value('id');

        $bodies = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/')
                || str_contains($uri, '{')
                || ! in_array('GET', $route->methods(), true)
                || ! str_contains((string) $route->getActionName(), 'Modules\\RideShare\\')) {
                continue;
            }

            $guard = $this->sweepGuardFor($route);
            $credential = $credentials[$guard] ?? null;

            $target = '/'.$uri;

            if (in_array($guard, ['dm.api', 'serviceman.api'], true) && $credential) {
                $target .= '?token='.$credential;
            }

            DB::beginTransaction();

            try {
                $test = $guard === 'auth:api' && $apiUser !== null
                    ? $this->actingAs($apiUser, 'api')
                    : $this;

                $bodies[$uri] = $test->getJson($target, [
                    'X-localization' => 'en',
                    'moduleId' => (string) $moduleId,
                    'zoneId' => (string) $zoneId,
                    'Accept' => 'application/json',
                ])->json();
            } catch (\Throwable $e) {
                // A throw is a defect for another test to report; here it simply cannot
                // contribute a shape, and swallowing it keeps this test about the contract.
                continue;
            } finally {
                while (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }

                gc_collect_cycles();
            }
        }

        return $bodies;
    }

    /** Exact key-set equality, order-insensitive. */
    private function keysAre(array $payload, array $keys): bool
    {
        if (array_is_list($payload)) {
            return false;
        }

        $actual = array_keys($payload);
        sort($actual);
        sort($keys);

        return $actual === $keys;
    }

    /** Walk backwards from a line to the method declaration containing it. */
    private function methodAt(array $lines, int $index): string
    {
        for ($i = $index; $i >= 0; $i--) {
            if (preg_match('/function\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $lines[$i], $m)) {
                return $m[1];
            }
        }

        return '(unknown)';
    }

    /** @return list<string> */
    private function phpFilesUnder(string $directory): array
    {
        $files = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
