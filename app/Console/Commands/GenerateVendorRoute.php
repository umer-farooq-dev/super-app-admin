<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\BuildsSearchRouteIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class GenerateVendorRoute extends Command
{
    use BuildsSearchRouteIndex;

    private const NAMESPACE_MODULE_TYPES = ['rental', 'service'];

    private const LAYOUT = 'layouts.vendor';

    private const EXCLUDED_TERMS = ['business/stores/plan'];

    protected $signature = 'generate:vendor-route {--dry-run : Report what would change without writing the file} {--prune : Delete rows whose route or page no longer exists in this install}';

    protected $description = 'Generate vendor formatted routes';

    public function handle(): int
    {
        $vendorRoutes = collect(Route::getRoutes()->getRoutesByMethod()['GET'])->filter(function ($route) {
            return Str::startsWith($route->uri(), 'vendor-panel');
        });

        $jsonFilePath = public_path('vendor_formatted_routes.json');
        $formattedRoutes = [];

        foreach ($vendorRoutes as $route) {
            $uri = $route->uri();

            if (preg_match('/\{(.*?)\}/', $uri)) {
                continue;
            }

            if ($this->termMatches(uri: $uri, terms: self::EXCLUDED_TERMS)) {
                $this->skip(reason: 'excluded term', uri: $uri);

                continue;
            }

            $bladePath = $this->fullPageOnly($this->getBladePathFromController($route), self::LAYOUT);

            if (! $bladePath) {
                $this->skip(reason: 'no full-page view', uri: $uri);

                continue;
            }

            $formattedRoutes = $this->genetateRouteJsonFileFormate($formattedRoutes, $bladePath, $this->getRouteName($route->getName()), $uri);
        }

        $formattedRoutes = $this->manualyAddedBladePath($formattedRoutes);
        $existingRoutes = file_exists($jsonFilePath) ? (json_decode(file_get_contents($jsonFilePath), true) ?? []) : [];

        [$rows, $stats] = $this->syncRoutes(existing: $existingRoutes, generated: $formattedRoutes, routes: $vendorRoutes, prune: (bool) $this->option('prune'));

        $dryRun = (bool) $this->option('dry-run');
        $this->reportSync(stats: $stats, dryRun: $dryRun);
        $this->writeRoutes(path: $jsonFilePath, rows: $rows, before: $existingRoutes, dryRun: $dryRun);

        return 0;
    }

    function getBladePathFromController($route)
    {
        $action = $route->getAction();
        $controller = $action['controller'] ?? null;

        if ($controller && is_string($controller) && str_contains($controller, '@')) {
            list($controllerClass, $method) = explode('@', $controller, 2);

            if (class_exists($controllerClass) && method_exists($controllerClass, $method)) {
                return $this->extractViewPathFromMethod($controllerClass, $method, 0);
            }
        }

        return null;
    }

    private function extractViewPathFromMethod($controllerClass, $method, $depth)
    {
        if ($depth > 3 || !method_exists($controllerClass, $method)) {
            return null;
        }

        $reflectionMethod = new \ReflectionMethod($controllerClass, $method);
        $filename = $reflectionMethod->getFileName();
        $startLine = $reflectionMethod->getStartLine();
        $endLine = $reflectionMethod->getEndLine();

        if (!$filename || !file_exists($filename)) {
            return null;
        }

        $file = file($filename);
        $methodBody = implode('', array_slice($file, $startLine - 1, $endLine - $startLine + 1));

        preg_match_all("/view\\(['\"](.*?)['\"]/", $methodBody, $literals);
        $bladePath = collect($literals[1])->first(fn ($path) => ! str_starts_with($path, 'errors.'));

        if ($bladePath) {

            if (preg_match_all('/\{\$(\w+)\}/', $bladePath, $varMatches)) {
                $moduleTypes =config('module.module_type');
                $viewBasePaths =null;

                foreach ($moduleTypes as $type) {
                    $resolvedPath = $bladePath;
                    foreach ($varMatches[1] as $varName) {
                        $resolvedPath = str_replace('{$' . $varName . '}', $type, $resolvedPath);
                    }
                    $filePath = str_replace('.', '/', $resolvedPath);
                    if (View::exists($filePath)) {
                        $fullPath = View::getFinder()->find($filePath);
                        if (file_exists($fullPath)) {
                            $viewBasePaths[$type] =$filePath;
                        }
                    }
                }

                return $viewBasePaths;
            }
            return str_replace('.', '/', $bladePath);
        }

        if (preg_match('/view\(\s*(?:self|static|' . preg_quote($controllerClass, '/') . ')::([A-Za-z0-9_]+)\s*\.\s*[\'"](.*?)[\'"]/', $methodBody, $constMatches)) {
            $constName = $constMatches[1];
            $suffix = $constMatches[2];

            try {
                $reflectionClass = new \ReflectionClass($controllerClass);
                if ($reflectionClass->hasConstant($constName)) {
                    $bladePath = $reflectionClass->getConstant($constName) . $suffix;

                    return str_replace('.', '/', $bladePath);
                }
            } catch (\ReflectionException $exception) {
            }
        }

        if (preg_match('/view\(\s*([\\\\A-Za-z0-9_]+)::([A-Za-z0-9_]+)\s*\[\s*VIEW\s*\]/', $methodBody, $enumMatches)) {
            $enumViewPath = $this->resolveEnumViewPath($controllerClass, $enumMatches[1], $enumMatches[2]);
            if ($enumViewPath) {
                return str_replace('.', '/', $enumViewPath);
            }
        }

        if (preg_match_all('/\$this->(\w+)\s*\(/', $methodBody, $calls)) {
            foreach (array_unique($calls[1]) as $calledMethod) {
                if ($calledMethod === $method) {
                    continue;
                }
                $result = $this->extractViewPathFromMethod($controllerClass, $calledMethod, $depth + 1);
                if ($result) {
                    return $result;
                }
            }
        }

        return null;
    }

    private function resolveEnumViewPath($controllerClass, $classRef, $const)
    {
        try {
            $fqcn = $this->resolveClassReference($controllerClass, $classRef);
            if ($fqcn && defined("$fqcn::$const")) {
                $value = constant("$fqcn::$const");
                if (is_array($value) && !empty($value['view'])) {
                    return $value['view'];
                }
            }
        } catch (\Throwable $exception) {
        }
        return null;
    }

    private function resolveClassReference($controllerClass, $classRef)
    {
        $classRef = ltrim($classRef, '\\');
        if (str_contains($classRef, '\\')) {
            return $classRef;
        }
        if (in_array($classRef, ['self', 'static'])) {
            return $controllerClass;
        }
        $file = (new \ReflectionClass($controllerClass))->getFileName();
        if (!$file || !file_exists($file)) {
            return null;
        }
        $contents = file_get_contents($file);
        if (preg_match_all('/use\s+([^\s;]+?)(?:\s+as\s+(\w+))?\s*;/', $contents, $uses, PREG_SET_ORDER)) {
            foreach ($uses as $use) {
                $fqcn = $use[1];
                $alias = $use[2] ?? null;
                $name = $alias ?: substr(strrchr('\\' . $fqcn, '\\'), 1);
                if ($name === $classRef) {
                    return $fqcn;
                }
            }
        }
        return null;
    }

    private function manualyAddedBladePath($formattedRoutes): array
    {
        $array = [
            'vendor-views.product.bulk-export' => ['vendor-panel/item/bulk-export'],
            'vendor-views.messages.index' => ['vendor-panel/message/list'],
            'vendor-views.business-settings.restaurant-index' => ['vendor-panel/business-settings/store-setup'],
            'vendor-views.order.list' => ['vendor-panel/order/list/all','vendor-panel/order/list/pending','vendor-panel/order/list/confirmed','vendor-panel/order/list/cooking','vendor-panel/order/list/ready_for_delivery','vendor-panel/order/list/item_on_the_way','vendor-panel/order/list/delivered','vendor-panel/order/list/refunded','vendor-panel/order/list/scheduled'],

            'service::vendor.dashboard' => ['vendor-panel/service/dashboard'],

        ];

        foreach ($array as $bladePath => $value) {
            foreach ($value as $uri) {
                $formattedRoutes=  $this->genetateRouteJsonFileFormate($formattedRoutes,$bladePath,$this->getRouteName($bladePath), $uri);
            }
        }
        return $formattedRoutes;
    }

    private function genetateRouteJsonFileFormate($formattedRoutes,$bladePath, $routeName, $uri) : array  {
        $bladePaths = is_array($bladePath) ? $bladePath : [null => $bladePath];

        foreach ($bladePaths as $moduleType => $path) {
            if (!$path) continue;

            if (strpos($path, '::') !== false) {
                $moduleName = explode('::', $path)[0];
                if (in_array($moduleName, self::NAMESPACE_MODULE_TYPES, true)) {
                    $moduleType = $moduleName;
                }
            }

            if ($moduleType === '' && $this->isPharmacyOnly($path, $routeName, $uri)) {
                $moduleType = 'pharmacy';
            }

            $keywords = $this->formatKeywords((string) $this->getTextDataFromBladeFile($path));

            if (strlen($keywords) > 3) {
                $formattedRoutes[] = [
                    'routeName'   => $routeName,
                    'URI'         => $uri,
                    'keywords'    => $keywords,
                    'bladePath'   => $path,
                    'moduleType'  => $moduleType  !== "" ?  $moduleType : null,
                    'isModified'  => false,
                ];
            }
        }
        return $formattedRoutes;
    }

    private function getRouteName($actualRouteName){
        $routeNameParts = explode('.', $actualRouteName);
        if (count($routeNameParts) >= 2) {
            $lastPart = $routeNameParts[count($routeNameParts) - 1];
            $secondLastPart = $routeNameParts[count($routeNameParts) - 2];

            if (strtolower($lastPart) === 'index') {
                $lastPart = 'List';
            }

            $lastPartWords = explode(' ', str_replace(['_', '-'], ' ', $lastPart));
            $secondLastPartWords = explode(' ', str_replace(['_', '-'], ' ', $secondLastPart));
            $allWords = array_merge($secondLastPartWords, $lastPartWords);
            $uniqueWords = [];

            foreach ($allWords as $word) {
                $lowerWord = strtolower($word);
                if (empty($uniqueWords) || strtolower(end($uniqueWords)) !== $lowerWord) {
                    $uniqueWords[] = $word;
                }
            }

            if (count($uniqueWords) > 1 && strtolower($uniqueWords[0]) === strtolower(end($uniqueWords))) {
                array_shift($uniqueWords);
            }

            $uniqueWords = array_filter($uniqueWords, function ($word) {
                return strtolower($word) !== 'rental' && !str_contains($word, '::');
            });

            $routeName = ucwords(implode(' ', $uniqueWords));
        } else {
            $routeName = ucwords(str_replace(['.', '_', '-'], ' ', Str::afterLast($actualRouteName, '.')));
        }
        return $routeName;
    }
}
