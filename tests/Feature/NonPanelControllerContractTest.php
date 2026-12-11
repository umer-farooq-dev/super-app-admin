<?php

namespace Tests\Feature;

use Tests\Concerns\ScansControllers;
use Tests\TestCase;

/**
 * Ratchet on the controllers the panel ratchet does not cover: the REST API tree, the web
 * payment/auth/install controllers, the module APIs and the Builder storefront.
 * (PanelControllerContractTest guards the admin/vendor panels; the two share one definition of "panel"
 * in Tests\Concerns\ScansControllers, so every controller is guarded by exactly one of them.)
 *
 * It freezes today's offenders and fails only when a NEW file picks up one of the four markers, so the
 * counts can only go down. When a controller is cleaned, delete its line below in the same commit -- the
 * test prints the ones that have gone clean.
 *
 *   - `Illuminate\Support\Facades\Validator`  -> validation still inline (use a FormRequest)
 *   - `App\Models\*` / `Modules\*\{Models,Entities}` static call -> the controller still queries
 *   - `App\CentralLogics\*`                   -> a helper called from a controller
 *   - `Illuminate\Support\Facades\DB`         -> the query builder reached from a controller
 *
 * Baseline frozen 2026-11-14 (doc section 147): 273 controllers in scope, 64 with at least one marker:
 * Validator 20, model query 25, CentralLogics 35, DB facade 7.
 * Same day, after section 147's moves: 33 controllers with a marker -- Validator 20, model query 5, CentralLogics 9,
 * DB facade 7. What is left is the hard part: payment-gateway callbacks (Validator, replies built by the Gateways add-on),
 * the install/update scripts, and flows whose transaction spans several controller calls.
 * Section 152 then moved the 12 payment-gateway entry checks onto GatewayPaymentIdRequest (Validator 20 -> 8).
 * Section 154 took Validator 8 -> 0 (FormRequests for the storefront auth steps, the vendor schedule slot, the service image check and the
 * wishlist toggle; the repeat-order schedule check and the vendor store form check moved into RepeatOrderService / BusinessStoreRequest) and
 * moved two static `Order::isRepeatContainerId` calls a teammate added back behind OrderService. 15 controllers with a marker are left.
 *
 * ACCEPTED EXCEPTIONS (owner's decision, 2026-11-15): `InstallController` and `UpdateController` are run-once install/update
 * scripts. They stay on these lists on purpose: they cannot be run old-against-new on the dev DB, so a move would not be
 * provable. Do not "clean" them without a new decision.
 *
 *   - a fully qualified inline call, e.g. `\App\Models\Zone::where(...)` -> the import markers above cannot see it
 */
class NonPanelControllerContractTest extends TestCase
{
    use ScansControllers;

    /** Controllers that still import the Validator facade. Shrink only. */
    private function allowedValidator(): array
    {
        return [
        ];
    }

    /** Controllers that still make a static call on a model. Shrink only. */
    private function allowedModels(): array
    {
        return [
            'app/Http/Controllers/UpdateController.php',
        ];
    }

    /** Controllers that still import a CentralLogics helper. Shrink only. */
    private function allowedHelpers(): array
    {
        return [
            'app/Http/Controllers/InstallController.php',
            'app/Http/Controllers/UpdateController.php',
        ];
    }

    /** Controllers that still import the DB facade. Shrink only. */
    private function allowedDb(): array
    {
        return [
            'Modules/RideShare/Http/Controllers/Api/V1/Customer/Ride/RideRequestController.php',
            'Modules/RideShare/Http/Controllers/Api/V1/Rider/Ride/RideRequestController.php',
            'app/Http/Controllers/Api/V1/Customer/Order/OrderPlacementController.php',
            'app/Http/Controllers/FlutterwaveV3Controller.php',
            'app/Http/Controllers/InstallController.php',
            'app/Http/Controllers/UpdateController.php',
        ];
    }

    /** Controllers that reach a model, facade or helper by its full name inline. Shrink only. */
    private function allowedInlineFullName(): array
    {
        return [

        ];
    }

    public function test_no_non_panel_controller_newly_reaches_a_model_or_helper_by_full_name(): void
    {
        $this->assertNoNewOffenders('inline full-name call', $this->scanWith($this->inlineFullNameMatcher()), $this->allowedInlineFullName(), 'move the call into a service and import nothing in the controller');
    }

    public function test_no_non_panel_controller_newly_inlines_validation(): void
    {
        $this->assertNoNewOffenders('Validator facade', '/^use\s+Illuminate\\\\Support\\\\Facades\\\\Validator\s*;/m', $this->allowedValidator(), 'move the rules into a FormRequest');
    }

    public function test_no_non_panel_controller_newly_queries_a_model(): void
    {
        $this->assertNoNewOffenders('model query', $this->scanWith($this->modelStaticCallMatcher()), $this->allowedModels(), 'move the query into the owning service in app/Services/{Domain}/');
    }

    public function test_no_non_panel_controller_newly_calls_a_central_logic_helper(): void
    {
        $this->assertNoNewOffenders('CentralLogics import', '/^use\s+App\\\\CentralLogics\\\\/m', $this->allowedHelpers(), 'call the owning service instead');
    }

    public function test_no_non_panel_controller_newly_imports_the_db_facade(): void
    {
        $this->assertNoNewOffenders('DB facade', '/^use\s+Illuminate\\\\Support\\\\Facades\\\\DB\s*;/m', $this->allowedDb(), 'move the query into a service');
    }

    /** The scope itself must not silently shrink to nothing (a wrong root would make every ratchet pass). */
    public function test_the_scope_still_covers_the_api_web_and_module_controllers(): void
    {
        $files = array_keys($this->controllerFiles());

        $this->assertGreaterThan(250, count($files));
        $this->assertContains('app/Http/Controllers/HomeController.php', $files);
        $this->assertContains('app/Http/Controllers/Api/V1/Customer/Order/OrderPlacementController.php', $files);
        $this->assertNotContains('app/Http/Controllers/Admin/ItemController.php', $files, 'panel controllers belong to PanelControllerContractTest');
    }

    private function assertNoNewOffenders(string $what, string|array $patternOrHits, array $allowed, string $fix): void
    {
        $found = is_array($patternOrHits) ? $patternOrHits : $this->scanWith(fn (string $source): bool => (bool) preg_match($patternOrHits, $source));

        $new = array_values(array_diff($found, $allowed));
        $cleaned = array_values(array_diff($allowed, $found));

        echo sprintf(
            "\n%-22s %3d offenders (baseline %d)%s\n",
            $what,
            count($found),
            count($allowed),
            $cleaned === [] ? '' : sprintf('  -- %d now clean, prune from the list: %s', count($cleaned), implode(', ', $cleaned))
        );

        $this->assertSame([], $new, sprintf(
            "New %s in a non-panel controller -- %s.\n  %s",
            $what,
            $fix,
            implode("\n  ", $new)
        ));
    }

    /** @param callable(string):bool $matches @return list<string> */
    private function scanWith(callable $matches): array
    {
        $hits = [];

        foreach ($this->controllerFiles() as $label => $path) {
            if ($matches((string) file_get_contents($path))) {
                $hits[] = $label;
            }
        }

        sort($hits);

        return $hits;
    }

    /** @return array<string,string> repo-relative path => absolute path, for every controller outside the panel roots */
    private function controllerFiles(): array
    {
        $panelRoots = $this->panelControllerRoots();
        $files = [];

        foreach (['app/Http/Controllers', 'Modules'] as $top) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($top), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $label = str_replace(base_path().'/', '', $file->getPathname());

                if ($file->getExtension() !== 'php' || ! str_contains('/'.$label, '/Http/Controllers/')) {
                    continue;
                }

                foreach ($panelRoots as $root) {
                    if (str_starts_with($label, $root.'/')) {
                        continue 2;
                    }
                }

                $files[$label] = $file->getPathname();
            }
        }

        ksort($files);

        return $files;
    }
}
