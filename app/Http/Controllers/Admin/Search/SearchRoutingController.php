<?php

namespace App\Http\Controllers\Admin\Search;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Admin\Search\StoreClickedRouteRequest;
use App\Services\Admin\AdminService;
use App\Services\Search\AdminSearchRegistry;
use App\Services\Search\AdminSearchShortcuts;
use App\Services\Search\RecentSearchService;
use App\Services\Search\RouteIndex;
use App\Services\Search\SearchContext;
use App\Services\Search\SearchEngine;
use App\Services\Search\SearchKeyword;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchRoutingController extends Controller
{
    private const PANEL_PREFIX = 'admin';

    private const BASE_EXCLUDED_TERMS = [
        '{status}',
        'review-status',
        'review-export',
        '{locale}',
        'export-review',
        'admin/transactions/report/vendor-tax-report',
        '-auto-fill',
    ];

    private const AJAX_EXCLUSION_ALLOWLIST = [
        'admin/users/cashback/edit/{id}',
        'admin/rental',
        'admin/rental/trip/details/{id}',
    ];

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

        $context = $this->context();
        $index = new RouteIndex(self::PANEL_PREFIX, $this->excludedTerms($context), $this->permissionChecker());
        $engine = new SearchEngine($index, $context);
        $pageRoutes = $this->pageRoutes($context);

        return $engine->finish(
            $keyword,
            $this->allowedShortcuts(AdminSearchShortcuts::all($keyword->raw(), $context->moduleType)),
            $engine->pages($keyword, $pageRoutes, $this->pageVisibility($context), $this->allowedPageUris($pageRoutes)),
            $engine->records($keyword, AdminSearchRegistry::all()),
        );
    }

    private function context(): SearchContext
    {
        $moduleType = config('module.current_module_type');

        return new SearchContext(
            panelPrefix: self::PANEL_PREFIX,
            moduleType: $moduleType,
            moduleId: config('module.current_module_id'),
            inModuleWorkspace: in_array($moduleType, config('module.module_type', []), true),
        );
    }

    private function excludedTerms(SearchContext $context): array
    {
        $terms = self::BASE_EXCLUDED_TERMS;

        if (! addon_published_status('Rental') || $context->moduleTypeIsNot('rental')) {
            $terms[] = 'rental';
        }

        if (! addon_published_status('RideShare')) {
            $terms[] = 'ride-share';
            $terms[] = 'rider';
        }

        $ajax = array_diff(RouteIndex::jsonResponseUris(self::PANEL_PREFIX), self::AJAX_EXCLUSION_ALLOWLIST);

        return array_values(array_merge($terms, $ajax));
    }

    private function pageRoutes(SearchContext $context): array
    {
        $path = public_path('admin_formatted_routes.json');

        if (! file_exists($path)) {
            return [];
        }

        $routes = json_decode(file_get_contents($path), true) ?: [];

        if (! addon_published_status('Rental') || $context->moduleTypeIsNot('rental')) {
            $routes = array_filter($routes, function ($route) {
                return ! in_array('rental', $route['moduleType'] ?? [], true);
            });
        }

        if (! addon_published_status('RideShare')) {
            $routes = array_filter($routes, function ($route) {
                $types = $route['moduleType'] ?? [];

                return ! in_array('ride-share', $types, true) && ! in_array('rider', $types, true);
            });
        }

        return array_values($routes);
    }

    private function permissionChecker(): Closure
    {
        $cache = [];

        return function (string $permission) use (&$cache) {
            return $cache[$permission] ??= app(AdminService::class)->canManageModule($permission);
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
        $path = function ($uri) {
            return explode('?', (string) $uri)[0];
        };

        $uris = array_column($pageRoutes, 'URI');
        $allowed = $this->allowedUriMap(array_map($path, $uris));

        $result = [];
        foreach ($uris as $uri) {
            if (isset($allowed[$path($uri)])) {
                $result[$uri] = $allowed[$path($uri)];
            }
        }

        return $result;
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
            $types = $route['moduleType'] ?? [];

            return $types === [] || in_array($context->moduleType, $types, true);
        };
    }

    public function storeClickedRoute(StoreClickedRouteRequest $request): JsonResponse
    {
        $moduleId = config('module.current_module_id');

        $this->recentSearchService->recordClick([
            'user_id' => $this->actorId(),
            'user_type' => $this->userType(),
            'route_name' => $request->input('routeName'),
            'route_uri' => $request->input('routeUri'),
            'route_full_url' => $request->input('routeFullUrl'),
            'keyword' => $request->input('searchKeyword'),
            'module_id' => is_numeric($moduleId) ? $moduleId : null,
        ]);

        return response()->json(['message' => 'Clicked route stored successfully']);
    }

    public function recentSearch(): JsonResponse
    {
        return response()->json($this->recentSearchService->listForPanelModule(
            $this->actorId(),
            $this->userType(),
            config('module.current_module_id'),
        ));
    }

    private function actorId(): int|string
    {
        return auth('admin')->user()->id;
    }

    private function userType(): string
    {
        return auth('admin')->user()->role_id == 1 ? 'admin' : 'admin-employee';
    }
}
