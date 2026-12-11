<?php

namespace App\Navigation;

use App\CentralLogics\Helpers;
use App\Models\VendorConfig;
use App\Services\DeliveryMan\DeliveryManService;
use App\Support\Vendor\StoreContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Single source of truth for vendor panel navigation permissions.
 *
 * Both sidebars render the same set of permission-bearing units, only grouped
 * differently:
 *
 *   v1 L0 (nav-subtitle)  ==  v2 L1 (rail section)   -> container, visibility derived
 *   v1 L1 (nav item)      ==  v2 L2 (panel group)    -> the permission unit
 *   v1 L2 (submenu item)  ==  v2 L3 (nav leaf)       -> leaf, inherits its unit
 *
 * A unit is visible when its permission is granted AND its `visible` condition
 * (module type, store flag, business setting) passes. Container levels are never
 * declared by hand -- sectionVisible() derives them from their children, so a
 * section cannot render empty.
 *
 * ModulePermissionMiddleware resolves vendor guards through can() as well, so a
 * unit hidden from the nav is also unreachable by typing its URL.
 *
 * Deliberately carries no labels: translate() include()s a language file (and
 * may write to it) on every call, and this registry is touched by middleware on
 * every guarded request. Labels stay in the blades.
 *
 * The Service, Rental and Reels permission keys are registered here too (phase 3):
 * their sidebars still call Helpers::employee_module_permission_check() directly,
 * but can(), applicable() and formPermissions() now answer for them from one
 * registry instead of each file carrying its own capability rule.
 *
 * Two questions this class answers, and they are NOT the same one:
 *
 *   can($k)        may the signed-in actor open this page right now, on the
 *                  store the panel is on (or, with none selected, as the vendor)
 *   applicable($k) may a role of THIS VENDOR ever carry this permission -- the
 *                  union over every store the vendor owns, read by the role form
 */
class VendorNav
{
    private static ?array $units = null;

    private static array $canCache = [];

    private static ?array $context = null;

    private static ?array $vendorScope = null;

    /**
     * Per-request store facts the visibility conditions depend on.
     *
     * Resolved once: get_store_data() and get_business_settings() each hit the
     * DB, and the v1 sidebar alone evaluates these ~40 times per render.
     */
    public static function context(): array
    {
        if (self::$context !== null) {
            return self::$context;
        }

        $store = Helpers::get_store_data();
        $moduleType = $store?->module?->module_type ?? '';

        return self::$context = [
            'store' => $store,
            'module_type' => $moduleType,
            'is_food' => $moduleType === 'food',
            'needs_catalog_extras' => in_array($moduleType, ['grocery', 'ecommerce'], true),
            'item_section' => (bool) ($store?->item_section),
            // Prescription requests reach a store only while both the platform and the store take
            // them (PrescriptionRequestService::storeQuery), so the menu follows the same pair.
            'prescription_order' => (bool) ($store?->prescription_order) && (bool) Helpers::get_business_settings('prescription_order_status'),
            'product_approval' => $moduleType === 'pharmacy' || (bool) Helpers::get_business_settings('product_approval'),
            'product_gallery' => (bool) ($store?->item_section) && ($moduleType === 'pharmacy' || (bool) Helpers::get_business_settings('product_gallery')),
            'review_section' => (bool) (Helpers::get_business_settings('review_section') ?? 1),
            'store_reviews' => (bool) ($store?->reviews_section),
            // Reads Helpers::storeCapability() rather than $store directly: at the Business
            // level (plan decision #33) $store is null by design, and the raw flag would always
            // read as "off" here even though the vendor runs a self-delivery store elsewhere.
            'self_delivery' => (bool) (Helpers::storeCapability('deliveryman') ?? false),
            'store_category' => (bool) Helpers::storeCategoryStatus(),
        ];
    }

    /**
     * What the VENDOR as a whole can do: the union over every store they own.
     *
     * A role is the vendor's, shared by all their stores (multi-store plan, decision #25), so what
     * it may grant cannot be narrowed to whichever store the panel happens to be on -- and at the
     * Business level there is no store at all. Kept out of context() and resolved lazily: only
     * applicable() and the Business-level landing ask vendor-wide questions, and a store page must
     * not pay for these queries.
     *
     * Empty, never a crash, when no vendor is resolved (console, tests, a request before auth).
     */
    public static function vendorScope(): array
    {
        if (self::$vendorScope !== null) {
            return self::$vendorScope;
        }

        $vendorId = StoreContext::vendorId();

        if (! $vendorId) {
            return self::$vendorScope = ['module_types' => [], 'pos' => false, 'reviews' => false, 'self_delivery' => false];
        }

        // Off the table, like StoreContext::accessibleStoreIds(), so a global scope cannot hide one
        // of the vendor's own stores from the union. Not filtered on approval: a store waiting for
        // the admin is still one of the vendor's, and a role is granted before it opens.
        $rows = DB::table('stores')
            ->join('modules', 'modules.id', '=', 'stores.module_id')
            ->where('stores.vendor_id', $vendorId)
            ->groupBy('modules.module_type')
            ->get(['modules.module_type', DB::raw('MAX(stores.pos_system) as any_pos')]);

        return self::$vendorScope = [
            'module_types' => $rows->pluck('module_type')->filter()->values()->all(),
            'pos' => $rows->contains(fn ($row) => (bool) $row->any_pos),
            // Both of these carry the subscription nuance (a package may grant self delivery or
            // reviews where the store column says no), so they reuse the queries that already own
            // that rule rather than reading the raw columns above.
            'reviews' => app(DeliveryManService::class)->vendorShowsReviews($vendorId),
            'self_delivery' => Helpers::vendorHasSelfDeliveryStore(),
        ];
    }

    /**
     * Does the store the panel is on run this module type -- or, with none selected, does the
     * vendor run one at all?
     *
     * The same shape as Helpers::storeCapability('deliveryman') and the two
     * Provider*ModuleCheckMiddleware gates: at the Business level $store is null by design, and a
     * closure that read the open store's type alone would hide the vendor-wide serviceman and
     * driver pages from their owner.
     */
    private static function runsModuleType(string $type): bool
    {
        return in_array($type, self::levelModuleTypes(), true);
    }

    /**
     * The module types the CURRENT level is about: the open store's, or the vendor's union with
     * none selected.
     *
     * @return string[]
     */
    private static function levelModuleTypes(): array
    {
        $ctx = self::context();

        return $ctx['store'] !== null
            ? array_filter([$ctx['module_type']])
            : self::vendorScope()['module_types'];
    }

    /** Does any module type the vendor runs carry this config flag? */
    /**
     * May this vendor be granted the website builder at all?
     *
     * Three gates, all of which `Helpers::check_website_builder_status()` also applies: the addon
     * is published, the admin's switch is on, and the vendor's own switch is on. The module-type
     * capability is asked across every store the vendor owns rather than of the open one.
     */
    private static function websiteBuilderGrantable(array $types): bool
    {
        if (! addon_published_status('Builder') || ! self::anyVendorTypeHas('website_builder')) {
            return false;
        }

        if (! Helpers::get_business_settings('admin_website_builder_status')) {
            return false;
        }

        $vendorId = StoreContext::vendor()?->id;

        return $vendorId !== null
            && VendorConfig::where('vendor_id', $vendorId)->value('website_builder_status') == 1;
    }

    private static function anyVendorTypeHas(string $flag): bool
    {
        foreach (self::vendorScope()['module_types'] as $type) {
            if (config('module.'.$type.'.'.$flag)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reels: the addon, the business setting, then the module type -- in that order, because
     * ReelModuleConfig only exists while the addon is published.
     *
     * @param  string[]  $types
     */
    private static function reelsAllowed(array $types): bool
    {
        if (! addon_published_status('ReelsModule') || ! Helpers::get_business_settings('vendor_can_upload_reels')) {
            return false;
        }

        foreach ($types as $type) {
            if (\Modules\ReelsModule\Support\ReelModuleConfig::isAllowedType($type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every permission-bearing unit, keyed by permission.
     *
     * v1_section is the L0 header it sits under (null = standalone top-level item).
     * v2_section is the L1 rail section it sits under.
     * visible is an extra non-role condition; null means "permission alone decides".
     */
    public static function units(): array
    {
        if (self::$units !== null) {
            return self::$units;
        }

        return self::$units = [
            'order' => ['v1_section' => 'order_management', 'v2_section' => 'sales', 'form_section' => 'sales', 'label' => 'messages.All orders'],
            'pos' => ['v1_section' => null, 'v2_section' => 'sales', 'form_section' => 'sales', 'label' => 'messages.POS'],

            'item' => ['v1_section' => 'item_management', 'v2_section' => 'catalog', 'form_section' => 'catalog', 'label' => 'messages.Items'],
            'addon' => ['v1_section' => 'item_management', 'v2_section' => 'catalog', 'form_section' => 'catalog', 'label' => 'messages.Addons'],
            'category' => ['v1_section' => 'item_management', 'v2_section' => 'catalog', 'form_section' => 'catalog', 'label' => 'messages.Categories'],
            'my_category' => [
                'v1_section' => 'item_management',
                'v2_section' => 'catalog',
                'form_section' => 'catalog',
                'label' => 'messages.My category',
                'visible' => fn () => self::context()['store_category'],
            ],
            'flash_sale' => [
                'v1_section' => null,
                'v2_section' => 'marketing',
                'form_section' => 'marketing',
                'label' => 'messages.Flash sales',
                'visible' => fn () => self::context()['needs_catalog_extras'],
            ],

            'campaign' => ['v1_section' => 'marketing_section', 'v2_section' => 'marketing', 'form_section' => 'marketing', 'label' => 'messages.Campaign'],
            'coupon' => ['v1_section' => 'marketing_section', 'v2_section' => 'marketing', 'form_section' => 'marketing', 'label' => 'messages.Coupon'],
            'banner' => ['v1_section' => 'marketing_section', 'v2_section' => 'marketing', 'form_section' => 'marketing', 'label' => 'messages.Banner'],

            // Advertisement Management is a single grantable permission covering
            // creating ads and managing the ad list. Only this unit is offered in
            // the role form (inside the Marketing card); the two below derive
            // their grant from it.
            'advertisement_management' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'marketing',
                'label' => 'Advertisement',
            ],
            'advertisement' => ['v1_section' => 'advertisement_management', 'v2_section' => 'marketing', 'form_section' => null, 'label' => 'messages.New advertisement', 'grant' => ['advertisement_management', 'advertisement']],
            'advertisement_list' => ['v1_section' => 'advertisement_management', 'v2_section' => 'marketing', 'form_section' => null, 'label' => 'messages.Advertisement list', 'grant' => ['advertisement_management', 'advertisement_list']],

            // Delivery Man Management is a single grantable permission. Only this
            // unit is offered in the role form; the two below derive their grant
            // from it.
            //
            // Both carry an explicit self_delivery condition: the store flag used
            // to ride on employee_module_permission_check('deliveryman'), and
            // delegating the grant would otherwise drop that capability gate.
            'deliveryman_management' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'deliveryman',
                'label' => 'Delivery Man',
                // Same gate as its two leaves, so can() and applicable() agree and
                // a future module:deliveryman_management guard cannot bypass it.
                'visible' => fn () => self::context()['self_delivery'],
            ],
            'deliveryman' => [
                'v1_section' => 'deliveryman_section',
                'v2_section' => 'ops',
                'form_section' => null,
                'label' => 'messages.New deliveryman',
                'grant' => ['deliveryman_management', 'deliveryman'],
                'visible' => fn () => self::context()['self_delivery'],
            ],
            'deliveryman_list' => [
                'v1_section' => 'deliveryman_section',
                'v2_section' => 'ops',
                'form_section' => null,
                'label' => 'messages.Deliveryman list',
                'grant' => ['deliveryman_management', 'deliveryman_list'],
                'visible' => fn () => self::context()['self_delivery'],
            ],

            // Wallet Management is a single grantable permission covering the
            // wallet and its disbursement methods. Only this unit is offered in the
            // role form; the two below derive their grant from it.
            'wallet_management' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'wallet',
                'label' => 'Wallet',
            ],
            'wallet' => ['v1_section' => 'wallet_management', 'v2_section' => 'finance', 'form_section' => null, 'label' => 'messages.My Wallet', 'grant' => ['wallet_management', 'wallet']],
            'wallet_method' => ['v1_section' => 'wallet_management', 'v2_section' => 'finance', 'form_section' => null, 'label' => 'messages.Wallet method', 'grant' => ['wallet_management', 'wallet_method']],

            // Employee Section is granted by `employee` alone. Employee Role has no
            // separate checkbox -- it derives its grant from employee (the legacy
            // `role` key is still accepted so older roles keep working).
            'employee' => ['v1_section' => 'employee_section', 'v2_section' => 'team', 'form_section' => 'employee', 'label' => 'messages.All employee'],
            'role' => ['v1_section' => 'employee_section', 'v2_section' => 'team', 'form_section' => null, 'label' => 'messages.Employee Role', 'grant' => ['employee', 'role']],

            // Report Section is a single grantable permission covering all four
            // reports. Only this unit is offered in the role form; the four below
            // derive their grant from it.
            'report_section' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'reports',
                'label' => 'messages.Report section',
            ],
            'expense_report' => ['v1_section' => 'report_section', 'v2_section' => 'reports', 'form_section' => null, 'label' => 'messages.Expense report', 'grant' => ['report_section', 'expense_report']],
            'store_earning_report' => ['v1_section' => 'report_section', 'v2_section' => 'reports', 'form_section' => null, 'label' => 'messages.Store earning report', 'grant' => ['report_section', 'store_earning_report']],
            'disbursement_report' => ['v1_section' => 'report_section', 'v2_section' => 'reports', 'form_section' => null, 'label' => 'messages.Disbursement report', 'grant' => ['report_section', 'disbursement_report']],
            'vat_report' => ['v1_section' => 'report_section', 'v2_section' => 'reports', 'form_section' => null, 'label' => 'messages.VAT report', 'grant' => ['report_section', 'vat_report']],

            // The Business level: every store of the vendor and the vendor-wide pages — "works like
            // the vendor" (multi-store plan, decision #26). Read by StoreContext::canUseBusiness().
            'business_management' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'business',
                'label' => 'messages.Business overview and all stores',
            ],

            // The Business level's own pages, grantable one by one (QA Vendor-47). Until now the
            // whole `vendor.business.*` group carried no `module:` guard at all: business_management
            // let an employee reach the level and everything on it in one go.
            //
            // business_management stays the gate for reaching the level
            // (StoreContext::BUSINESS_PERMISSION) and is NOT a grant fallback for these three --
            // it could not be, since every actor who reaches the level holds it, which would make
            // the finer keys undeniable. Roles saved before this phase are brought forward by the
            // 2026_11_01_000001 migration instead.
            'business_overview' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'business',
                'label' => 'messages.Business overview',
            ],
            'store_management' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'business',
                'label' => 'messages.Store management',
            ],
            'business_settings' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'business',
                'label' => 'messages.Business setting',
            ],

            // Business Section is a single grantable permission covering store
            // config, notifications, my shop and business plan. Only this unit is
            // offered in the role form; the four below derive their grant from it.
            'business_section' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'business',
                'label' => 'messages.Business section',
            ],
            'store_setup' => ['v1_section' => 'business_section', 'v2_section' => 'settings', 'form_section' => null, 'label' => 'messages.Store Setup', 'grant' => ['business_section', 'store_setup']],
            'notification_setup' => ['v1_section' => 'business_section', 'v2_section' => 'settings', 'form_section' => null, 'label' => 'messages.Notification setup', 'grant' => ['business_section', 'notification_setup']],
            'my_shop' => ['v1_section' => 'business_section', 'v2_section' => 'settings', 'form_section' => null, 'label' => 'messages.MY Shop', 'grant' => ['business_section', 'my_shop']],
            'business_plan' => ['v1_section' => 'business_section', 'v2_section' => 'settings', 'form_section' => null, 'label' => 'messages.Business plan', 'grant' => ['business_section', 'business_plan']],

            // Customer Engagement is a single grantable permission covering both
            // Reviews and Chat. It is the only unit offered in the role form; the
            // two entries below are display units that derive their grant from it.
            'customer_engagement' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => 'engagement',
                'label' => 'messages.Customer engagement',
            ],
            'reviews' => [
                'v1_section' => 'customer_engagement',
                'v2_section' => 'engagement',
                'form_section' => null,
                'label' => 'messages.Reviews',
                // Accepts the legacy key too, so roles that were never migrated
                // (or are edited from another panel) keep working.
                'grant' => ['customer_engagement', 'reviews'],
                'visible' => fn () => self::context()['review_section'] && self::context()['store_reviews'],
            ],
            'chat' => [
                'v1_section' => 'customer_engagement',
                'v2_section' => 'engagement',
                'form_section' => null,
                'label' => 'messages.Chat',
                'grant' => ['customer_engagement', 'chat'],
            ],

            // The website builder (QA Vendor-59). The Builder module guards its vendor routes with
            // `module:custom_website`, which until now was a role key with no unit behind it -- so
            // the condition fell away and an OWNER passed unconditionally. Turning the builder off
            // removed the header link and left the URL working. The `visible` closure is the same
            // check both headers already make, so the link, the guard and the role form now agree.
            'custom_website' => [
                'v1_section' => null,
                'v2_section' => null,
                'form_section' => null,
                'label' => 'messages.Custom website',
                'visible' => fn () => (bool) Helpers::check_website_builder_status(),
            ],

            // ---------------------------------------------------------------------------------
            // The Service, Rental and Reels keys (phase 3, QA Vendor-44/45).
            //
            // Their own sidebars draw them and their own route files guard them with `module:`,
            // but until now the registry had never heard of them: can() fell through to the raw
            // role check with no capability condition, and applicable() answered `true` for every
            // store, so the role form could offer `trip` to a grocery vendor and could not offer
            // `serviceman` to a service one.
            //
            // v1_section / v2_section stay null -- the CORE store sidebar must not start drawing
            // them. form_section stays null too: the role form keeps its own Service and Rental
            // card layout (operations / catalog / reports), which does not map onto one section
            // per key, and filters those cards through applicable() instead.
            // ---------------------------------------------------------------------------------
            'service_management' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Services', 'visible' => fn () => self::runsModuleType('service')],
            'service_booking' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Bookings', 'visible' => fn () => self::runsModuleType('service')],
            'service_request' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Service requests', 'visible' => fn () => self::runsModuleType('service')],
            'custom_request' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Custom_Requests', 'visible' => fn () => self::runsModuleType('service')],
            // Servicemen and drivers are the VENDOR's (decision #33) and are managed from the
            // Business sidebar with no store selected, so these two must answer "does this vendor
            // run such a provider at all" there -- runsModuleType() does.
            'serviceman' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Serviceman', 'visible' => fn () => self::runsModuleType('service')],
            'driver' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Driver', 'visible' => fn () => self::runsModuleType('rental')],
            'trip' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Trip', 'visible' => fn () => self::runsModuleType('rental')],
            'vehicle' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Vehicle', 'visible' => fn () => self::runsModuleType('rental')],
            // Rental's own marketing screens (its banners and coupons), not the core ones.
            'marketing' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Marketing', 'visible' => fn () => self::runsModuleType('rental')],
            // `module:report` guards the Service and Rental report screens only; the core store's
            // reports are the four report_section leaves above.
            'report' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Reports', 'visible' => fn () => self::runsModuleType('service') || self::runsModuleType('rental')],
            'reels' => ['v1_section' => null, 'v2_section' => null, 'form_section' => null, 'label' => 'messages.Reels', 'visible' => fn () => self::reelsAllowed(self::levelModuleTypes())],
        ];
    }

    /**
     * Is this permission unit available to the current vendor / employee?
     *
     * Role grant AND the unit's own condition. Unknown permissions fall back to
     * the plain role check so callers outside this registry keep working.
     */
    public static function can(string $permission): bool
    {
        if (array_key_exists($permission, self::$canCache)) {
            return self::$canCache[$permission];
        }

        $unit = self::units()[$permission] ?? null;

        // A unit may draw its grant from another key (Reviews and Chat both come
        // from customer_engagement); any listed key satisfies it.
        $grantKeys = (array) ($unit['grant'] ?? $permission);

        $granted = false;
        foreach ($grantKeys as $key) {
            if (Helpers::employee_module_permission_check($key)) {
                $granted = true;
                break;
            }
        }

        if ($granted) {
            $condition = $unit['visible'] ?? null;
            if ($condition !== null) {
                $granted = (bool) $condition();
            }
        }

        return self::$canCache[$permission] = $granted;
    }

    /**
     * Container visibility, derived: true when at least one child unit is allowed.
     *
     * $variant is 'v1' (L0 header) or 'v2' (L1 rail section).
     */
    public static function sectionVisible(string $section, string $variant = 'v1'): bool
    {
        $key = $variant.'_section';

        foreach (self::units() as $permission => $unit) {
            if (($unit[$key] ?? null) === $section && self::can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Permission keys owned by this registry.
     */
    public static function permissions(): array
    {
        return array_keys(self::units());
    }

    /**
     * Can a role of this VENDOR carry this permission at all?
     *
     * Capability only -- deliberately independent of who is logged in, so the role form offers the
     * same checkboxes to an owner and to an employee who manages roles.
     *
     * Vendor-wide, not store-wide (phase 3, QA Vendor-44/45). A role is the vendor's and is used
     * across stores that differ in what they can do, so the question is "could ANY store this
     * vendor owns do this". It used to read whichever store was open and answered a blanket `true`
     * with none selected -- so at the Business level, which since Vendor-43 is where vendor-wide
     * roles are made, the form came out grocery-shaped and could never carry a service or rental
     * permission. For a single-store vendor the union IS that store, so its form is unchanged.
     *
     * The arms below are the complete capability ladder: unlike can(), this does NOT then evaluate
     * the unit's `visible` closure, because those closures answer the store-level question. Any
     * unit given a `visible` condition needs its vendor-wide twin added here.
     */
    public static function applicable(string $permission): bool
    {
        $scope = self::vendorScope();
        $types = $scope['module_types'];

        return match ($permission) {
            'pos' => $scope['pos'],
            'addon' => self::anyVendorTypeHas('add_on'),
            // Mirrors Helpers::storeCapability(): a module with no catalogue of its own has no
            // item pages to grant, so the role form stops offering a permission the sidebar
            // would refuse to draw.
            'item' => self::anyVendorTypeHas('item_catalog'),
            // `promotions` is false for `service` and must stay false -- it is read across the
            // codebase to decide whether a module type uses the CORE promotion screens. The
            // Service module ships its own campaign screens and guards them with `module:campaign`
            // (QA Vendor-45), so a service provider does have campaigns to grant.
            'campaign' => self::anyVendorTypeHas('promotions') || in_array('service', $types, true),
            'flash_sale' => (bool) array_intersect($types, ['grocery', 'ecommerce']),
            'my_category' => self::context()['store_category'],
            'reviews' => self::context()['review_section'] && $scope['reviews'],
            'deliveryman', 'deliveryman_list', 'deliveryman_management' => $scope['self_delivery'],
            'service_management', 'service_booking', 'service_request', 'custom_request', 'serviceman' => in_array('service', $types, true),
            'trip', 'vehicle', 'driver', 'marketing' => in_array('rental', $types, true),
            'report' => (bool) array_intersect($types, ['service', 'rental']),
            'reels' => self::reelsAllowed($types),
            // Vendor-wide twin of the unit's `visible` closure (QA Vendor-59): the admin's switch
            // and the vendor's own both have to be on, and at least one of their stores has to be
            // a module type that can run a website at all. Deliberately not
            // `check_website_builder_status()` -- that one reads the OPEN store, so standing on a
            // store whose module cannot have a website would hide the box from a vendor who also
            // owns one that can.
            'custom_website' => self::websiteBuilderGrantable($types),
            default => true,
        };
    }

    /**
     * Grantable permissions for one role-form card, as [permission => labelKey].
     *
     * Registry order is preserved, and units that do not apply to this store are
     * dropped -- so the form can never offer a permission the sidebar would
     * refuse to render.
     */
    public static function formPermissions(string $formSection): array
    {
        $out = [];

        foreach (self::units() as $permission => $unit) {
            if (($unit['form_section'] ?? null) === $formSection && self::applicable($permission)) {
                $out[$permission] = $unit['label'];
            }
        }

        return $out;
    }

    /**
     * Where an employee without the Dashboard permission lands: the first page their role may
     * open. Null for a vendor, and null for an employee who does have Dashboard.
     *
     * Moved here from `Helpers::employee_landing_url()` unchanged (section 80). The grant check is
     * still the raw permission check rather than `can()`: `can()` also applies a unit's `visible`
     * condition, which would silently drop candidates this list has always offered.
     */
    public static function landingUrl(): ?string
    {
        if (! auth('vendor_employee')->check()) {
            return null;
        }
        if (Helpers::employee_module_permission_check('dashboard')) {
            return null;
        }
        $candidates = [
            ['pos', 'vendor.pos.index', []],
            ['order', 'vendor.order.list', ['all']],
            ['item', 'vendor.item.list', []],
            ['campaign', 'vendor.campaign.list', []],
            ['coupon', 'vendor.coupon.add-new', []],
            ['banner', 'vendor.banner.list', []],
            ['advertisement', 'vendor.advertisement.index', []],
            // Not the wallet: it opens at the Business level only (VendorMiddleware), so for an
            // employee without that level it would send them straight back here.
            ['employee', 'vendor.employee.list', []],
            ['role', 'vendor.custom-role.index', []],
            ['reviews', 'vendor.reviews', []],
            ['my_shop', 'vendor.shop.view', []],
            ['store_setup', 'vendor.store-category.list', []],
            ['chat', 'vendor.message.list', []],
        ];
        foreach ($candidates as $candidate) {
            [$module, $routeName, $params] = $candidate;
            if (! Helpers::employee_module_permission_check($module)) {
                continue;
            }
            if (! Route::has($routeName)) {
                continue;
            }
            if (! Helpers::vendor_route_subscription_ok($routeName, $module)) {
                continue;
            }

            return route($routeName, $params);
        }

        return null;
    }

    /**
     * Where an actor with no store selected lands: the first BUSINESS page their role may open.
     *
     * The store-level answer is landingUrl(); this is the same idea one level up, and it exists for
     * the same reason. `vendor.business.dashboard` is the Business level's landing page, and with
     * `module:business_overview` on it (QA Vendor-47) an employee who lacks that key would be
     * refused, sent to `vendor.dashboard`, sent back here by VendorMiddleware::storeGate() and
     * refused again -- the loop STORE_REVIEW_ROUTES was written to avoid, one level up.
     *
     * With nothing at this level open to them the panel moves to one of their stores, where
     * landingUrl() takes over; null when there is not even one of those, which the caller must
     * treat as "stop here" rather than redirecting somewhere that would refuse again.
     */
    public static function businessLandingUrl(): ?string
    {
        $candidates = [
            ['business_overview', 'vendor.business.dashboard'],
            ['store_management', 'vendor.business.stores.index'],
            ['business_settings', 'vendor.business.settings.index'],
            ['employee', 'vendor.employee.list'],
            ['wallet', 'vendor.wallet.index'],
        ];

        foreach ($candidates as [$permission, $routeName]) {
            if (self::can($permission) && Route::has($routeName)) {
                return route($routeName);
            }
        }

        $storeId = StoreContext::accessibleStoreIds()[0] ?? null;

        if ($storeId !== null && Route::has('vendor.switch')) {
            return route('vendor.switch', [$storeId]);
        }

        // Null, not a route, for an actor who may stand at this level but open nothing on it under
        // a vendor with no stores -- a brand-new vendor, or a role holding `business_management`
        // alone. Every candidate above is `module:`-guarded, so ANY url returned here could be
        // refused and bounce straight back to the caller; `vendor.business.dashboard` did exactly
        // that until the browser gave up. The caller stops instead of redirecting.
        return null;
    }

    /**
     * Test seam: drop memoised state between requests in long-running processes.
     */
    public static function flush(): void
    {
        self::$units = null;
        self::$canCache = [];
        self::$context = null;
        self::$vendorScope = null;
    }
}
