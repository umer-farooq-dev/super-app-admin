<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The register of dead controllers: classes that no route reaches and that nothing in the
 * codebase names.
 *
 * Two jobs. It keeps the list in
 * `Documentation/architecture/dead-controllers.md` honest -- a dead controller that gets wired
 * up, or a live one that loses its last route, both show up here -- and it stops the set growing
 * silently. Nothing is deleted on its owner's instruction; this is a ledger, not a reaper.
 *
 * A controller counts as dead only when **both** hold:
 *   - no entry in the route table resolves to it, and
 *   - no PHP or Blade file imports or names it by fully-qualified name.
 *
 * The reference scan understands grouped imports (`use A\B\{C, D};`), which is how the Builder
 * module's route file names all 24 of its storefront controllers. Reading only plain
 * `use A\B\C;` lines reports those as dead, which they are not.
 */
class DeadControllerRegisterTest extends TestCase
{
    /**
     * Known dead, by file path. Each line is a decision, not a to-do: the owner has said these
     * stay. Remove a path from here when the controller is wired up or deleted.
     *
     * @var list<string>
     */
    private const DEAD = [
        // Refactored onto ServiceCategoryService anyway, on the owner's call (doc section 89),
        // so that the module reads consistently if either is ever wired up. 8 orphan Blades.
        'Modules/Service/Http/Controllers/Web/Admin/CategoryController.php',
        'Modules/Service/Http/Controllers/Web/Admin/StoreCategoryController.php',

        // Service module: never routed in Modules/Service/Routes/web/admin/admin.php.
        'Modules/Service/Http/Controllers/Web/Admin/PromotionController.php',
        'Modules/Service/Http/Controllers/Web/Admin/ReportController.php',

        // The Reels module settings screen lives on Admin/BusinessSettingsController instead.
        'Modules/ReelsModule/Http/Controllers/ReelsBusinessSettingsController.php',

        // The AI module's settings screen is served from the admin business settings too.
        'Modules/AI/app/Http/Controllers/Admin/Web/Settings/AISettingsController.php',

        // Core leftovers.
        'app/Http/Controllers/DemoController.php',
        'app/Http/Controllers/TrackDeliverymanController.php',
        'app/Http/Controllers/Vendor/System/SystemController.php',
    ];

    public function test_the_dead_controller_register_is_accurate(): void
    {
        $dead = $this->deadControllers();

        $risen = array_values(array_diff(self::DEAD, $dead));
        $this->assertSame([], $risen, sprintf(
            "These are listed as dead but are now reachable or referenced — remove them from the register:\n  %s",
            implode("\n  ", $risen)
        ));

        $new = array_values(array_diff($dead, self::DEAD));
        $this->assertSame([], $new, sprintf(
            "These controllers are now dead — no route reaches them and nothing names them.\n".
            "Wire them up, or add them to the register with a one-line reason (see\n".
            "Documentation/architecture/dead-controllers.md):\n  %s",
            implode("\n  ", $new)
        ));

        echo sprintf("\n%-22s %3d dead controllers of %d\n", 'dead controllers', count($dead), $this->controllerCount);
    }

    private int $controllerCount = 0;

    /** @return list<string> repo-relative paths, sorted */
    private function deadControllers(): array
    {
        $routed = [];
        foreach (Route::getRoutes() as $route) {
            $action = $route->getAction('controller') ?? '';
            if ($action === '') {
                continue;
            }
            $routed[strtok($action, '@')] = true;
        }

        $referenced = $this->referencedClassNames();

        $dead = [];
        foreach ($this->controllers() as $path => $class) {
            $this->controllerCount++;

            if (isset($routed[$class]) || isset($referenced[$class])) {
                continue;
            }

            $source = (string) file_get_contents($path);
            if (preg_match('/^\s*abstract\s+class\s/m', $source)) {
                continue;
            }
            // A base class is named by `extends`, which the import scan already sees; this is
            // the belt-and-braces case of a subclass in the same namespace, which needs none.
            if ($this->isExtendedSomewhere(class_basename($class))) {
                continue;
            }

            $dead[] = $this->relative($path);
        }

        sort($dead);

        return $dead;
    }

    /** @return array<string, string> path => fully-qualified class */
    private function controllers(): array
    {
        $out = [];
        foreach ($this->phpFiles([base_path('app/Http/Controllers'), base_path('Modules')]) as $path) {
            if (! str_ends_with($path, 'Controller.php')) {
                continue;
            }
            $source = (string) file_get_contents($path);
            if (! preg_match('/^namespace\s+([^;]+);/m', $source, $m)) {
                continue;
            }
            $out[$path] = trim($m[1]).'\\'.basename($path, '.php');
        }

        return $out;
    }

    /** @return array<string, true> */
    private function referencedClassNames(): array
    {
        $found = [];

        foreach ($this->phpFiles([
            base_path('app'), base_path('Modules'), base_path('routes'),
            base_path('config'), base_path('database'), base_path('resources'), base_path('bootstrap'),
        ]) as $path) {
            $source = (string) file_get_contents($path);

            // grouped: use A\B\{C, D as E};
            if (preg_match_all('/use\s+([A-Za-z0-9_\\\\]+)\\\\\{([^}]*)\}\s*;/s', $source, $groups, PREG_SET_ORDER)) {
                foreach ($groups as $group) {
                    foreach (explode(',', $group[2]) as $part) {
                        $part = trim(explode(' as ', trim($part))[0]);
                        if ($part !== '') {
                            $found[$group[1].'\\'.$part] = true;
                        }
                    }
                }
            }

            // plain: use A\B\C;
            if (preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+\w+)?\s*;/m', $source, $plain)) {
                foreach ($plain[1] as $fq) {
                    $found[$fq] = true;
                }
            }

            // inline: \A\B\C::something
            if (preg_match_all('/\\\\?((?:[A-Za-z0-9_]+\\\\){2,}[A-Za-z0-9_]+)::/', $source, $inline)) {
                foreach ($inline[1] as $fq) {
                    $found[$fq] = true;
                }
            }
        }

        return $found;
    }

    private array $extendsCache = [];

    private function isExtendedSomewhere(string $short): bool
    {
        if ($this->extendsCache === []) {
            foreach ($this->phpFiles([base_path('app'), base_path('Modules')]) as $path) {
                if (preg_match_all('/extends\s+([A-Za-z0-9_]+)/', (string) file_get_contents($path), $m)) {
                    foreach ($m[1] as $parent) {
                        $this->extendsCache[$parent] = true;
                    }
                }
            }
        }

        return isset($this->extendsCache[$short]);
    }

    /**
     * @param  list<string>  $roots
     * @return list<string>
     */
    private function phpFiles(array $roots): array
    {
        $out = [];
        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                    $out[] = $file->getPathname();
                }
            }
        }

        return $out;
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), '/');
    }
}
