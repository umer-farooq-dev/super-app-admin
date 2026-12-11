<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every registered route's action method must exist on its controller.
 *
 * Nothing in the suite checked this. A route whose action is missing registers fine, appears in
 * `route:list`, and `route()` builds a URL for it — it only fails when something calls it, and then
 * it is a 500 (`BadMethodCallException: Method ...::search does not exist`).
 *
 * That is how D-98 survived: `POST admin/store/search` pointed at `VendorController::search`, which
 * does not exist, while the banner screen's search box posted to it on every keystroke. The page
 * rendered perfectly and only the box was broken, so no screen test and no route sweep saw it
 * (doc section 103).
 *
 * `__call` is deliberately NOT treated as a handler. Laravel's base `Controller::__call` only
 * throws `BadMethodCallException`, so exempting classes that define it exempts every controller in
 * the project and hides exactly the defect this looks for — which is what the first version of this
 * sweep did, reporting 0 offenders out of 3,068 routes.
 *
 * The six below were already broken when this was written. On the owner's instruction they stay:
 * this is a ledger, not a list of work. Each one's reason is in
 * `Documentation/architecture/dead-routes.md`, and this test keeps that register honest in both
 * directions.
 */
class RouteActionExistsTest extends TestCase
{
    /**
     * The register of broken route actions, as "VERB uri". Reasons live in
     * `Documentation/architecture/dead-routes.md`.
     *
     * `POST admin/item/search` is the only one an admin can still reach -- the store detail
     * screen's review tab posts to it -- and it cannot be repointed, because no store-review
     * search route exists. The other five have no caller; `resources/js/ziggy.js` lists every
     * route name and is not a caller.
     */
    private function allowed(): array
    {
        return [
            'DELETE admin/business-settings/subscription/subscriptionackage/{subscriptionackage}',
            'POST admin/item/search',
            'POST admin/rental/provider/edit-business-setup/{id}',
            'POST admin/store/search',
            'GET payment-mobile/set-payment-method/{name}',
            'POST vendor-panel/pos/tax',
        ];
    }

    public function test_no_route_points_at_a_method_that_does_not_exist(): void
    {
        $offenders = [];
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();

            if (! str_contains($action, '@')) {
                continue;
            }

            [$class, $method] = explode('@', $action, 2);

            if ($method === '__invoke') {
                continue;
            }

            $checked++;
            $verb = $route->methods()[0];
            $key = $verb.' '.$route->uri();

            if (! class_exists($class)) {
                $offenders[$key] = $key.'  -> missing class '.$class;

                continue;
            }

            if (! method_exists($class, $method)) {
                $offenders[$key] = $key.'  -> '.class_basename($class).'::'.$method.'() does not exist';
            }
        }

        $allowed = $this->allowed();
        $new = array_values(array_diff(array_keys($offenders), $allowed));
        $fixed = array_values(array_diff($allowed, array_keys($offenders)));

        fwrite(STDERR, sprintf("\nroute actions      %d broken of %d checked (baseline %d)\n", count($offenders), $checked, count($allowed)));

        $this->assertSame([], $new, "a route points at a method that does not exist:\n  ".implode("\n  ", array_map(fn ($k) => $offenders[$k], $new)));

        $this->assertSame([], $fixed, 'these routes are fixed — remove them from allowed(): '.implode(', ', $fixed));
    }

    /**
     * Dead panel methods, as "relative/path.php::method". Reasons in the same register.
     *
     * Kept, not deleted, on the owner's instruction. A method counts as dead when no route
     * resolves to it and nothing in the project calls it by name.
     */
    private const DEAD_METHODS = [
        'app/Http/Controllers/Admin/VendorController.php::view_tab',
        'app/Http/Controllers/Admin/VendorController.php::withdraw_search',
    ];

    public function test_the_dead_method_register_is_accurate(): void
    {
        $routed = [];
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (str_contains($action, '@')) {
                $routed[$action] = true;
            }
        }

        $risen = [];
        $gone = [];

        foreach (self::DEAD_METHODS as $entry) {
            [$path, $method] = explode('::', $entry, 2);
            $full = base_path($path);

            if (! is_file($full)) {
                $gone[] = $entry.' (file no longer exists)';

                continue;
            }

            $source = (string) file_get_contents($full);
            if (! preg_match('/function\s+'.preg_quote($method, '/').'\s*\(/', $source)) {
                $gone[] = $entry.' (method no longer exists)';

                continue;
            }

            if (! preg_match('/^namespace\s+([^;]+);/m', $source, $ns)) {
                continue;
            }
            $class = trim($ns[1]).'\\'.basename($path, '.php');

            if (isset($routed[$class.'@'.$method])) {
                $risen[] = $entry.' (a route now resolves to it)';

                continue;
            }

            if ($this->isCalledSomewhere($method)) {
                $risen[] = $entry.' (something now calls it)';
            }
        }

        $this->assertSame([], $risen, sprintf(
            "These are listed as dead but are now in use — remove them from the register\n".
            "(Documentation/architecture/dead-routes.md):\n  %s",
            implode("\n  ", $risen)
        ));

        $this->assertSame([], $gone, sprintf(
            "These no longer exist — remove them from the register:\n  %s",
            implode("\n  ", $gone)
        ));

        fwrite(STDERR, sprintf("dead panel methods %d listed, all still dead\n", count(self::DEAD_METHODS)));
    }

    /**
     * Whether anything calls `$method` other than its own declaration.
     *
     * `->method(` and `::method(` only: a bare `method(` would match the declaration itself and
     * every unrelated function of the same name.
     */
    private function isCalledSomewhere(string $method): bool
    {
        $needle = '/(?:->|::)'.preg_quote($method, '/').'\s*\(/';

        foreach ([base_path('app'), base_path('Modules'), base_path('routes'), base_path('resources')] as $root) {
            if (! is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile() || ! preg_match('/\.(php|blade\.php)$/', $file->getFilename())) {
                    continue;
                }
                if (preg_match($needle, (string) file_get_contents($file->getPathname()))) {
                    return true;
                }
            }
        }

        return false;
    }
}
