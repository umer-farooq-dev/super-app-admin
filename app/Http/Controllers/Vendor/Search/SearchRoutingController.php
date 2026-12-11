<?php

namespace App\Http\Controllers\Vendor\Search;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Search\StoreClickedRouteRequest;
use App\Services\Search\RecentSearchService;
use App\Services\Search\RouteIndex;
use App\Services\Search\SearchContext;
use App\Services\Search\SearchEngine;
use App\Services\Search\SearchKeyword;
use App\Services\Search\VendorSearchRegistry;
use App\Services\Search\VendorSearchShortcuts;
use App\Services\Store\StoreService;
use App\Services\Vendor\VendorEmployeeService;
use App\Support\Vendor\StoreContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchRoutingController extends Controller
{
    private const PANEL_PREFIX = 'vendor-panel';

    public function __construct(
        protected RecentSearchService $recentSearchService,
    ) {
    }

    public function index(Request $request): array
    {
        $keyword = new SearchKeyword($request->input('search'));

        if ($keyword->isEmpty()) {
            return [];
        }

        $storeData = StoreContext::store();
        $context = $this->context($storeData);
        $index = new RouteIndex(self::PANEL_PREFIX, [], $this->permissionChecker());
        $engine = new SearchEngine($index, $context);
        $pageRoutes = $this->pageRoutes();

        $records = $storeData ? VendorSearchRegistry::all($storeData, $this->userType()) : [];

        return $engine->finish(
            $keyword,
            $this->allowedShortcuts(VendorSearchShortcuts::all($keyword->raw(), $context->moduleType)),
            $engine->pages($keyword, $pageRoutes, $this->pageVisibility($context), $this->allowedPageUris($pageRoutes)),
            $engine->records($keyword, $records),
        );
    }

    public function storeClickedRoute(StoreClickedRouteRequest $request): JsonResponse
    {
        $this->recentSearchService->recordClick([
            'user_id' => $this->actorId(),
            'user_type' => $this->userType(),
            'route_name' => $request->input('routeName'),
            'route_uri' => $request->input('routeUri'),
            'route_full_url' => $request->input('routeFullUrl'),
            'keyword' => $request->input('searchKeyword'),
            'module_id' => StoreContext::store()?->module_id,
        ]);

        return response()->json(['message' => 'Clicked route stored successfully']);
    }

    public function recentSearch(): JsonResponse
    {
        return response()->json(
            $this->recentSearchService->listForPanelModule(
                $this->actorId(),
                $this->userType(),
                StoreContext::store()?->module_id,
            )
        );
    }

    private function context(?object $storeData): SearchContext
    {
        return new SearchContext(
            panelPrefix: self::PANEL_PREFIX,
            moduleType: $storeData?->module_type,
            moduleId: $storeData?->module_id,
            storeId: $storeData?->id,
            vendorId: $storeData?->vendor_id ?? StoreContext::vendorId(),
        );
    }

    private function actorId(): int
    {
        return StoreContext::actor()->id;
    }

    private function userType(): string
    {
        return auth('vendor')->check() ? 'vendor' : 'vendor-employee';
    }

    private function pageRoutes(): array
    {
        $path = public_path('vendor_formatted_routes.json');

        if (! file_exists($path)) {
            return [];
        }

        $routes = json_decode(file_get_contents($path), true) ?: [];

        if (! addon_published_status('Rental')) {
            $routes = array_filter($routes, function ($route) {
                return ($route['moduleType'] ?? null) !== 'rental';
            });
        }

        if (! app(StoreService::class)->websiteBuilderAvailable()) {
            $routes = array_filter($routes, function ($route) {
                return ! str_starts_with($route['URI'] ?? '', 'vendor-panel/builder');
            });
        }

        return array_values($routes);
    }

    private function permissionChecker(): Closure
    {
        $cache = [];

        return function (string $permission) use (&$cache) {
            return $cache[$permission] ??= app(VendorEmployeeService::class)->canManageModule($permission);
        };
    }

    private function allowedUriMap(array $uris): array
    {
        $can = $this->permissionChecker();

        return array_filter(
            RouteIndex::resolvableUris(self::PANEL_PREFIX, $uris),
            function ($permission) use ($can) {
                return $permission === '' || $can($permission);
            }
        );
    }

    private function allowedPageUris(array $pageRoutes): array
    {
        return $this->allowedUriMap(array_column($pageRoutes, 'URI'));
    }

    private function allowedShortcuts(array $shortcuts): array
    {
        $path = function ($row) {
            return explode('?', (string) ($row['URI'] ?? ''))[0];
        };

        $allowed = $this->allowedUriMap(array_map($path, $shortcuts));

        return array_values(array_filter($shortcuts, function ($row) use ($allowed, $path) {
            return isset($allowed[$path($row)]);
        }));
    }

    private function pageVisibility(SearchContext $context): Closure
    {
        return function (array $route) use ($context) {
            $type = $route['moduleType'] ?? null;

            return $type === null || $type === $context->moduleType;
        };
    }
}
