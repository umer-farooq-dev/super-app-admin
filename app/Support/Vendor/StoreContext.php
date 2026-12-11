<?php

namespace App\Support\Vendor;

use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use Illuminate\Support\Facades\DB;

/**
 * The one answer to "which store is this vendor-side request about"
 * (Documentation/multi-store/multi-store-implementation.md §2.2).
 *
 * A vendor can own several stores, and an employee works for the vendor rather than for one of
 * them, so both reach the same set. The web panel keeps the chosen store in the session; the
 * vendor API sends it in the `storeId` header. With nothing chosen, the owner gets their first
 * store and an employee their own store — exactly what Helpers::get_store_data() and the API
 * returned before this class existed, so wiring callers through here changes nothing until a
 * second store or a selection exists.
 *
 * A chosen store is honoured only if the actor may access it, which for both actors means a
 * store of that vendor.
 *
 * Static with a private memo, the App\Support house style. The two vendor entry points
 * (VendorMiddleware, VendorTokenIsValid) call forget() before resolving so one request never
 * sees another's answer; tests reset it in TestCase::setUp().
 */
class StoreContext
{
    public const SESSION_KEY = 'vendor_store_id';

    public const HEADER = 'storeId';

    /**
     * The Business level (the vendor, all stores) is "no store selected" (plan §2.2): a session
     * value of BUSINESS, or nothing to fall back on.
     */
    public const BUSINESS = 'business';

    /**
     * An employee whose role carries this may work at the Business level, the view that spans
     * every store at once — "works like the vendor" (decision #26). Reaching the individual
     * stores needs no permission: every employee of the vendor reaches all of them.
     */
    public const BUSINESS_PERMISSION = 'business_management';

    /** Per-store session state a store switch must not carry over (POS cart, order edit, filters). */
    private const STORE_SESSION_KEYS = [
        'cart', 'order_cart', 'address', 'customer_id', 'last_order', 'order_type', 'delivery_type',
        'delivery_type_charge', 'cart_delivery_fee', 'extra_discount', 'extra_discount_amount',
        'extra_discount_type', 'tax_included', 'tax_amount', 'edit_tax_included', 'edit_tax_amount',
        'discount_on_product_by_session', 'open_edit_offcanvas', 'dash_params', 'from_date', 'to_date',
        'pos_pro_min_order_status', 'pos_pro_min_order_amount', 'pos_pro_discount',
        'pos_pro_delivery_percentage', 'pos_pro_delivery_offer_type', 'pos_pro_benefit_type',
        'subscription_renew_close_btn', 'subscription_free_trial_close_btn',
        // VendorLayoutService::pendingSetupTip(): shown once per selection of a pending store.
        'pending_setup_tip_shown',
    ];

    /**
     * What the vendor panel reads off the current store on nearly every page, loaded once on
     * the owner's stores. .dates so HappyHour::isRunningNow() (asked of every approved enrolment
     * while resolving the running window, e.g. Helpers::get_store_discount() pricing a POS
     * product) doesn't query dates() itself per enrolment — the N+1 Debugbar flags as
     * "HappyHour => HappyHourDate".
     */
    public const PANEL_STORE_RELATIONS = [
        'stores.module', 'stores.translations', 'stores.storage', 'stores.store_sub', 'stores.store_sub.package',
        'stores.store_sub_update_application', 'stores.discount',
        'stores.happyHourEnrollments.happyHour.dates',
    ];

    private static array $memo = [];

    /** Set by VendorTokenIsValid: the API has no session guard to read the actor from. */
    private static ?array $api = null;

    public static function useApiActor(Vendor $vendor, ?VendorEmployee $employee, mixed $requestedStoreId): void
    {
        self::forget();
        self::$api = ['vendor' => $vendor, 'employee' => $employee, 'requested' => $requestedStoreId];
    }

    public static function actor(): Vendor|VendorEmployee|null
    {
        if (self::$api !== null) {
            return self::$api['employee'] ?? self::$api['vendor'];
        }

        if (auth('vendor')->check()) {
            return auth('vendor')->user();
        }

        if (auth('vendor_employee')->check()) {
            return auth('vendor_employee')->user();
        }

        return null;
    }

    /** The owner — for an employee too. */
    public static function vendor(): ?Vendor
    {
        $actor = self::actor();

        return $actor instanceof VendorEmployee ? $actor->vendor : $actor;
    }

    /**
     * The owner's id — read off the employee's own `vendor_id` column for an employee, so no
     * relation is loaded.
     *
     * 0 rather than null when there is no actor, and that is deliberate: every caller feeds this
     * to an ownership filter, and `where('vendor_id', 0)` matches nothing while
     * `where('vendor_id', null)` becomes `IS NULL` and would match a row whose owner column is
     * empty. Mirrors what Helpers::get_vendor_id() has always returned.
     */
    public static function vendorId(): int
    {
        $actor = self::actor();

        return (int) ($actor instanceof VendorEmployee ? $actor->vendor_id : $actor?->id ?? 0);
    }

    public static function isEmployee(): bool
    {
        return self::actor() instanceof VendorEmployee;
    }

    /** May this actor work at the Business level (and so in every store)? */
    public static function canUseBusiness(): bool
    {
        $actor = self::actor();

        if ($actor instanceof VendorEmployee) {
            return self::$memo['business'] ??= in_array(
                self::BUSINESS_PERMISSION,
                (array) json_decode((string) $actor->role?->modules, true),
                true
            );
        }

        return $actor instanceof Vendor;
    }

    /** The request is about the vendor as a whole, not one store. */
    public static function isBusiness(): bool
    {
        return self::actor() !== null && self::store() === null;
    }

    /** @return int[] */
    public static function accessibleStoreIds(): array
    {
        return self::$memo['accessible'] ??= self::resolveAccessibleStoreIds();
    }

    public static function canAccess(mixed $storeId): bool
    {
        return is_numeric($storeId) && in_array((int) $storeId, self::accessibleStoreIds(), true);
    }

    public static function store(): ?Store
    {
        if (! array_key_exists('store', self::$memo)) {
            self::$memo['store'] = self::resolveStore();
        }

        return self::$memo['store'];
    }

    public static function id(): ?int
    {
        return self::store()?->id;
    }

    /**
     * The stores a vendor-side report covers: the selected store; at the Business level every
     * store the actor may reach, or the one of them picked in the report's filter.
     *
     * @return int[]
     */
    public static function reportStoreIds(mixed $picked = null): array
    {
        if ($id = self::id()) {
            return [$id];
        }

        return self::canAccess($picked) ? [(int) $picked] : self::accessibleStoreIds();
    }

    public static function requireStore(): Store
    {
        return self::store() ?? abort(404);
    }

    /**
     * Refuse a request that names a store other than the one the panel is on.
     *
     * For routes that take a store id from the URL or the form. 404 rather than 403, so a probe
     * cannot tell a foreign store from a missing one. `Helpers::abort_unless_current_store()` is a
     * thin delegate to this.
     */
    public static function abortUnlessCurrent(mixed $storeId): void
    {
        $current = self::id();

        abort_if($current === null || (string) $storeId !== (string) $current, 404);
    }

    /**
     * Make $storeId the panel's store for the rest of the session. Refused (false) for a store
     * this actor may not access.
     */
    public static function select(mixed $storeId): bool
    {
        if (! self::canAccess($storeId)) {
            return false;
        }

        self::switchTo((int) $storeId);

        return true;
    }

    /** Make the Business level the panel's view; refused for an employee without that permission. */
    public static function selectBusiness(): bool
    {
        if (! self::canUseBusiness()) {
            return false;
        }

        self::switchTo(self::BUSINESS);

        return true;
    }

    private static function switchTo(int|string $choice): void
    {
        if (session()->get(self::SESSION_KEY) !== $choice) {
            session()->forget(self::STORE_SESSION_KEYS);
        }

        session()->put(self::SESSION_KEY, $choice);
        unset(self::$memo['store']);
    }

    public static function forget(): void
    {
        self::$memo = [];
        self::$api = null;
    }

    private static function resolveAccessibleStoreIds(): array
    {
        // An employee is the vendor's, not a store's, so they reach every store the vendor has
        // (decision #25). The owner's id is on the employee row, which makes this one query for
        // both actors. Queried off the table rather than through Store so a global scope cannot
        // hide one of the vendor's own stores from them.
        $actor = self::actor();

        $vendorId = match (true) {
            $actor instanceof VendorEmployee => $actor->vendor_id,
            $actor instanceof Vendor => $actor->id,
            default => null,
        };

        if ($vendorId === null) {
            return [];
        }

        return DB::table('stores')->where('vendor_id', $vendorId)->orderBy('id')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private static function resolveStore(): ?Store
    {
        $actor = self::actor();

        if ($actor === null) {
            return null;
        }

        $requested = self::requestedStoreId();

        if ($requested === self::BUSINESS && self::canUseBusiness()) {
            return null;
        }

        $target = $requested !== null && self::canAccess($requested) ? (int) $requested : null;

        if ($actor instanceof VendorEmployee) {
            return self::employeeStore($actor, $target);
        }

        // The owner's stores are loaded once with everything the panel reads, then picked from.
        // With no choice made it is their first approved store — for a vendor with one store,
        // the store the panel has always used — and with none approved, the Business level.
        if (! $actor->relationLoaded('stores')) {
            $actor->loadMissing(self::PANEL_STORE_RELATIONS);
        }

        return $target !== null
            ? $actor->stores->firstWhere('id', $target)
            : $actor->stores->first(fn (Store $store) => $store->approval_status === Store::APPROVAL_APPROVED);
    }

    private static function employeeStore(VendorEmployee $employee, ?int $target): ?Store
    {
        $ids = self::accessibleStoreIds();
        $target ??= in_array((int) $employee->store_id, $ids, true) ? (int) $employee->store_id : ($ids[0] ?? null);

        if ($target === null) {
            return null;
        }

        if ($target === (int) $employee->store_id) {
            return $employee->loadMissing('store.module')->store;
        }

        return Store::with('module')->find($target);
    }

    private static function requestedStoreId(): mixed
    {
        if (self::$api !== null) {
            return self::$api['requested'];
        }

        // Read the same session store select() writes to. In a request with no session (the
        // API without a token, a console command) it is simply empty.
        return app()->bound('session') ? session()->get(self::SESSION_KEY) : null;
    }
}
