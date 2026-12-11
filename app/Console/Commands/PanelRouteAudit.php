<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Status-code audit of the admin and vendor panels.
 *
 * Every GET route under admin/ and vendor-panel/ is dispatched through the HTTP kernel as the
 * master admin or a store owner, and the status code is recorded with the exception behind
 * every 4xx/5xx. Route parameters are filled from real rows.
 *
 * Most module pages abort(404) by design when the panel is on a different module (admin) or the
 * store is of a different type (vendor). A 404 or 500 is therefore retried under every module /
 * store type before it is reported, so the report lists only the ones that fail everywhere.
 *
 * Safety: each request runs in a transaction that is always rolled back; mail, notifications,
 * queued jobs and outbound HTTP are faked; routes that touch files or send real mail are skipped.
 */
class PanelRouteAudit extends Command
{
    protected $signature = 'panel:route-audit
        {--panel=all : admin|vendor|all}
        {--only= : Only audit routes whose name or uri contains this string}
        {--out= : Write the raw JSON results to this path}
        {--report= : Write the Markdown report to this path}
        {--no-retry : Do not retry 404/500 under the other module or store types}';

    protected $description = 'Hit every admin and vendor panel GET route and report 404/500 responses';

    /**
     * Routes never dispatched: they delete files, send real mail, call paid external APIs or
     * end the session. Matched against the route name and uri.
     */
    private const SKIP_PATTERNS = [
        '/\b(logout|delete|destroy)\b/' => 'deletes data or files',
        '/remove-image|remove-proof-image|remove_image/' => 'deletes a file from storage',
        '/test-mail|send-mail|mail\.send/' => 'sends real mail',
        '/auto[-_]translate/' => 'calls the translation API and rewrites language files',
    ];

    /** Fixed values for params that are an enum, not a row id. */
    private const ENUM_PARAMS = [
        'lang' => 'en',
        'locale' => 'en',
        'tab' => null,
        'sub_tab' => null,
        'file_type' => 'excel',
        'storage' => 'public',
        'folder_path' => 'cHVibGlj',
        'social_medium' => 'facebook',
        'user_type' => 'customer',
        'slug' => 'home',
        'page' => 'about-us',
        'value' => '1',
        'publish' => '1',
        'menu' => 'pos',
        'channel' => 'mail',
        'target' => 'business',
    ];

    /** Route word (uri segment or param name) => table, where the plural guess is wrong. */
    private const TABLES = [
        'delivery-man' => 'delivery_men', 'deliveryman' => 'delivery_men', 'delivery_man' => 'delivery_men', 'dm' => 'delivery_men',
        'booking' => 'service_bookings', 'serviceman' => 'servicemen',
        'provider' => 'stores', 'vendor' => 'stores', 'seller' => 'stores', 'store' => 'stores',
        'customer' => 'users', 'user' => 'users', 'rider' => 'users', 'driver' => 'users',
        'item' => 'items', 'product' => 'items', 'food' => 'items',
        'trip' => 'trips', 'ride' => 'ride_requests', 'parcel' => 'orders', 'order' => 'orders', 'pos' => 'orders',
        'transaction' => 'order_transactions', 'conversation' => 'conversations', 'message' => 'conversations',
        'withdraw' => 'withdraw_requests', 'subscriptionackage' => 'subscription_packages', 'package' => 'subscription_packages',
        'custom-request' => 'service_requests', 'customservicerequest' => 'service_requests',
        'store-schedule' => 'store_schedule', 'store_schedule' => 'store_schedule',
        'flash-sale' => 'flash_sales', 'store-category' => 'store_categories', 'sub-category' => 'categories',
        'vehicle-category' => 'vehicle_categories', 'vehicle-brand' => 'vehicle_brands', 'vehicle-model' => 'vehicle_models',
        'addon' => 'add_ons', 'addon-category' => 'addon_categories', 'disbursement' => 'disbursements',
        'wallet' => 'store_wallets', 'subscription' => 'store_subscriptions', 'subscriber' => 'store_subscriptions',
        'faq' => 'f_a_q_s', 'cashback' => 'cash_backs', 'employee' => 'admins', 'custom-role' => 'admin_roles',
        'role' => 'admin_roles', 'withdraw-method' => 'withdrawal_methods', 'notification' => 'notifications',
        'safety-alert' => 'ride_safety_alerts', 'common-condition' => 'common_conditions', 'happy-hour' => 'happy_hours',
        'bogo-offer' => 'bogo_offers', 'statement' => 'stores', 'generate-statement' => 'stores',
        'review' => 'reviews', 'reviews' => 'reviews', 'testimonials' => 'admin_testimonials',
        'review-list' => 'admin_testimonials', 'review-react-list' => 'react_testimonials',
        'promotional-banner' => 'admin_promotional_banners', 'feature-list' => 'admin_features',
        'criteria-list' => 'admin_special_criterias', 'special-criteria' => 'flutter_special_criterias',
        'why-choose' => 'module_wise_why_chooses', 'cancellation-reason' => 'ride_cancellation_reasons',
        'cancellation_reason' => 'ride_cancellation_reasons',
    ];

    /** Uri segments that never name a table. */
    private const NOISE_SEGMENTS = [
        'admin', 'vendor-panel', 'view', 'edit', 'details', 'detail', 'list', 'show', 'preview', 'info', 'get',
        'ajax', 'data', 'new', 'index', 'settings', 'setup', 'search', 'filter', 'status', 'update', 'business-settings',
        'react', 'flutter', 'landing-page', 'pages', 'report', 'transactions', 'users', 'business', 'business-section',
        'generate-invoice', 'invoice', 'print', 'export', 'download',
    ];

    /** Columns that tie a row to the vendor's store, in order of preference. */
    private const STORE_COLUMNS = ['store_id', 'provider_id'];

    private ?ConfigRepository $configSnapshot = null;

    /** Session values injected into every request after StartSession has run. */
    private array $sessionValues = [];

    private array $columns = [];

    private ?array $tables = null;

    public function handle(): int
    {
        ini_set('memory_limit', '-1');
        set_time_limit(0);

        $panel = $this->option('panel');
        if (! in_array($panel, ['admin', 'vendor', 'all'], true)) {
            $this->error('--panel must be admin, vendor or all');

            return self::FAILURE;
        }

        $this->isolateSideEffects();

        $results = [];

        if ($panel !== 'vendor') {
            $results['admin'] = $this->auditAdmin();
        }

        if ($panel !== 'admin') {
            $results['vendor'] = $this->auditVendor();
        }

        $this->printSummary($results);

        if ($path = $this->option('out')) {
            file_put_contents($path, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->info("JSON written to {$path}");
        }

        if ($path = $this->option('report')) {
            file_put_contents($path, $this->markdown($results));
            $this->info("Report written to {$path}");
        }

        return self::SUCCESS;
    }

    private function isolateSideEffects(): void
    {
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Bus::fake();
        Http::fake();
        config(['broadcasting.default' => 'null', 'mail.default' => 'array']);

        $this->configSnapshot = new ConfigRepository(config()->all());

        $values = &$this->sessionValues;
        app()->bind('panel-audit.session', function () use (&$values) {
            return new class($values)
            {
                public function __construct(private array &$values) {}

                public function handle($request, \Closure $next)
                {
                    foreach ($this->values as $key => $value) {
                        session()->put($key, $value);
                    }

                    return $next($request);
                }
            };
        });

        app('router')->pushMiddlewareToGroup('web', 'panel-audit.session');
    }

    // ---------------------------------------------------------------- admin

    private function auditAdmin(): array
    {
        $admin = Admin::where('role_id', 1)->orderBy('id')->first();
        if (! $admin) {
            $this->error('No master admin (role_id 1) found.');

            return [];
        }

        $modules = DB::table('modules')->where('status', 1)->orderBy('id')->pluck('id', 'module_type')->all();
        $this->info("Admin audit as admin #{$admin->id}; modules: ".implode(', ', array_keys($modules)));

        $contexts = [];
        foreach ($modules as $type => $id) {
            $contexts[$type] = [
                'label' => "module:{$type}",
                'guard' => 'admin',
                'user' => $admin->id,
                'store' => null,
                'session' => ['login_remember_token' => $admin->login_remember_token, 'current_module' => $id],
            ];
        }

        return $this->auditRoutes('admin', $this->targets('admin'), $contexts, fn (RoutingRoute $route) => $this->adminModuleFor($route, array_keys($modules)));
    }

    /** The module type a route most likely belongs to; tried first. */
    private function adminModuleFor(RoutingRoute $route, array $types): string
    {
        $middleware = implode(' ', array_filter($route->gatherMiddleware(), 'is_string'));
        $uri = $route->uri();

        foreach (['rental' => 'rental', 'service' => 'service', 'ride-share' => 'ride-share', 'parcel' => 'parcel'] as $needle => $type) {
            if ((str_contains($middleware, "admin-{$needle}-module") || str_contains($uri, "/{$needle}")) && in_array($type, $types, true)) {
                return $type;
            }
        }

        return in_array('grocery', $types, true) ? 'grocery' : $types[0];
    }

    // ---------------------------------------------------------------- vendor

    private function auditVendor(): array
    {
        $stores = DB::table('stores')
            ->join('modules', 'modules.id', '=', 'stores.module_id')
            ->join('vendors', 'vendors.id', '=', 'stores.vendor_id')
            ->where('stores.status', 1)
            ->where('vendors.status', 1)
            ->where('stores.approval_status', Store::APPROVAL_APPROVED)
            ->orderBy('stores.id')
            ->get(['stores.id', 'stores.vendor_id', 'modules.module_type'])
            ->unique('module_type')
            ->keyBy('module_type');

        if ($stores->isEmpty()) {
            $this->error('No approved store with an active vendor found.');

            return [];
        }

        $this->info('Vendor audit; stores: '.$stores->map(fn ($s, $type) => "{$type}#{$s->id}")->implode(', '));

        $contexts = [];
        foreach ($stores as $type => $store) {
            $vendor = Vendor::find($store->vendor_id);
            $contexts[$type] = [
                'label' => "store:{$type}#{$store->id}",
                'guard' => 'vendor',
                'user' => $vendor->id,
                'store' => (int) $store->id,
                'session' => ['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => (int) $store->id],
            ];
        }

        $types = array_keys($contexts);

        return $this->auditRoutes('vendor', $this->targets('vendor-panel'), $contexts, function (RoutingRoute $route) use ($types) {
            $middleware = implode(' ', array_filter($route->gatherMiddleware(), 'is_string'));
            foreach (['rental', 'service'] as $type) {
                if (str_contains($middleware, "provider-{$type}-module") && in_array($type, $types, true)) {
                    return $type;
                }
            }

            return in_array('grocery', $types, true) ? 'grocery' : $types[0];
        });
    }

    // ---------------------------------------------------------------- core loop

    /** @return array<string, RoutingRoute> */
    private function targets(string $prefix): array
    {
        $only = $this->option('only');
        $targets = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array('GET', $route->methods(), true) || ($uri !== $prefix && ! str_starts_with($uri, $prefix.'/'))) {
                continue;
            }
            if ($only && ! str_contains($uri, $only) && ! str_contains((string) $route->getName(), $only)) {
                continue;
            }
            $targets[$uri] = $route;
        }

        ksort($targets);

        return $targets;
    }

    private function auditRoutes(string $panel, array $targets, array $contexts, callable $primaryFor): array
    {
        $rows = [];
        $bar = $this->output->createProgressBar(count($targets));
        $bar->setFormat(" {$panel}: %current%/%max% [%bar%] %message%");

        foreach ($targets as $uri => $route) {
            $bar->setMessage(Str::limit($uri, 60));
            $bar->advance();

            $row = [
                'panel' => $panel,
                'route' => $route->getName(),
                'uri' => $uri,
                'action' => $route->getActionName(),
            ];

            if ($reason = $this->skipReason($route)) {
                $rows[] = $row + ['result' => 'skipped', 'reason' => $reason];
                continue;
            }

            $primary = $primaryFor($route);
            $order = array_unique(array_merge([$primary], array_keys($contexts)));
            if ($this->option('no-retry')) {
                $order = [$primary];
            }

            $attempts = [];
            foreach ($order as $type) {
                $context = $contexts[$type];
                $url = $this->buildUrl($route, $context);

                if ($url === null) {
                    $attempts[] = ['context' => $context['label'], 'url' => null, 'status' => null, 'note' => 'unresolved parameter'];
                    continue;
                }

                $attempt = ['context' => $context['label'], 'url' => $url] + $this->dispatch($url, $context);
                $attempts[] = $attempt;

                if ($attempt['status'] !== null && ! in_array($attempt['status'], [404, 500], true) && $attempt['status'] < 500) {
                    break;
                }
            }

            $rows[] = $row + $this->verdict($attempts);
        }

        $bar->finish();
        $this->newLine(2);

        return $rows;
    }

    private function skipReason(RoutingRoute $route): ?string
    {
        $subject = strtolower($route->uri().' '.$route->getName());

        foreach (self::SKIP_PATTERNS as $pattern => $reason) {
            if (preg_match($pattern, $subject)) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * The route's outcome: the first attempt that worked, else the most severe failure. A route
     * that failed in one context but worked in another keeps the failures for the report.
     */
    private function verdict(array $attempts): array
    {
        $dispatched = array_values(array_filter($attempts, fn ($a) => $a['status'] !== null));

        if ($dispatched === []) {
            return ['result' => 'unresolved', 'reason' => 'could not fill a route parameter from the database', 'attempts' => $attempts];
        }

        $ok = array_values(array_filter($dispatched, fn ($a) => ! in_array($a['status'], [404, 500], true) && $a['status'] < 500));
        $failures = array_values(array_filter($dispatched, fn ($a) => $a['status'] >= 500 || $a['status'] === 404));

        if ($ok !== []) {
            $final = $ok[0];
            $serverErrors = array_values(array_filter($failures, fn ($a) => $a['status'] >= 500));

            return [
                'result' => $serverErrors !== [] ? 'context-500' : $this->bucket($final['status']),
                'status' => $final['status'],
                'context' => $final['context'],
                'url' => $final['url'],
                'location' => $final['location'] ?? null,
                'flash' => $final['flash'] ?? null,
                'error' => $serverErrors[0]['error'] ?? null,
                'where' => $serverErrors[0]['where'] ?? null,
                'failed_in' => array_map(fn ($a) => $a['context'].' => '.$a['status'], $serverErrors),
                'attempts' => count($dispatched),
            ];
        }

        usort($failures, fn ($a, $b) => $b['status'] <=> $a['status']);
        $worst = $failures[0];

        return [
            'result' => $this->bucket($worst['status']),
            'status' => $worst['status'],
            'context' => $worst['context'],
            'url' => $worst['url'],
            'error' => $worst['error'] ?? null,
            'where' => $worst['where'] ?? null,
            'failed_in' => array_map(fn ($a) => $a['context'].' => '.$a['status'], $failures),
            'attempts' => count($dispatched),
        ];
    }

    private function bucket(int $status): string
    {
        return match (true) {
            $status >= 500 => '500',
            $status === 404 => '404',
            $status >= 400 => '4xx',
            $status >= 300 => 'redirect',
            default => 'ok',
        };
    }

    // ---------------------------------------------------------------- dispatch

    private function dispatch(string $url, array $context): array
    {
        $this->resetRequestState();
        $this->sessionValues = $context['session'];
        Auth::guard($context['guard'])->onceUsingId($context['user']);

        $result = ['status' => null, 'error' => null, 'where' => null, 'location' => null, 'flash' => null];
        $start = microtime(true);

        DB::beginTransaction();

        try {
            $request = Request::create($url, 'GET', [], [], [], [
                'HTTP_ACCEPT' => 'text/html,application/xhtml+xml',
                'HTTP_REFERER' => 'http://'.parse_url($url, PHP_URL_HOST).'/__audit_back__',
            ]);

            $response = app(HttpKernel::class)->handle($request);
            $result['status'] = $response->getStatusCode();

            if ($response->isRedirection()) {
                $result['location'] = $response->headers->get('Location');
                $result['flash'] = $this->flashMessages();
            }

            $exception = property_exists($response, 'exception') ? $response->exception : null;
            if ($exception && $result['status'] >= 400) {
                [$result['error'], $result['where']] = $this->describe($exception);
            }
        } catch (\Throwable $e) {
            $result['status'] = 500;
            [$result['error'], $result['where']] = $this->describe($e);
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $result['ms'] = (int) round((microtime(true) - $start) * 1000);

        return $result;
    }

    /**
     * One process serves every request, so anything a request leaves behind would leak into the
     * next: config the middleware rewrites (current module), the session store's attributes and
     * the resolved auth guards.
     */
    private function resetRequestState(): void
    {
        app()->instance('config', new ConfigRepository($this->configSnapshot->all()));
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        app()->forgetInstance('view');
    }

    private function flashMessages(): ?string
    {
        $session = app('session.store');
        $messages = [];

        foreach ((array) $session->get('toastr::messages', []) as $toast) {
            $messages[] = ($toast['type'] ?? '').': '.strip_tags((string) ($toast['message'] ?? ''));
        }

        $errors = $session->get('errors');
        if ($errors && method_exists($errors, 'all')) {
            foreach ($errors->all() as $error) {
                $messages[] = 'error: '.$error;
            }
        }

        return $messages === [] ? null : Str::limit(implode(' | ', $messages), 300);
    }

    /** @return array{0: string, 1: ?string} message and first app frame */
    private function describe(\Throwable $e): array
    {
        $root = $e;
        if ($e->getPrevious() instanceof ModelNotFoundException) {
            $root = $e->getPrevious();
        }

        $message = class_basename($root).': '.Str::limit(str_replace(base_path().'/', '', $root->getMessage()), 300);

        if ($root instanceof HttpExceptionInterface && $root->getMessage() === '') {
            $message = class_basename($root).' ('.$root->getStatusCode().')';
        }

        return [$message, $this->firstAppFrame($root)];
    }

    private function firstAppFrame(\Throwable $e): ?string
    {
        $frames = array_merge([['file' => $e->getFile(), 'line' => $e->getLine()]], $e->getTrace());
        $base = base_path().'/';

        foreach ($frames as $frame) {
            $file = $frame['file'] ?? null;
            if (! $file || ! str_starts_with($file, $base) || str_contains($file, '/vendor/')) {
                continue;
            }

            if (str_contains($file, '/storage/framework/views/')) {
                $source = $this->compiledViewSource($file);

                return ($source ?? 'compiled view').':'.($frame['line'] ?? '?').' (compiled line)';
            }

            return str_replace($base, '', $file).':'.($frame['line'] ?? '?');
        }

        return null;
    }

    private function compiledViewSource(string $compiled): ?string
    {
        static $cache = [];

        if (! array_key_exists($compiled, $cache)) {
            $size = @filesize($compiled) ?: 0;
            $tail = $size > 0 ? (@file_get_contents($compiled, false, null, max(0, $size - 500)) ?: '') : '';
            $cache[$compiled] = preg_match('#PATH\s+(\S+?\.blade\.php)#', $tail, $m)
                ? str_replace(base_path().'/', '', $m[1])
                : null;
        }

        return $cache[$compiled];
    }

    // ---------------------------------------------------------------- parameters

    private function buildUrl(RoutingRoute $route, array $context): ?string
    {
        $uri = $route->uri();

        preg_match_all('/\{(\w+)(\?)?\}/', $uri, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            [$placeholder, $param] = $match;
            $optional = isset($match[2]);

            $value = $this->resolveParam($route, $param, $context);

            if ($value === null) {
                if (! $optional) {
                    return null;
                }
                $uri = str_replace('/'.$placeholder, '', $uri);
                continue;
            }

            $uri = str_replace($placeholder, rawurlencode((string) $value), $uri);
        }

        $host = $route->domain() ?: (config('app.host_domain') ?: 'localhost');

        return 'http://'.$host.'/'.ltrim($uri, '/');
    }

    private function resolveParam(RoutingRoute $route, string $param, array $context): string|int|null
    {
        if (array_key_exists($param, self::ENUM_PARAMS)) {
            return self::ENUM_PARAMS[$param];
        }

        if ($param === 'status') {
            return preg_match('/status|toggle|publish/i', $route->getActionMethod().' '.$route->uri()) ? '1' : 'all';
        }

        if ($param === 'type') {
            return $this->typeParam($route);
        }

        if ($param === 'key') {
            return $this->keyParam($route);
        }

        if ($table = $this->boundTable($route, $param)) {
            return $this->firstId($table, $context);
        }

        $named = $this->tableFor(Str::of($param)->replaceLast('_id', '')->toString());
        if ($named && $param !== 'id') {
            return $this->firstId($named, $context);
        }

        $segments = array_reverse(array_filter(
            explode('/', $route->uri()),
            fn ($s) => $s !== '' && ! str_contains($s, '{') && ! in_array($s, self::NOISE_SEGMENTS, true)
        ));

        foreach ($segments as $segment) {
            if ($table = $this->tableFor($segment)) {
                return $this->firstId($table, $context);
            }
        }

        return null;
    }

    private function typeParam(RoutingRoute $route): string
    {
        $uri = $route->uri();

        return match (true) {
            str_contains($uri, 'email-setup'), str_contains($uri, 'email-status') => 'admin',
            str_contains($uri, 'notification-status-change') => 'mail',
            str_contains($uri, 'export'), str_contains($uri, 'disbursement') => 'excel',
            default => 'all',
        };
    }

    private function keyParam(RoutingRoute $route): string
    {
        if (str_contains($route->uri(), 'notification')) {
            return (string) (DB::table('notification_settings')->value('key') ?? 'order_placed');
        }

        return 'name';
    }

    /** Table of a route-model-bound parameter, read from the controller signature. */
    private function boundTable(RoutingRoute $route, string $param): ?string
    {
        $action = $route->getAction('uses');
        if (! is_string($action) || ! str_contains($action, '@')) {
            return null;
        }

        [$class, $method] = explode('@', $action, 2);
        if (! class_exists($class) || ! method_exists($class, $method)) {
            return null;
        }

        foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($parameter->getName() !== $param || ! $type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            if (is_subclass_of($type->getName(), Model::class)) {
                return (new ($type->getName()))->getTable();
            }
        }

        return null;
    }

    private function tableFor(string $word): ?string
    {
        $word = strtolower($word);
        $candidates = [self::TABLES[$word] ?? null, Str::snake(Str::plural(str_replace('-', '_', $word)))];

        foreach (array_filter($candidates) as $table) {
            if ($this->tableExists($table)) {
                return $table;
            }
        }

        return null;
    }

    private function firstId(string $table, array $context): string|int|null
    {
        $query = DB::table($table);

        if ($context['store'] !== null) {
            if ($table === 'stores') {
                return $context['store'];
            }

            foreach (self::STORE_COLUMNS as $column) {
                if ($this->hasColumn($table, $column)) {
                    $scoped = (clone $query)->where($column, $context['store'])->orderBy('id')->value('id');
                    if ($scoped !== null) {
                        return $scoped;
                    }
                }
            }
        }

        return $this->hasColumn($table, 'id') ? $query->orderBy('id')->value('id') : null;
    }

    private function tableExists(string $table): bool
    {
        $this->tables ??= array_flip(array_map(
            fn ($t) => is_array($t) ? $t['name'] : $t,
            Schema::getTables()
        ));

        return isset($this->tables[$table]);
    }

    private function hasColumn(string $table, string $column): bool
    {
        $this->columns[$table] ??= array_flip(Schema::getColumnListing($table));

        return isset($this->columns[$table][$column]);
    }

    // ---------------------------------------------------------------- output

    private function printSummary(array $results): void
    {
        foreach ($results as $panel => $rows) {
            $counts = array_count_values(array_column($rows, 'result'));
            ksort($counts);
            $this->info(strtoupper($panel).': '.count($rows).' routes  '.collect($counts)->map(fn ($n, $k) => "{$k}={$n}")->implode('  '));
        }
    }

    private function markdown(array $results): string
    {
        $md = "# Admin & Vendor Panel Route Audit\n\n";
        $md .= 'Generated '.now()->toDateTimeString()." by `php artisan panel:route-audit`.\n\n";
        $md .= "| Panel | Routes | OK | Redirect | 500 | 500 in one module only | 404 | Other 4xx | Unresolved | Skipped |\n";
        $md .= "|---|---|---|---|---|---|---|---|---|---|\n";

        foreach ($results as $panel => $rows) {
            $c = array_count_values(array_column($rows, 'result'));
            $md .= sprintf("| %s | %d | %d | %d | %d | %d | %d | %d | %d | %d |\n", $panel, count($rows),
                $c['ok'] ?? 0, $c['redirect'] ?? 0, $c['500'] ?? 0, $c['context-500'] ?? 0, $c['404'] ?? 0,
                $c['4xx'] ?? 0, $c['unresolved'] ?? 0, $c['skipped'] ?? 0);
        }

        $sections = [
            '500' => 'Server errors (500 in every context tried)',
            'context-500' => 'Server errors in some module/store contexts (works in another)',
            '404' => 'Not found (404 in every context tried)',
            '4xx' => 'Other client errors',
        ];

        foreach ($results as $panel => $rows) {
            foreach ($sections as $bucket => $title) {
                $hits = array_values(array_filter($rows, fn ($r) => $r['result'] === $bucket));
                if ($hits === []) {
                    continue;
                }

                $md .= "\n## ".ucfirst($panel).": {$title} (".count($hits).")\n\n";
                $md .= "| Route | URL tried | Error | Where |\n|---|---|---|---|\n";
                foreach ($hits as $r) {
                    $md .= sprintf("| `%s` | `%s` | %s | %s |\n",
                        $r['route'] ?: $r['uri'],
                        parse_url((string) $r['url'], PHP_URL_PATH),
                        $this->cell(($r['error'] ?? '').(! empty($r['failed_in']) ? ' — '.implode(', ', $r['failed_in']) : '')),
                        $r['where'] ? '`'.$r['where'].'`' : '');
                }
            }

            $redirects = array_values(array_filter($rows, fn ($r) => $r['result'] === 'redirect'));
            if ($redirects !== []) {
                $md .= "\n## ".ucfirst($panel).': Redirects ('.count($redirects).")\n\n";
                $md .= "| Route | Redirects to | Flash message |\n|---|---|---|\n";
                foreach ($redirects as $r) {
                    $md .= sprintf("| `%s` | `%s` | %s |\n", $r['route'] ?: $r['uri'],
                        parse_url((string) $r['location'], PHP_URL_PATH) ?: $r['location'], $this->cell((string) $r['flash']));
                }
            }

            $other = array_values(array_filter($rows, fn ($r) => in_array($r['result'], ['unresolved', 'skipped'], true)));
            if ($other !== []) {
                $md .= "\n## ".ucfirst($panel).': Not dispatched ('.count($other).")\n\n";
                $md .= "| Route | Uri | Reason |\n|---|---|---|\n";
                foreach ($other as $r) {
                    $md .= sprintf("| `%s` | `%s` | %s |\n", $r['route'] ?: '-', $r['uri'], $r['reason']);
                }
            }
        }

        return $md;
    }

    private function cell(string $text): string
    {
        return str_replace(['|', "\n"], ['\|', ' '], $text);
    }
}
