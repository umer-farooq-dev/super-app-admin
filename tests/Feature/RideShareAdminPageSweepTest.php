<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SweepsRoutes;
use Tests\TestCase;

/**
 * Renders every RideShare admin GET route that takes no parameters.
 *
 * This is the gap that let a deleted blade reach a human. ParamRouteSweepTest walks `admin/`
 * *with* parameters and RideShareAdminTabSweepTest walks the branches a trailing parameter
 * chooses -- so a route with no parameter at all, `admin/ride-share` among them, was swept by
 * neither. The dashboard blade was consequently deleted as an orphan and nothing failed until
 * the page was opened by hand.
 *
 * A static reference scan cannot replace this. `DashboardController::dashboard` resolves its
 * view as "ride-share::admin.dashboard-{$module_type}", and no grep for a literal view name
 * matches an interpolated one. Rendering the route is the only check that reads the same string
 * the framework will.
 *
 * Read-only routes only: the `/status` toggles and `update-business-setting` mutate, and the
 * export routes stream a file built from an unfiltered query -- against a seeded dataset that is
 * a download, not a test.
 */
class RideShareAdminPageSweepTest extends TestCase
{
    use SweepsRoutes;

    /** Substrings that mark a route as mutating or as a file download. */
    private const EXCLUDED = [
        '/status',
        'update-business-setting',
        'export',
    ];

    public function test_every_parameterless_rideshare_admin_page_renders(): void
    {
        $this->ensureMemoryLimit('1024M');

        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $moduleId = DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id');

        if ($moduleId === null) {
            $this->markTestSkipped('no ride-share module row');
        }

        // Without login_remember_token every admin request silently 302s to the login page and
        // the sweep reports a clean pass having rendered nothing.
        $session = [
            'current_module' => $moduleId,
            'login_remember_token' => $admin->login_remember_token,
        ];

        $failures = [];
        $probed = 0;

        foreach ($this->parameterlessAdminUris() as $uri) {
            $probed++;

            $response = $this->actingAs($admin, 'admin')->withSession($session)->get('/'.$uri);
            $status = $response->getStatusCode();

            if ($status >= 500) {
                $failures[] = $uri.'  ==>  '.$status.'  '.$this->firstLineOf($response->exception);
            }
        }

        fwrite(STDERR, PHP_EOL.'rendered '.$probed.' parameterless RideShare admin routes'.PHP_EOL);

        $this->assertGreaterThanOrEqual(60, $probed, 'the parameterless route set shrank unexpectedly');

        $this->assertSame([], $failures,
            "Every parameterless RideShare admin route must render without a server error.\n"
            ."A `View [x] not found` here means a blade was deleted that something still resolves --\n"
            ."possibly by interpolation, which no grep for a literal name will find:\n"
            .implode("\n", $failures));
    }

    /** @return list<string> the module's own GET routes that carry no URI parameter */
    private function parameterlessAdminUris(): array
    {
        $uris = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $action = $route->getActionName();

            if (! str_contains($action, 'Modules\\RideShare')) {
                continue;
            }

            $uri = $route->uri();

            if (! str_starts_with($uri, 'admin') || str_contains($uri, '{')) {
                continue;
            }

            foreach (self::EXCLUDED as $marker) {
                if (str_contains($uri, $marker)) {
                    continue 2;
                }
            }

            $uris[$uri] = true;
        }

        return array_keys($uris);
    }

    private function firstLineOf(?\Throwable $e): string
    {
        return $e === null ? '' : explode("\n", $e->getMessage())[0];
    }
}
