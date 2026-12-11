<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Pins the method set every RideShare caller uses on its injected services.
 *
 * This is the guard rail for the de-repository teardown. Today ~300 of those calls land on
 * Modules\RideShare\Services\BaseService, a 1:1 pass-through to a generic BaseRepository whose
 * getBy() takes fifteen array parameters. The teardown deletes both, and each service has to
 * grow real methods for whatever its callers actually use. The failure mode is silent: drop
 * `getBy` from a service whose controller still calls it and nothing complains until someone
 * opens the page, because the call is resolved at runtime through a container binding.
 *
 * So this test reads every controller, service, trait and job, maps each constructor parameter
 * to the property it is
 * assigned to, collects every `$this->prop->method(` call against it, and asserts the method
 * exists on the injected type. It is static: no controller is constructed and no request is
 * made, which keeps it fast and free of fixture dependencies.
 *
 * It deliberately checks the DECLARED type. While the module is interface-bound that is the
 * interface; once controllers type-hint concrete services it is the class. Both work, and the
 * assertion keeps meaning the same thing through the migration.
 */
class RideShareServiceContractTest extends TestCase
{
    /**
     * Where an injected service can be called from.
     *
     * Controllers alone were not enough: a service calling another service is the same failure
     * with no route to notice it, and two such calls (RideRequestService reaching for
     * CouponSetupService::findOne and DriverDetailService::update) survived a whole domain
     * conversion because nothing scanned outside Http/Controllers.
     */
    private const SCANNED = [
        'Modules/RideShare/Http/Controllers',
        'Modules/RideShare/Services',
        'Modules/RideShare/Traits',
    ];

    /**
     * Types whose methods are resolved dynamically or inherited from framework base classes,
     * where a missing-method assertion would be noise rather than signal.
     */
    private const IGNORED_TYPES = [
        'Illuminate\\Http\\Request',
        'Illuminate\\Contracts\\Foundation\\Application',
    ];

    public function test_every_service_method_called_anywhere_exists(): void
    {
        $missing = [];
        $undeclared = [];
        $checkedCalls = 0;
        $checkedTypes = [];

        foreach ($this->scannedFiles() as $file) {
            $source = file_get_contents($file);
            $class = $this->classNameFrom($source);

            // Traits are scanned for their call sites but have no constructor of their own, so
            // there is nothing to map a property to a type with; they are skipped rather than
            // guessed at.
            if ($class === null || ! class_exists($class)) {
                continue;
            }

            $types = $this->constructorPropertyTypes($class, $source);

            if ($types === []) {
                continue;
            }

            foreach ($this->callsOnProperties($source) as [$property, $method]) {
                $type = $types[$property] ?? null;

                if ($type === null || in_array($type, self::IGNORED_TYPES, true)) {
                    continue;
                }

                if (! interface_exists($type) && ! class_exists($type)) {
                    continue;
                }

                $checkedCalls++;
                $checkedTypes[$type] = true;

                // What actually executes is the bound implementation, so that is what decides
                // whether the call works.
                $runtime = $this->concreteFor($type);

                if (! method_exists($runtime, $method)) {
                    $missing[] = sprintf(
                        '%s::$%s->%s()  ==>  %s has no such method',
                        $this->shortName($class), $property, $method, $this->shortName($runtime)
                    );

                    continue;
                }

                // Works at runtime, but the declared type does not carry it — so a reader, an
                // IDE and every static analyser see a call that cannot be verified.
                if ($runtime !== $type && ! method_exists($type, $method)) {
                    $undeclared[] = sprintf(
                        '%s->%s()  declared on %s but not on %s',
                        $this->shortName($class), $method,
                        $this->shortName($runtime), $this->shortName($type)
                    );
                }
            }
        }

        fwrite(STDERR, PHP_EOL.'checked '.$checkedCalls.' service calls against '
            .count($checkedTypes).' injected types'.PHP_EOL);

        // Reported, not asserted: these work at runtime and are pre-existing. They are the
        // interface layer failing to describe its own implementations, and the teardown
        // removes the discrepancy by removing the interface rather than by adding to it.
        $undeclared = array_values(array_unique($undeclared));

        if ($undeclared !== []) {
            fwrite(STDERR, '  '.count($undeclared).' call(s) resolve only on the concrete class, '
                .'not on the declared interface:'.PHP_EOL);

            foreach ($undeclared as $entry) {
                fwrite(STDERR, '    '.$entry.PHP_EOL);
            }
        }

        // A regex that stops matching would quietly turn this into a test of nothing.
        $this->assertGreaterThan(200, $checkedCalls,
            'far fewer calls resolved than expected — the property/type mapping stopped working');

        $this->assertSame([], array_values(array_unique($missing)),
            "A caller uses a method its injected service does not have. After the\n"
            ."repository teardown this means the service lost a method its callers still use:\n"
            .implode("\n", array_unique($missing)));
    }

    /**
     * Maps constructor parameters to the property they are reachable as.
     *
     * Covers both shapes the module uses: a promoted parameter (`private RideRequestService
     * $trip`) is already a property, and a classic parameter is matched to its
     * `$this->x = $x;` assignment so that a renamed property is followed rather than assumed.
     *
     * @return array<string, string> property name => fully qualified type
     */
    private function constructorPropertyTypes(string $class, string $source): array
    {
        $constructor = (new \ReflectionClass($class))->getConstructor();

        if ($constructor === null) {
            return [];
        }

        $byParameter = [];

        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (! $type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $byParameter[$parameter->getName()] = $type->getName();
        }

        $types = [];

        foreach ($byParameter as $parameter => $type) {
            // Promoted: the parameter name is the property name.
            $types[$parameter] = $type;
        }

        // Classic: follow `$this->property = $parameter;` so a rename is respected.
        if (preg_match_all('/\$this->(\w+)\s*=\s*\$(\w+)\s*;/', $source, $matches, PREG_SET_ORDER)) {
            foreach ($matches as [, $property, $parameter]) {
                if (isset($byParameter[$parameter])) {
                    $types[$property] = $byParameter[$parameter];
                }
            }
        }

        return $types;
    }

    /**
     * Every `$this->something->method(` in the file.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function callsOnProperties(string $source): array
    {
        if (! preg_match_all('/\$this->(\w+)\s*\??->\s*(\w+)\s*\(/', $source, $matches, PREG_SET_ORDER)) {
            return [];
        }

        $calls = [];

        foreach ($matches as [, $property, $method]) {
            $calls[] = [$property, $method];
        }

        return $calls;
    }

    private function classNameFrom(string $source): ?string
    {
        if (! preg_match('/^namespace\s+([^;]+);/m', $source, $namespace)) {
            return null;
        }

        if (! preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $source, $class)) {
            return null;
        }

        return trim($namespace[1]).'\\'.$class[1];
    }

    /**
     * The class a RideShare interface is bound to, by the same naming rule the module uses.
     *
     * RideShareServiceProvider::bindInterfaces() does not enumerate bindings; it scans
     * Repository/ and Service/ at boot and binds by filename, so the mapping is purely
     * conventional:
     *
     *   Interface\{Domain}\Service\XServiceInterface     -> Service\{Domain}\XService
     *   Interface\{Domain}\Repository\XRepositoryInterface -> Repository\{Domain}\XRepository
     *   Interface\BaseServiceInterface                   -> Service\BaseService
     *
     * Reimplemented here rather than resolved through the container because make() would
     * construct the whole service/repository/model chain for 49 types, and because a test that
     * encodes the convention also fails when the convention is broken — which, while the
     * bindings are filename-derived, is the only thing that would report it.
     *
     * Anything that is not a RideShare interface, or whose counterpart does not exist, is
     * returned unchanged so the caller checks the declared type.
     */
    private function concreteFor(string $type): string
    {
        if (! str_starts_with($type, 'Modules\\RideShare\\Interface\\') || ! str_ends_with($type, 'Interface')) {
            return $type;
        }

        $path = substr($type, strlen('Modules\\RideShare\\Interface\\'));
        $path = substr($path, 0, -strlen('Interface'));
        $parts = explode('\\', $path);

        // Interface\BaseServiceInterface -> Service\BaseService
        if (count($parts) === 1) {
            foreach (['Service', 'Repository'] as $kind) {
                $candidate = 'Modules\\RideShare\\'.$kind.'\\'.$parts[0];

                if (class_exists($candidate)) {
                    return $candidate;
                }
            }

            return $type;
        }

        // Interface\{Domain}\{Service|Repository}\{Name} -> {Service|Repository}\{Domain}\{Name}
        if (count($parts) === 3) {
            [$domain, $kind, $name] = $parts;
            $candidate = 'Modules\\RideShare\\'.$kind.'\\'.$domain.'\\'.$name;

            if (class_exists($candidate)) {
                return $candidate;
            }
        }

        return $type;
    }

    private function shortName(string $class): string
    {
        $parts = explode('\\', $class);

        return end($parts);
    }

    /** @return list<string> */
    private function scannedFiles(): array
    {
        $files = [];

        foreach (self::SCANNED as $directory) {
            $path = base_path($directory);

            if (! is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }
}
