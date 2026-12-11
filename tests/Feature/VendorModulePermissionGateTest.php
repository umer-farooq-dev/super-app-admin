<?php

namespace Tests\Feature;

use App\Models\EmployeeRole;
use App\Models\Store;
use App\Models\Vendor;
use App\Navigation\VendorNav;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * Phase 3, the other half (QA Vendor-46/47): what the registry now GUARDS.
 *
 * Three things ride together here because they fail as one:
 *
 *  - C1 moved eleven Service / Rental / Reels keys into `VendorNav::units()`, which means
 *    `can()` now applies a capability condition where it used to fall through to the bare role
 *    check. Every page those keys guard has to still open for the owner and for a role that holds
 *    the key, and has to stay shut for one that does not.
 *  - C5 fixed three sidebars that drew a link on one key while the route behind it was guarded by
 *    another, so the link was offered and then answered "Access denied".
 *  - C6 put real permissions on `vendor.business.*`, which is the only part of this phase that can
 *    lock a vendor out of their own panel: each key has to refuse its own pages and nothing else,
 *    a role saved before the split has to keep working, and no refusal may bounce.
 *
 * The role form itself is `VendorRoleFormVendorWideTest`.
 */
class VendorModulePermissionGateTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    /**
     * The eleven keys C1 absorbed: the page each one guards, which kind of provider it lives on,
     * and the sidebar marker that must disappear with the permission.
     *
     * The markers are the sidebars' own `data-id` / `data-section` attributes rather than route
     * URLs: a dashboard card can link the same page, which would make an absence assertion pass
     * while the sidebar was still drawing the item (the trap ServiceUnderReviewTest records).
     */
    private const MOVED_KEYS = [
        'service_management' => ['vendor.service.list', 'service', 'data-id="ssm-srv-list"'],
        'service_booking' => ['vendor.service.booking.list', 'service', 'data-id="sbk-all"'],
        // `service_request` has no nav item of its own; it widens the Bookings rail's condition.
        'service_request' => ['vendor.service.service-request.list', 'service', 'data-section="bookings"'],
        'custom_request' => ['vendor.service.custom-request.list', 'service', 'data-id="sbk-cust"'],
        'serviceman' => ['vendor.service.serviceman.list', 'service', null],
        'trip' => ['vendor.trip.list', 'rental', 'data-id="rt-pending"'],
        'vehicle' => ['vendor.vehicle.list', 'rental', 'data-id="rf-vl"'],
        'driver' => ['vendor.driver.list', 'rental', null],
        'marketing' => ['vendor.rental_banner.list', 'rental', 'data-id="rm-ban"'],
        'report' => ['vendor.service.report.earning-report', 'service', 'data-section="reports"'],
        'reels' => ['vendor.reels.index', 'grocery', 'data-id="mk-rll"'],
    ];

    private const BUSINESS_PAGES = [
        'business_overview' => ['vendor.business.dashboard'],
        'store_management' => ['vendor.business.stores.index', 'vendor.business.stores.requests', 'vendor.business.stores.create'],
        'business_settings' => ['vendor.business.settings.index', 'vendor.business.settings.notifications'],
    ];

    private Vendor $vendor;

    /** @var array<string, Store> */
    private array $stores = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Service') || ! addon_published_status('Rental')) {
            $this->markTestSkipped('this phase spans the Service and Rental sidebars; both addons must be published');
        }

        $grocery = $this->storeTemplateOrSkip('grocery');
        $this->vendor = $this->makeVendor($grocery->zone_id);

        // One vendor running all three kinds: that is the shape the whole phase is about, and it
        // is the only way the Business sidebar shows the courier, driver and serviceman rails at
        // once. Every provider is put in the vendor's own zone -- the serviceman and driver
        // eligibility queries are zone-scoped.
        foreach (['grocery', 'service', 'rental'] as $type) {
            $this->stores[$type] = $this->copyStoreTo($this->vendor, $this->storeTemplateOrSkip($type), [
                'zone_id' => $this->vendor->zone_id,
                'self_delivery_system' => 1,
            ]);
        }
    }

    /** The store the panel must be on for a page of this kind. */
    private function storeFor(string $kind): Store
    {
        return $this->stores[$kind];
    }

    private function roleWith(array $modules): EmployeeRole
    {
        return $this->makeRole($this->vendor, $modules, $this->stores['grocery']);
    }

    /**
     * C1's risk, stated in the plan: adding a unit adds a condition, so `can()` can now answer
     * false where it answered true. The owner must reach all eleven pages on a provider of the
     * right kind.
     */
    public function test_the_owner_opens_every_page_the_eleven_moved_keys_guard(): void
    {
        foreach (self::MOVED_KEYS as $key => [$route, $kind, ]) {
            $this->assertSame(200, $this->asVendor($this->vendor, $this->storeFor($kind))->get(route($route))->getStatusCode(),
                "the owner must still open {$route} ({$key})");
        }
    }

    public function test_each_moved_key_opens_its_page_only_for_a_role_that_holds_it(): void
    {
        foreach (self::MOVED_KEYS as $key => [$route, $kind, ]) {
            $store = $this->storeFor($kind);

            $granted = $this->makeEmployee($this->vendor, $this->roleWith([$key, 'dashboard']), $store);
            $this->assertSame(200, $this->asEmployee($granted, $store)->get(route($route))->getStatusCode(),
                "a role holding {$key} must open {$route}");

            // A role with a permission of its own, so the refusal is about {$key} and not about
            // being an employee with nothing at all.
            $without = $this->makeEmployee($this->vendor, $this->roleWith(['dashboard', 'order']), $store);
            $refused = $this->asEmployee($without, $store)->get(route($route));
            $this->assertTrue($refused->isRedirect(), "a role without {$key} must not open {$route}");
        }
    }

    /**
     * ...and the sidebar does not offer the way in either. Read on the module dashboard of the
     * provider the key lives on, which is the page the employee does open.
     */
    public function test_the_sidebar_draws_a_moved_key_only_for_a_role_that_holds_it(): void
    {
        $dashboards = [
            'service' => 'vendor.service.dashboard',
            'rental' => 'vendor.providerDashboard',
            'grocery' => 'vendor.dashboard',
        ];

        foreach (self::MOVED_KEYS as $key => [, $kind, $marker]) {
            if ($marker === null) {
                // `serviceman` and `driver` draw nothing on a store sidebar: they are the
                // vendor's and are managed from the BUSINESS sidebar (decision #33), whose rails
                // the cases further down cover.
                continue;
            }

            $store = $this->storeFor($kind);
            $dashboard = route($dashboards[$kind]);

            $granted = $this->makeEmployee($this->vendor, $this->roleWith([$key, 'dashboard']), $store);
            $this->asEmployee($granted, $store)->get($dashboard)->assertOk()->assertSee($marker, false);

            $without = $this->makeEmployee($this->vendor, $this->roleWith(['dashboard', 'order']), $store);
            $this->asEmployee($without, $store)->get($dashboard)->assertOk()->assertDontSee($marker, false);
        }
    }

    /**
     * C3, both halves. The box is drawn for a service provider (asserted in
     * `VendorRoleFormVendorWideTest`) AND the page behind it opens.
     *
     * The form half alone was not enough: `VendorNav::can('campaign')` goes through
     * `Helpers::employee_module_permission_check()` to `Helpers::storeCapability('campaign')`,
     * which read `(bool) config('module.service.promotions')` = false and so refused
     * `vendor.service.campaign.list` to everyone, the OWNER included. `promotions` says the module
     * uses the CORE campaign screens; the Service module ships its own and guards them with
     * `module:campaign`, so `storeCapability()` carries the same "or it is service" arm
     * `applicable()` does.
     */
    public function test_the_service_campaign_page_opens_for_the_owner_and_a_granted_employee(): void
    {
        $service = $this->stores['service'];

        $this->asVendor($this->vendor, $service)->get(route('vendor.service.campaign.list'))->assertOk();

        $employee = $this->makeEmployee($this->vendor, $this->roleWith(['campaign', 'dashboard']), $service);
        $this->asEmployee($employee, $service)->get(route('vendor.service.campaign.list'))->assertOk();

        // ...and a role without it is still refused, so the arm widened the capability, not the gate.
        $without = $this->makeEmployee($this->vendor, $this->roleWith(['dashboard']), $service);
        $this->asEmployee($without, $service)->get(route('vendor.service.campaign.list'))->assertRedirect();
    }

    /**
     * Vendor-46. The Service sidebar drew "New advertisement" on `coupon` in the v2 file and on
     * "any advertisement key" in the v1 file, while `vendor.advertisement.create` is guarded by
     * `module:advertisement`.
     *
     * Both files are asserted at once, by counting: a service store page renders the v1 partial
     * AND the v2 partial, so the create link appears exactly twice when it is allowed and never
     * when it is not. Counting is what pins BOTH files -- an assertion on presence alone would
     * stay green with one of them still wrong.
     */
    public function test_the_service_sidebars_advertisement_link_follows_the_advertisement_permission(): void
    {
        $service = $this->stores['service'];
        $dashboard = route('vendor.service.dashboard');
        $createLink = route('vendor.advertisement.create');

        // The old v2 gate: `coupon`. The old v1 gate: `advertisement_list` was enough.
        $wrongKeys = $this->makeEmployee($this->vendor, $this->roleWith(['dashboard', 'coupon', 'advertisement_list']), $service);
        $html = $this->asEmployee($wrongKeys, $service)->get($dashboard)->assertOk()->getContent();

        $this->assertSame(0, substr_count($html, $createLink),
            'neither sidebar may offer the advertisement form to a role that cannot open it');

        $granted = $this->makeEmployee($this->vendor, $this->roleWith(['dashboard', 'advertisement']), $service);
        $html = $this->asEmployee($granted, $service)->get($dashboard)->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, $createLink),
            'both the v1 and the v2 service sidebar must still offer it to a role that holds `advertisement`');
        $this->assertStringContainsString('data-id="smk-adc"', $html, 'the v2 item specifically');

        // And the owner keeps both, which is C5's "must not break".
        $html = $this->asVendor($this->vendor, $service)->get($dashboard)->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, $createLink));
    }

    /**
     * Vendor-46, the Business sidebar half: the courier, driver and serviceman rails were drawn on
     * `staffSections` alone -- a capability, "does this vendor run such a store" -- while their
     * routes are guarded by `deliveryman_list`, `driver` and `serviceman`.
     */
    public function test_the_business_rails_need_the_capability_and_the_permission(): void
    {
        $rails = ['ops' => 'deliveryman_list', 'drivers' => 'driver', 'servicemen' => 'serviceman'];

        // The vendor runs all three kinds, so the owner sees all three rails: C5 must not take a
        // rail away from them.
        $html = $this->asVendor($this->vendor)->get(route('vendor.business.dashboard'))->assertOk()->getContent();

        foreach (array_keys($rails) as $rail) {
            $this->assertStringContainsString('data-section="'.$rail.'"', $html, "the owner must still see the {$rail} rail");
        }

        // An employee granted the courier permission alone: the ops rail, and not the other two.
        $employee = $this->makeEmployee(
            $this->vendor,
            $this->roleWith(['business_management', 'business_overview', 'deliveryman_list']),
        );
        $html = $this->asEmployee($employee)->get(route('vendor.business.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-section="ops"', $html);
        $this->assertStringNotContainsString('data-section="drivers"', $html);
        $this->assertStringNotContainsString('data-section="servicemen"', $html);

        // ...and the rail they do see opens.
        $this->asEmployee($employee)->get(route('vendor.delivery-man.list'))->assertOk();

        // The other direction, which is what the fix actually changed: this vendor DOES run a
        // self-delivery store, a rental provider and a service provider, so `staffSections` is
        // true for all three -- and a role holding none of the three keys must still see none of
        // the rails. Without this case, dropping the permission half of any one rail goes unnoticed.
        $noStaff = $this->makeEmployee(
            $this->vendor,
            $this->roleWith(['business_management', 'business_overview', 'employee']),
        );
        $html = $this->asEmployee($noStaff)->get(route('vendor.business.dashboard'))->assertOk()->getContent();

        foreach (array_keys($rails) as $rail) {
            $this->assertStringNotContainsString('data-section="'.$rail.'"', $html,
                "the {$rail} rail is drawn on capability alone: the permission its routes are guarded by is not being read");
        }
    }

    /**
     * The capability half still holds: the permission alone must not draw a rail onto an empty
     * list. A vendor with no rental provider has no Drivers rail however the role reads.
     */
    public function test_a_rail_is_not_drawn_for_a_vendor_who_runs_no_such_provider(): void
    {
        $grocery = $this->storeTemplateOrSkip('grocery');
        $vendor = $this->makeVendor($grocery->zone_id);
        $this->copyStoreTo($vendor, $grocery, ['self_delivery_system' => 1]);

        $html = $this->asVendor($vendor)->get(route('vendor.business.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-section="ops"', $html, 'they do run a self-delivery store');
        $this->assertStringNotContainsString('data-section="drivers"', $html);
        $this->assertStringNotContainsString('data-section="servicemen"', $html);
    }

    /**
     * Vendor-47. Each of the three new keys refuses its own pages and nothing else, and the
     * refusal lands somewhere that renders -- asserted by following the chain to a 200.
     *
     * `followTo()` is used rather than `followingRedirects()` on purpose: a redirect loop, which is
     * the failure mode these guards could introduce, would make `followingRedirects()` hang
     * instead of fail.
     */
    public function test_each_business_key_refuses_its_own_pages_and_nothing_else(): void
    {
        $all = array_keys(self::BUSINESS_PAGES);

        foreach ($all as $denied) {
            $modules = array_merge([StoreContext::BUSINESS_PERMISSION], array_values(array_diff($all, [$denied])));
            $employee = $this->makeEmployee($this->vendor, $this->roleWith($modules));

            foreach (self::BUSINESS_PAGES as $key => $routes) {
                foreach ($routes as $route) {
                    $this->asEmployee($employee);

                    if ($key === $denied) {
                        $this->assertTrue($this->get(route($route))->isRedirect(),
                            "{$route} must be refused to a role without {$denied}");
                    } else {
                        $this->assertSame(200, $this->get(route($route))->getStatusCode(),
                            "{$route} must not be collateral damage of denying {$denied}");
                    }

                    // Either way the actor ends up on a page that renders, in a bounded number of
                    // hops: no "Access denied" ping-pong.
                    $this->asEmployee($employee);
                    $this->followTo(route($route))->assertOk();
                }
            }
        }
    }

    public function test_a_role_holding_all_three_keys_opens_every_business_page(): void
    {
        $employee = $this->makeEmployee($this->vendor, $this->roleWith([
            StoreContext::BUSINESS_PERMISSION, 'business_overview', 'store_management', 'business_settings',
        ]));

        foreach (array_merge(...array_values(self::BUSINESS_PAGES)) as $route) {
            $this->assertSame(200, $this->asEmployee($employee)->get(route($route))->getStatusCode(), $route);
        }

        $this->asEmployee($employee)
            ->get(route('vendor.business.stores.show', $this->stores['grocery']->id))->assertOk();
    }

    /**
     * The C6 regression test: a role saved before this phase holds `business_management` and
     * nothing finer. The 2026_11_01_000001 migration appends the three keys to exactly those rows,
     * and after it has run that role must still reach every Business page it reached before.
     *
     * The migration is run here against a role built the old way, rather than trusting that it has
     * already run on this machine -- that is the whole backward-compatibility claim.
     */
    public function test_a_legacy_business_role_still_opens_every_business_page_after_the_migration(): void
    {
        $legacy = $this->roleWith(['order', StoreContext::BUSINESS_PERMISSION, 'employee', 'wallet_management', 'wallet']);
        $untouched = $this->roleWith(['order', 'item']);
        $employee = $this->makeEmployee($this->vendor, $legacy);

        // Before: the finer keys are not there, so the guards refuse.
        $this->asEmployee($employee)->get(route('vendor.business.dashboard'))->assertRedirect();

        $this->runBusinessPermissionMigration();

        $this->assertEqualsCanonicalizing(
            ['order', StoreContext::BUSINESS_PERMISSION, 'employee', 'wallet_management', 'wallet', 'business_overview', 'store_management', 'business_settings'],
            (array) json_decode(EmployeeRole::findOrFail($legacy->id)->modules),
        );
        $this->assertSame(['order', 'item'], (array) json_decode(EmployeeRole::findOrFail($untouched->id)->modules),
            'a role that never had business_management must not be given the Business level by a data migration');

        foreach (array_merge(...array_values(self::BUSINESS_PAGES)) as $route) {
            $this->assertSame(200, $this->asEmployee($employee)->get(route($route))->getStatusCode(), $route);
        }

        $this->asEmployee($employee)
            ->get(route('vendor.business.stores.show', $this->stores['grocery']->id))->assertOk();
    }

    /** Running it twice must not double the keys, because it may well be run twice. */
    public function test_the_migration_is_idempotent(): void
    {
        $role = $this->roleWith([StoreContext::BUSINESS_PERMISSION]);

        $this->runBusinessPermissionMigration();
        $once = EmployeeRole::findOrFail($role->id)->modules;
        $this->runBusinessPermissionMigration();

        $this->assertSame($once, EmployeeRole::findOrFail($role->id)->modules);
    }

    /**
     * The loop C6 was most likely to introduce: an employee at the Business level with no store
     * selected whose role opens none of the Business pages.
     *
     * `VendorMiddleware::storeGate()` used to send a store-less actor to
     * `vendor.business.dashboard` by name; with `module:business_overview` on it, that refusal went
     * to `vendor.dashboard`, which came straight back here. It now asks
     * `VendorNav::businessLandingUrl()`, which always answers with something the actor can open --
     * failing that, one of their own stores.
     */
    public function test_an_actor_with_no_business_page_of_their_own_still_lands_somewhere(): void
    {
        $employee = $this->makeEmployee($this->vendor, $this->roleWith([StoreContext::BUSINESS_PERMISSION, 'order']));

        $this->asEmployee($employee);
        $this->followTo(route('vendor.dashboard'))->assertOk();

        $this->asEmployee($employee);
        $this->followTo(route('vendor.business.dashboard'))->assertOk();
    }

    /** An owner is never refused by a `module:` guard: `storeCapability()` answers null, so can() is true. */
    public function test_an_owner_opens_every_business_page(): void
    {
        foreach (array_merge(...array_values(self::BUSINESS_PAGES)) as $route) {
            $this->assertSame(200, $this->asVendor($this->vendor)->get(route($route))->getStatusCode(), $route);
        }
    }

    /**
     * The rails and panels the Business sidebar draws for the three new keys follow them, so an
     * employee is not offered a page that answers "Access denied".
     */
    public function test_the_business_sidebar_follows_the_three_new_keys(): void
    {
        $employee = $this->makeEmployee($this->vendor, $this->roleWith([
            StoreContext::BUSINESS_PERMISSION, 'business_overview', 'employee',
        ]));

        $html = $this->asEmployee($employee)->get(route('vendor.business.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-section="dashboard"', $html);
        $this->assertStringNotContainsString('data-section="stores"', $html, 'no store_management, no Store management rail');
        $this->assertStringNotContainsString('data-panel="stores"', $html);
        $this->assertStringNotContainsString('data-section="settings"', $html, 'no business_settings, no Business setting rail');
        $this->assertStringNotContainsString('data-panel="settings"', $html);
        $this->assertStringContainsString('data-section="team"', $html, 'the Employees rail is unaffected');
    }

    private function runBusinessPermissionMigration(): void
    {
        $migration = require base_path('database/migrations/2026_11_01_000001_grant_business_level_permissions_to_existing_roles.php');

        $migration->up();
    }

    /**
     * The zero-store case, which is where the landing fallback actually runs.
     *
     * Every candidate `businessLandingUrl()` walks is `module:`-guarded, so when a role can open
     * none of them AND the vendor has no store to switch to, there is no URL that is safe to
     * return -- returning `vendor.business.dashboard` there sent the actor back into the refusal
     * that called the method, and the two ping-ponged until the browser gave up. It returns null
     * and `VendorMiddleware::storeGate()` aborts 403 instead.
     *
     * The other landing test uses a vendor with three stores, so it exercises the `vendor.switch`
     * branch and never reaches this one. A brand-new vendor is exactly in this state.
     */
    public function test_a_zero_store_vendors_business_employee_is_refused_rather_than_looped(): void
    {
        $zone = \Illuminate\Support\Facades\DB::table('zones')->where('status', 1)->value('id')
            ?? \Illuminate\Support\Facades\DB::table('zones')->value('id');

        if (! $zone) {
            $this->markTestSkipped('dataset needs a zone');
        }

        $vendor = $this->makeVendor($zone);
        $employee = $this->makeEmployee($vendor, $this->makeRole($vendor, ['business_management']));

        $this->assertSame([], StoreContext::accessibleStoreIds(), 'the fixture must own no stores');

        foreach (['vendor.dashboard', 'vendor.business.dashboard', 'vendor.business.stores.index'] as $route) {
            $this->asEmployee($employee);
            // followTo() fails on the hop cap, which is the loop this asserts cannot happen.
            $response = $this->followTo(route($route));

            $this->assertContains($response->getStatusCode(), [200, 403],
                "{$route} must settle on a page or a refusal, not keep redirecting");
        }
    }

    /**
     * The vendor APP carries the same two keys the panel does (QA Vendor-47).
     *
     * `vendor.api` only checks `business_management`, which every actor at this level holds by
     * definition -- so before `VendorApiPermission` was put on these groups an employee the panel
     * refused could still create, update and delete stores and rewrite business config from the
     * app. Nothing else in the repo covers these guards.
     */
    public function test_the_business_api_refuses_an_employee_the_panel_refuses(): void
    {
        $narrow = $this->makeEmployee($this->vendor, $this->roleWith(['business_management', 'order']));
        $full = $this->makeEmployee($this->vendor, $this->roleWith([
            'business_management', 'store_management', 'business_settings',
        ]));

        $endpoints = [
            ['get', '/api/v1/vendor/business/stores'],
            ['get', '/api/v1/vendor/business/stores/form-data'],
            ['get', '/api/v1/vendor/business/config'],
            ['get', '/api/v1/vendor/business/config/notifications'],
        ];

        foreach ($endpoints as [$verb, $uri]) {
            $this->json($verb, $uri, [], $this->employeeApiHeaders($narrow))
                ->assertStatus(403);

            $this->json($verb, $uri, [], $this->employeeApiHeaders($full))
                ->assertSuccessful();
        }

        // The write paths matter most: these are the ones that change or destroy a store.
        $this->json('delete', '/api/v1/vendor/business/stores', ['store_id' => $this->stores['grocery']->id],
            $this->employeeApiHeaders($narrow))->assertStatus(403);

        $this->assertNotNull(
            \App\Models\Store::withoutGlobalScopes()->find($this->stores['grocery']->id),
            'the refused delete must not have removed the store'
        );
    }

    /** The app's Business dashboard needs `business_overview`, as the panel's dashboard page does. */
    public function test_the_business_dashboard_api_needs_the_business_overview_permission(): void
    {
        $without = $this->makeEmployee($this->vendor, $this->roleWith(['business_management', 'store_management', 'business_settings']));
        $with = $this->makeEmployee($this->vendor, $this->roleWith(['business_management', 'business_overview']));

        $endpoints = [
            '/api/v1/vendor/business/analytics',
            '/api/v1/vendor/business/earning-chart',
            '/api/v1/vendor/business/top-selling-items',
            '/api/v1/vendor/business/top-rated-items',
            '/api/v1/vendor/business/orders',
            '/api/v1/vendor/business/store-wallet?store_id='.$this->stores['grocery']->id,
        ];

        foreach ($endpoints as $uri) {
            $this->getJson($uri, $this->employeeApiHeaders($without))
                ->assertForbidden()
                ->assertJsonPath('errors.0.code', 'permission');

            $this->getJson($uri, $this->employeeApiHeaders($with))->assertSuccessful();
        }

        // The home screen's other reads stay open without it.
        $this->getJson('/api/v1/vendor/business/my-stores', $this->employeeApiHeaders($without))->assertOk();
        $this->getJson('/api/v1/vendor/business/profile', $this->employeeApiHeaders($without))->assertOk();
    }

    public function test_profile_reads_are_open_but_update_requires_profile_permission(): void
    {
        $withoutProfile = $this->makeEmployee($this->vendor, $this->roleWith(['order']));
        $withProfile = $this->makeEmployee($this->vendor, $this->roleWith(['profile']));

        foreach ([$withoutProfile, $withProfile] as $employee) {
            $this->getJson('/api/v1/vendor/profile', $this->employeeApiHeaders($employee))
                ->assertOk()
                ->assertJsonPath('content.stores.id', $this->stores['grocery']->id);

            $this->getJson('/api/v1/vendor/business/profile', $this->employeeApiHeaders($employee))
                ->assertOk()
                ->assertJsonPath('content.id', $this->vendor->id)
                ->assertJsonPath('content.is_employee', true);
        }

        $payload = [
            'f_name' => 'Allowed',
            'l_name' => 'Employee',
            'phone' => $withProfile->phone,
        ];

        $this->putJson('/api/v1/vendor/update-profile', $payload, $this->employeeApiHeaders($withoutProfile))
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'permission');

        $this->putJson('/api/v1/vendor/update-profile', $payload, $this->employeeApiHeaders($withProfile))
            ->assertOk();

        $this->assertSame('Allowed', $withProfile->fresh()->f_name);
        $this->assertNotSame('Allowed', $this->vendor->fresh()->f_name, 'employee profile updates must not edit the owner');
    }

    public function test_my_stores_read_is_open_to_an_employee_without_business_permission(): void
    {
        $employee = $this->makeEmployee($this->vendor, $this->roleWith(['order']));

        $response = $this->getJson(
            '/api/v1/vendor/business/my-stores?sort=newest',
            $this->employeeApiHeaders($employee)
        )->assertOk();

        $this->assertEqualsCanonicalizing(
            collect($this->stores)->pluck('id')->all(),
            collect($response->json('content.stores'))->pluck('id')->all(),
            'the unguarded store switcher must still return only this employee vendor\'s stores'
        );
    }

    /** The app authenticates an employee by their own token, as VendorTokenIsValid reads it. */
    private function employeeApiHeaders(\App\Models\VendorEmployee $employee): array
    {
        $token = \Illuminate\Support\Str::random(60);
        $employee->forceFill(['auth_token' => $token])->saveQuietly();

        return ['Authorization' => 'Bearer '.$token, 'vendorType' => 'employee'];
    }
}
