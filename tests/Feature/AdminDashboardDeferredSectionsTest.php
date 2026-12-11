<?php

namespace Tests\Feature;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Models\Admin;
use App\Services\Admin\AdminDashboardService;
use App\Services\Admin\AdminSidebarCountService;
use App\Support\Cache\ApiCache;
use App\Support\Cache\LockWaitBudget;
use Illuminate\Cache\ArrayStore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The dashboard's stats row and top customers, the dispatch donut and the dispatch rail's badges
 * render inline only when cached. On a miss the page draws a placeholder and fetches the section
 * from a GET endpoint after it loads; that endpoint waits for the result and caches it, so the next
 * render has the section inline again.
 *
 * Feature tests run terminate(), so a page render's after-response build has already filled the
 * cache by the time the next request runs. Every endpoint assertion therefore flushes first, so it
 * is the endpoint's own waiting build that is being tested.
 *
 * Runs on the array cache phpunit.xml sets. The only rows written are the zone-restricted admin and
 * its role, inside the test transaction.
 */
class AdminDashboardDeferredSectionsTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // flush() empties the whole store: only ever do that to the per-test array cache, never to
        // a shared file or database cache an env override might point it at.
        if (! ApiCache::store()->getStore() instanceof ArrayStore) {
            $this->markTestSkipped('needs the array cache store that phpunit.xml sets');
        }

        $admin = Admin::where('role_id', 1)->first() ?? $this->markTestSkipped('needs a super admin');
        $this->admin = $admin;

        ApiCache::flush();
        LockWaitBudget::forget();
        $this->withoutMiddleware(ActivationCheckMiddleware::class);
    }

    public function test_dashboard_stats_are_built_by_their_endpoint_and_then_render_inline(): void
    {
        $module = $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy']);
        $this->signIn($this->admin, ['current_module' => $module]);

        $first = $this->get('/admin');
        $first->assertOk();
        $first->assertSee('data-mdb-deferred="order_stats"', false);
        $first->assertSee('data-mdb-deferred="top_customers"', false);

        ApiCache::flush();
        $response = $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['order_stats']]));
        $response->assertOk();
        $this->assertSame(['order_stats'], array_keys($response->json()));

        $service = app(AdminDashboardService::class);
        $cached = $service->cachedOrderStats('all', $module);
        $this->assertNotNull($cached, 'the endpoint must cache under the key the page reads');

        ApiCache::flush();
        $fresh = $service->orderStats('all', $module);
        $this->assertSame($fresh, $cached);
        $this->assertSame(view('admin-views.partials._dashboard-order-stats', ['data' => $fresh])->render(), $response->json('order_stats'));

        $second = $this->get('/admin');
        $second->assertOk();
        $second->assertDontSee('data-mdb-deferred="order_stats"', false);
        $second->assertSee('mdb-kpis', false);
    }

    public function test_top_customers_are_built_by_their_endpoint_and_then_render_inline(): void
    {
        $module = $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food']);
        $this->signIn($this->admin, ['current_module' => $module]);

        $this->get('/admin')->assertOk()->assertSee('data-mdb-deferred="top_customers"', false);

        ApiCache::flush();
        $response = $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['top_customers']]));
        $response->assertOk();
        $this->assertSame(['top_customers'], array_keys($response->json()));

        $this->assertLeaderboardRendered($response->json('top_customers'));

        $second = $this->get('/admin');
        $second->assertOk();
        $second->assertDontSee('data-mdb-deferred="top_customers"', false);
    }

    public function test_the_sections_endpoint_answers_nothing_it_was_not_asked_for(): void
    {
        $this->signIn($this->admin, ['current_module' => $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food'])]);

        $this->getJson('/admin/dashboard-stats/sections')->assertOk()->assertExactJson([]);
    }

    public function test_the_zone_switch_builds_a_missing_leaderboard_instead_of_answering_empty(): void
    {
        $this->signIn($this->admin, ['current_module' => $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food'])]);
        $this->get('/admin')->assertOk();

        ApiCache::flush();
        $response = $this->postJson('/admin/dashboard-stats/zone', ['zone_id' => 'all']);
        $response->assertOk();

        $this->assertLeaderboardRendered($response->json('top_customers'));
    }

    public function test_parcel_dashboard_defers_on_a_miss_and_renders_inline_on_a_hit(): void
    {
        $module = $this->moduleOfType(['parcel']);
        $this->signIn($this->admin, ['current_module' => $module]);

        $first = $this->get('/admin');
        $first->assertOk();
        $first->assertSee('data-mdb-deferred="order_stats"', false);

        ApiCache::flush();
        $response = $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['order_stats']]));
        $response->assertOk();

        $stats = app(AdminDashboardService::class)->cachedOrderStats('all', $module);
        $this->assertNotNull($stats);
        $this->assertSame(view('admin-views.partials._dashboard-order-stats-parcel', ['data' => $stats])->render(), $response->json('order_stats'));

        $second = $this->get('/admin');
        $second->assertOk();
        $second->assertDontSee('data-mdb-deferred="order_stats"', false);
    }

    public function test_a_zone_restricted_admin_never_reads_the_super_admins_stats(): void
    {
        $module = $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food']);
        $zoneId = DB::table('zones')->orderBy('id')->value('id') ?? $this->markTestSkipped('needs a zone');
        $zoneAdmin = $this->employee((int) $zoneId, ['dashboard']);
        $service = app(AdminDashboardService::class);

        $this->signIn($this->admin, ['current_module' => $module]);
        $this->get('/admin')->assertOk();
        $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['order_stats']]))->assertOk();
        $this->assertNotNull($service->cachedOrderStats('all', $module));

        $this->signIn($zoneAdmin, ['current_module' => $module]);
        $this->assertNull($service->cachedOrderStats('all', $module), 'a zone admin must not share the super admin\'s entry');
        $this->get('/admin')->assertOk()->assertSee('data-mdb-deferred="order_stats"', false);

        $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['order_stats']]))->assertOk();
        $this->assertNotNull($service->cachedOrderStats('all', $module));
        $this->get('/admin')->assertOk()->assertDontSee('data-mdb-deferred="order_stats"', false);
    }

    public function test_an_admin_without_the_dashboard_permission_is_refused_every_dashboard_stats_endpoint(): void
    {
        $refused = $this->employee(null, ['order']);
        $this->signIn($refused, ['current_module' => $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food'])]);
        $endpoints = [
            ['GET', '/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['order_stats']]), []],
            ['POST', '/admin/dashboard-stats/order', ['statistics_type' => 'today']],
            ['POST', '/admin/dashboard-stats/zone', ['zone_id' => 'all']],
            ['POST', '/admin/dashboard-stats/user-overview', ['user_overview' => 'overall']],
            ['POST', '/admin/dashboard-stats/commission-overview', ['commission_overview' => 'this_year']],
        ];

        // A referer, so the refusal's back() has somewhere other than "/" (the home route) to go.
        $from = url('/admin/order/list/all');
        foreach ($endpoints as [$method, $uri, $data]) {
            $response = $this->withHeader('referer', $from)->json($method, $uri, $data);

            // ModulePermissionMiddleware refuses: back with a toastr flash. AdminMiddleware refusing
            // instead (stale session) would go to home or login and flash nothing.
            $response->assertRedirect($from);
            $this->assertNotSame(route('home'), $response->headers->get('Location'), $uri);
            $this->assertStringNotContainsString('/login', (string) $response->headers->get('Location'), $uri);
            $response->assertSessionHas('toastr::messages');
        }

        DB::table('admin_roles')->where('id', $refused->role_id)->update(['modules' => json_encode(['order', 'dashboard'])]);
        $refused->unsetRelation('role');

        foreach ($endpoints as [$method, $uri, $data]) {
            $this->json($method, $uri, $data)->assertOk();
        }
    }

    public function test_a_slow_section_does_not_write_back_over_a_concurrent_session_change(): void
    {
        $module = $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food']);
        $params = ['zone_id' => 'all', 'module_id' => $module, 'statistics_type' => 'overall', 'user_overview' => 'overall', 'commission_overview' => 'this_year', 'business_overview' => 'overall'];
        $this->signIn($this->admin, ['current_module' => $module, 'dash_params' => $params]);

        // While the section is being built, another request (a period switch) stores this_month.
        $stored = null;
        $this->whileBuildingStats(function () use (&$stored, $params) {
            $stored = [session()->getName(), session()->getHandler(), session()->getId()];
            $concurrent = new Store(...$stored);
            $concurrent->start();
            $concurrent->put('dash_params', ['statistics_type' => 'this_month'] + $params);
            $concurrent->save();
        });

        $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['order_stats']]))->assertOk();

        $this->assertNotNull($stored, 'the section must have been built');
        $after = new Store(...$stored);
        $after->start();
        $this->assertSame('this_month', $after->get('dash_params')['statistics_type'] ?? null);
    }

    public function test_a_section_request_leaves_a_pending_flash_and_the_previous_url_alone(): void
    {
        $this->signIn($this->admin, ['current_module' => $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food'])]);

        // What the stored session holds when the request reads it: a toastr line flashed for the
        // next page, and the page the admin was on. A session save would age the one and replace
        // the other with this request's in-memory copy.
        $stored = null;
        $this->whileBuildingStats(function () use (&$stored) {
            $stored = [session()->getName(), session()->getHandler(), session()->getId()];
            $other = new Store(...$stored);
            $other->start();
            $other->flash('status', 'saved elsewhere');
            $other->setPreviousUrl('https://example.test/admin/order/list/all');
            // Written raw: Store::save() would age the flash it was just given.
            $stored[1]->write($stored[2], serialize($other->all()));
        });

        $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['order_stats']]))->assertOk();

        $this->assertNotNull($stored, 'the section must have been built');
        $after = new Store(...$stored);
        $after->start();
        $this->assertSame('saved elsewhere', $after->get('status'));
        $this->assertContains('status', $after->get('_flash.new', []), 'the flash must still be pending');
        $this->assertSame('https://example.test/admin/order/list/all', $after->previousUrl());
    }

    public function test_a_cold_dashboard_render_leaves_the_leaderboard_to_its_placeholder_request(): void
    {
        $this->signIn($this->admin, ['current_module' => $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food'])]);
        $service = app(AdminDashboardService::class);

        // terminate() runs here, so an after-response build would already have filled the cache.
        $this->get('/admin')->assertOk()->assertSee('data-mdb-deferred="top_customers"', false);
        $this->assertNull($service->topCustomers(['zone_id' => 'all'], defer: true), 'the page must not build the leaderboard itself');

        $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['top_customers']]))->assertOk();
        $this->assertNotNull($service->topCustomers(['zone_id' => 'all'], defer: true));
    }

    public function test_the_users_dashboard_still_builds_the_leaderboard_after_its_response(): void
    {
        $this->signIn($this->admin);

        $this->get('/admin/users')->assertOk();

        // It shows no placeholder, so its after-response build is the only one there is.
        $this->assertNotNull(app(AdminDashboardService::class)->topCustomers(['zone_id' => 'all'], defer: true));
    }

    public function test_dispatch_donut_is_built_by_its_endpoint_and_then_renders_inline(): void
    {
        $this->signIn($this->admin);

        $first = $this->get('/admin/dispatch');
        $first->assertOk();
        $first->assertSee('data-mdb-deferred="active_orders"', false);

        ApiCache::flush();
        $donut = $this->getJson('/admin/dispatch/active-orders');
        $donut->assertOk();

        $stats = app(AdminDashboardService::class)->cachedOrderStats('all', null);
        $this->assertNotNull($stats);
        $this->assertSame(view('admin-views.partials._dispatch-active-orders', ['data' => $stats])->render(), $donut->json('active_orders'));

        $second = $this->get('/admin/dispatch');
        $second->assertOk();
        $second->assertDontSee('data-mdb-deferred="', false);
        $second->assertSee('data-mdb-chart="users"', false);
    }

    public function test_dispatch_badges_equal_a_raw_count_and_then_render_inline(): void
    {
        $this->signIn($this->admin);

        $modules = DB::table('modules')->whereNotIn('module_type', ['rental', 'ride-share'])->where('status', 1)
            ->pluck('module_type', 'id');
        if ($modules->isEmpty()) {
            $this->markTestSkipped('needs an active dispatch module');
        }

        $this->get('/admin/dispatch')->assertOk()->assertSee('data-dispatch-count="unassigned"', false);

        ApiCache::flush();
        $response = $this->getJson('/admin/dispatch/sidebar-counts?'.http_build_query(['modules' => $modules->keys()->all()]));
        $response->assertOk();

        foreach ($modules as $id => $type) {
            $this->assertSame($this->rawCounts((int) $id, $type === 'parcel'), $response->json((string) $id), "module {$id}");
        }

        $second = $this->get('/admin/dispatch');
        $second->assertOk();
        $second->assertDontSee('data-dispatch-count="', false);
    }

    public function test_the_badge_endpoint_counts_only_modules_the_rail_shows(): void
    {
        $this->signIn($this->admin);

        $hidden = DB::table('modules')
            ->where(fn ($q) => $q->whereIn('module_type', ['rental', 'ride-share'])->orWhere('status', 0))
            ->pluck('id')->all();

        $this->getJson('/admin/dispatch/sidebar-counts?'.http_build_query(['modules' => array_merge($hidden, ['x'])]))
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_a_dispatch_only_role_reaches_the_dispatch_screen_and_its_endpoints(): void
    {
        $dispatcher = $this->employee(null, ['dispatch']);
        $this->signIn($dispatcher);
        $modules = DB::table('modules')->whereNotIn('module_type', ['rental', 'ride-share'])->where('status', 1)->pluck('id')->all();
        if ($modules === []) {
            $this->markTestSkipped('needs an active dispatch module');
        }

        $this->get('/admin/dispatch')->assertOk();
        $this->getJson('/admin/dispatch/active-orders')->assertOk()->assertJsonStructure(['active_orders']);
        $this->getJson('/admin/dispatch/sidebar-counts?'.http_build_query(['modules' => $modules]))->assertOk()
            ->assertJsonStructure(array_fill_keys(array_map('strval', $modules), ['unassigned', 'ongoing']));
    }

    public function test_a_zone_restricted_admin_gets_badges_only_for_modules_in_their_zone(): void
    {
        $zoneId = (int) (DB::table('module_zone')->orderBy('zone_id')->value('zone_id')
            ?? DB::table('zones')->orderBy('id')->value('id')
            ?? $this->markTestSkipped('needs a zone'));

        // An active rail module that serves no zone at all, so a zone admin must never see it.
        $zoneless = DB::table('modules')->insertGetId([
            'module_name' => 'Deferred sections zoneless', 'module_type' => 'grocery', 'status' => 1,
            'theme_id' => 1, 'stores_count' => 0, 'all_zone_service' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $active = DB::table('modules')->whereNotIn('module_type', ['rental', 'ride-share'])->where('status', 1)->pluck('id')->all();
        $inZone = DB::table('module_zone')->where('zone_id', $zoneId)->whereIn('module_id', $active)->distinct()->pluck('module_id')
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        $this->signIn($this->employee($zoneId, ['dispatch']));

        $response = $this->getJson('/admin/dispatch/sidebar-counts?'.http_build_query(['modules' => $active]));
        $response->assertOk();

        $returned = array_map('intval', array_keys((array) $response->json()));
        sort($returned);
        $this->assertNotContains($zoneless, $returned);
        $this->assertSame($inZone, $returned);
    }

    public function test_a_wait_that_runs_out_answers_still_building_and_builds_nothing(): void
    {
        $module = $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food']);
        $this->signIn($this->admin, ['current_module' => $module]);
        $this->get('/admin')->assertOk();
        ApiCache::flush();

        // Another request holds every build lock, and waits give up at once.
        config(['api_cache.lock_wait' => 0]);
        $service = app(AdminDashboardService::class);
        $context = (new \ReflectionMethod(AdminDashboardService::class, 'orderStatsContext'))->invoke($service, 'all', $module);
        $locks = ApiCache::store()->getStore();
        $this->assertTrue($locks->lock('lock:'.ApiCache::key('admin_dashboard', $context), 300)->get());
        $this->assertTrue($locks->lock('illuminate:cache:flexible:lock:'.ApiCache::key('admin_top_customers', ['zone' => 'all']), 300)->get());

        $stats = $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['order_stats']]));
        $stats->assertOk();
        $this->assertStringContainsString('data-mdb-deferred="order_stats"', $stats->json('order_stats'));
        $this->assertNull($service->cachedOrderStats('all', $module), 'a waiter must not build beside the holder');

        $leaders = $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['top_customers']]));
        $leaders->assertOk();
        $this->assertStringContainsString('data-mdb-deferred="top_customers"', $leaders->json('top_customers'));
        $this->assertNull($service->topCustomers(['zone_id' => 'all'], defer: true), 'a waiter must not build beside the holder');

        // The zone switch has no placeholder of its own on the page: it answers the two cards as
        // placeholders, which the page then fetches like a first render's.
        $zone = $this->postJson('/admin/dashboard-stats/zone', ['zone_id' => 'all']);
        $zone->assertOk();
        $this->assertStringContainsString('data-mdb-deferred="order_stats"', $zone->json('order_stats'));
        $this->assertStringContainsString('data-mdb-deferred="top_customers"', $zone->json('top_customers'));
        $this->assertNull($service->topCustomers(['zone_id' => 'all'], defer: true));
    }

    public function test_a_badge_wait_that_runs_out_answers_null_and_counts_nothing(): void
    {
        $this->signIn($this->admin);
        $module = (int) (DB::table('modules')->whereNotIn('module_type', ['rental', 'ride-share'])->where('status', 1)->orderBy('id')->value('id')
            ?? $this->markTestSkipped('needs an active dispatch module'));

        config(['api_cache.lock_wait' => 0]);
        $key = (new \ReflectionMethod(AdminSidebarCountService::class, 'dispatchKey'))->invoke(null, $module);
        $this->assertTrue(ApiCache::store()->getStore()->lock('lock:'.$key, 300)->get());

        $response = $this->getJson('/admin/dispatch/sidebar-counts?'.http_build_query(['modules' => [$module]]));
        $response->assertOk();
        $this->assertSame([(string) $module => null], $response->json());
        $this->assertNull(AdminSidebarCountService::cachedDispatch($module));
    }

    public function test_the_zone_switch_spends_one_wait_budget_across_both_of_its_locks(): void
    {
        $module = $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food']);
        $this->signIn($this->admin, ['current_module' => $module]);
        $this->get('/admin')->assertOk();
        ApiCache::flush();

        // Per lock, holding both would cost two full waits (about 4 s); per request, one.
        config(['api_cache.lock_wait' => 2]);
        $service = app(AdminDashboardService::class);
        $context = (new \ReflectionMethod(AdminDashboardService::class, 'orderStatsContext'))->invoke($service, 'all', $module);
        $locks = ApiCache::store()->getStore();
        $this->assertTrue($locks->lock('lock:'.ApiCache::key('admin_dashboard', $context), 300)->get());
        $this->assertTrue($locks->lock('illuminate:cache:flexible:lock:'.ApiCache::key('admin_top_customers', ['zone' => 'all']), 300)->get());

        $started = microtime(true);
        $zone = $this->postJson('/admin/dashboard-stats/zone', ['zone_id' => 'all']);
        $elapsed = microtime(true) - $started;

        $zone->assertOk();
        $this->assertLessThan(3.0, $elapsed, 'both waits must share the one 2 s budget');
        $this->assertStringContainsString('data-mdb-deferred="order_stats"', $zone->json('order_stats'));
        $this->assertStringContainsString('data-mdb-deferred="top_customers"', $zone->json('top_customers'));
        $this->assertNull($service->cachedOrderStats('all', $module));
        $this->assertNull($service->topCustomers(['zone_id' => 'all'], defer: true));
    }

    public function test_the_badge_loop_spends_one_wait_budget_across_its_modules(): void
    {
        $this->signIn($this->admin);
        $modules = DB::table('modules')->whereNotIn('module_type', ['rental', 'ride-share'])->where('status', 1)
            ->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($modules) < 2) {
            $this->markTestSkipped('needs two active dispatch modules');
        }

        config(['api_cache.lock_wait' => 2]);
        $dispatchKey = new \ReflectionMethod(AdminSidebarCountService::class, 'dispatchKey');
        foreach ($modules as $module) {
            $this->assertTrue(ApiCache::store()->getStore()->lock('lock:'.$dispatchKey->invoke(null, $module), 300)->get());
        }

        $started = microtime(true);
        $response = $this->getJson('/admin/dispatch/sidebar-counts?'.http_build_query(['modules' => $modules]));
        $elapsed = microtime(true) - $started;

        $response->assertOk();
        $this->assertLessThan(3.0, $elapsed, 'the modules\' waits must share the one 2 s budget');
        $this->assertSame(array_fill_keys(array_map('strval', $modules), null), $response->json());
        foreach ($modules as $module) {
            $this->assertNull(AdminSidebarCountService::cachedDispatch($module));
        }
    }

    public function test_every_request_starts_with_a_full_wait_budget(): void
    {
        $this->signIn($this->admin, ['current_module' => $this->moduleOfType(['grocery', 'ecommerce', 'pharmacy', 'food'])]);

        config(['api_cache.lock_wait' => 1]);
        $this->assertTrue(ApiCache::store()->getStore()->lock('illuminate:cache:flexible:lock:'.ApiCache::key('admin_top_customers', ['zone' => 'all']), 300)->get());

        // A budget carried over from the first request would let the second give up at once.
        foreach ([1, 2] as $attempt) {
            $started = microtime(true);
            $this->getJson('/admin/dashboard-stats/sections?'.http_build_query(['sections' => ['top_customers']]))->assertOk();
            $this->assertGreaterThan(0.6, microtime(true) - $started, "request {$attempt} must wait out its own budget");
        }
    }

    private function signIn(Admin $admin, array $session = []): void
    {
        $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token] + $session);
    }

    private function moduleOfType(array $types): int
    {
        return (int) (DB::table('modules')->whereIn('module_type', $types)->where('status', 1)->orderBy('id')->value('id')
            ?? $this->markTestSkipped('needs an active '.implode('/', $types).' module'));
    }

    /** An employee who passes AdminMiddleware, so only the module permission can refuse them. */
    private function employee(?int $zoneId, array $modules): Admin
    {
        $roleId = DB::table('admin_roles')->insertGetId(['name' => 'deferred-sections-test', 'modules' => json_encode($modules), 'status' => 1]);

        return Admin::forceCreate([
            'f_name' => 'Deferred',
            'l_name' => 'Sections',
            'email' => 'deferred-sections-'.Str::random(8).'@example.test',
            'password' => bcrypt(Str::random(16)),
            'role_id' => $roleId,
            'zone_id' => $zoneId,
            'is_logged_in' => 1,
            'login_remember_token' => Str::random(32),
        ]);
    }

    /**
     * Binds a dashboard service that runs $meanwhile at the start of every order-stats build, i.e.
     * while a sections request is in flight, after StartSession has read the session.
     */
    private function whileBuildingStats(\Closure $meanwhile): void
    {
        $this->app->instance(AdminDashboardService::class, new class($meanwhile) extends AdminDashboardService
        {
            public function __construct(private \Closure $meanwhile) {}

            public function orderStats($zone_id, $module_id): array
            {
                ($this->meanwhile)();

                return parent::orderStats($zone_id, $module_id);
            }
        });
    }

    /**
     * Every customer the cached leaderboard holds appears in the rendered card, and the leaderboard
     * is not empty when the data has a delivered order by a registered customer.
     */
    private function assertLeaderboardRendered(?string $html): void
    {
        $this->assertIsString($html);
        $this->assertStringNotContainsString('data-mdb-deferred="', $html);

        $leaders = app(AdminDashboardService::class)->topCustomers(['zone_id' => 'all'], defer: true);
        $this->assertNotNull($leaders, 'the request must have cached the leaderboard');

        $hasDelivered = DB::table('orders')->where('order_status', 'delivered')->where('is_guest', 0)->whereNotNull('user_id')
            ->whereIn('user_id', DB::table('users')->select('id'))->exists();
        if ($hasDelivered) {
            $this->assertNotEmpty($leaders->all());
        }

        foreach ($leaders as $customer) {
            $this->assertStringContainsString(route('admin.users.customer.view', [$customer->id]), $html);
        }
    }

    /**
     * The two badges written out against the orders table, not through the Order scopes the
     * service uses: SearchingForDeliveryman / Ongoing, OrderScheduledIn(30) with its grouped OR,
     * StoreOrder / ParcelOrder, and the repeat_container global scope.
     */
    private function rawCounts(int $moduleId, bool $isParcel): array
    {
        $now = now()->toDateTimeString();
        $until = now()->addMinutes(30)->toDateTimeString();

        $base = fn () => DB::table('orders')
            ->where('module_id', $moduleId)
            ->whereIn('order_type', $isParcel ? ['parcel'] : ['take_away', 'delivery'])
            ->where(fn ($q) => $q->whereNull('repeat_type')->orWhereNotNull('parent_order_id'))
            // AND binds tighter than OR, exactly as the scope's SQL reads.
            ->whereRaw('((created_at <> schedule_at and schedule_at between ? and ?) or schedule_at < ? or created_at = schedule_at)', [$now, $until, $now]);

        return [
            'unassigned' => $base()->whereNull('delivery_man_id')->whereIn('order_type', ['delivery', 'parcel'])
                ->whereNotIn('order_status', ['delivered', 'failed', 'canceled', 'refund_requested', 'refund_request_canceled', 'refunded'])->count(),
            'ongoing' => $base()->whereIn('order_status', ['accepted', 'confirmed', 'processing', 'handover', 'picked_up'])->count(),
        ];
    }
}
