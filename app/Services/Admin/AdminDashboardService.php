<?php

namespace App\Services\Admin;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use App\Models\Wishlist;
use App\Scopes\ZoneScope;
use App\Support\Cache\ApiCache;
use App\Support\Cache\LockWaitBudget;
use App\Support\Settings\BusinessRules;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\Rider;

/**
 * Everything the four admin dashboard screens count (doc section 69).
 *
 * The screens are: `/admin` (the module dashboard), `/admin/users`, `/admin/dispatch`,
 * `/admin/transactions`, plus four POST endpoints the page's own JS calls to redraw one card.
 *
 * **The session is an input here, not a side effect.** The four selectors -- statistics_type,
 * user_overview, commission_overview, business_overview -- live in `dash_params`, because each
 * POST endpoint overwrites one of them and then recomputes from whatever the other three were
 * left at. That memo is this service's own state, so it owns both ends of it.
 */
class AdminDashboardService
{
    private const SESSION_KEY = 'dash_params';

    /** Seconds a build lock outlives a crashed holder: at least the build's own time limit. */
    private const LOCK_TTL = 300;

    /**
     * What the screens default to when the request says nothing.
     */
    public function defaultParams(Request $request): array
    {
        return [
            'zone_id' => $request['zone_id'] ?? 'all',
            'module_id' => Config::get('module.current_module_id'),
            'statistics_type' => $request['statistics_type'] ?? 'overall',
            'user_overview' => $request['user_overview'] ?? 'overall',
            'commission_overview' => $request['commission_overview'] ?? 'this_year',
            'business_overview' => $request['business_overview'] ?? 'overall',
        ];
    }

    /**
     * Remember the selectors a screen was asked for, and return them.
     */
    public function rememberParams(Request $request): array
    {
        $params = $this->defaultParams($request);
        session()->put(self::SESSION_KEY, $params);

        return $params;
    }

    /**
     * The remembered selectors.
     *
     * Falls back to the defaults for any key the session is missing. Before this, a POST to one of
     * the `dashboard-stats` endpoints on a session that had never been through a dashboard screen
     * was a 500 on `Undefined array key "module_id"` (doc section 69, D-25). Through the browser
     * `dash_params` is always there, so for every reachable request this returns exactly what it
     * returned before.
     */
    public function params(): array
    {
        return array_merge($this->defaultParams(request()), session(self::SESSION_KEY) ?? []);
    }

    /**
     * Overwrite one selector and return the whole set, the way each POST endpoint does.
     */
    public function updateParam(string $key, $value): array
    {
        $params = $this->params();
        $params[$key] = $value;
        session()->put(self::SESSION_KEY, $params);

        return $params;
    }

    /**
     * The date filter for the "new X" counters, which only applies when a module is selected.
     *
     * Returns a predicate for use inside a `CASE WHEN`, so the column is interpolated unquoted.
     *
     * @return array{0: string, 1: array}
     */
    private function newDateCase(string $column, $module_id): array
    {
        $params = $this->params();
        $type = ($module_id && in_array($params['statistics_type'], ['today', 'this_year', 'this_month', 'this_week']))
            ? $params['statistics_type'] : 'overall';

        return match ($type) {
            'today' => ["DATE($column) = ?", [Carbon::now()->format('Y-m-d')]],
            'this_year' => ["YEAR($column) = ?", [now()->format('Y')]],
            'this_month' => ["MONTH($column) = ? AND YEAR($column) = ?", [now()->format('m'), now()->format('Y')]],
            'this_week' => ["$column BETWEEN ? AND ?", [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]],
            default => ["DATE($column) >= ?", [now()->subDays(30)->format('Y-m-d')]],
        };
    }

    /**
     * The date filter for one order-status counter. `overall` means no date filter at all.
     *
     * @return array{0: ?string, 1: array}
     */
    private function datePredicate(string $type, string $column): array
    {
        return match ($type) {
            'today' => ["DATE(`$column`) = ?", [Carbon::now()->format('Y-m-d')]],
            'this_year' => ["YEAR(`$column`) = ?", [now()->format('Y')]],
            'this_month' => ["MONTH(`$column`) = ? AND YEAR(`$column`) = ?", [now()->format('m'), now()->format('Y')]],
            'this_week' => ["`$column` BETWEEN ? AND ?", [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]],
            default => [null, []],
        };
    }

    /**
     * The `/admin/users` screen's own counters.
     *
     * Only the avatars are rendered, so `last_location` was loaded and never read. `id` has to be
     * selected for the storage relation behind image_full_url to match its rows -- without it that
     * lookup ran against id 0 and could never resolve a disk.
     *
     * `toBase()` on the aggregates: they return computed columns, not rows, so hydrating a model
     * only made the storage global scope fetch storages for id 0.
     */
    public function userScreen(array $params): array
    {
        $zoned = fn ($q) => $q->when(is_numeric($params['zone_id']), fn ($q) => $q->where('zone_id', $params['zone_id']));
        $last30 = now()->subDays(30)->format('Y-m-d');

        $dmStats = $zoned(DeliveryMan::query())
            ->Zonewise()
            ->toBase()
            ->selectRaw("
                SUM(CASE WHEN active = 1 AND application_status = 'approved' THEN 1 ELSE 0 END) as active_deliveryman,
                SUM(CASE WHEN application_status = 'approved' AND active = 0 THEN 1 ELSE 0 END) as inactive_deliveryman,
                SUM(CASE WHEN application_status = 'approved' AND status = 0 THEN 1 ELSE 0 END) as blocked_deliveryman,
                SUM(CASE WHEN application_status = 'approved' AND DATE(created_at) >= ? THEN 1 ELSE 0 END) as newly_joined_deliveryman
            ", [$last30])
            ->first();

        $reviewStats = Review::when(is_numeric($params['zone_id']), function ($q) use ($params) {
            return $q->whereHas('item.store', function ($query) use ($params) {
                return $query->where('zone_id', $params['zone_id']);
            });
        })->selectRaw('
            COUNT(*) as total,
            SUM(CASE WHEN rating IN (4, 5) THEN 1 ELSE 0 END) as positive,
            SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as good,
            SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as neutral,
            SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as negative
        ')->first();

        $customerStats = User::zone($params['zone_id'])->toBase()->selectRaw('
            SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as active_customers,
            SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as blocked_customers,
            SUM(CASE WHEN DATE(created_at) >= ? THEN 1 ELSE 0 END) as newly_joined,
            SUM(CASE WHEN MONTH(created_at) = ? AND YEAR(created_at) = ? THEN 1 ELSE 0 END) as this_month,
            SUM(CASE WHEN MONTH(created_at) = 12 AND YEAR(created_at) = ? THEN 1 ELSE 0 END) as last_year_users
        ', [$last30, now()->format('m'), now()->format('Y'), now()->format('Y') - 1])->first();

        $deliveryMen = DeliveryMan::with('last_location')
            ->when(is_numeric($params['zone_id']), fn ($q) => $q->where('zone_id', $params['zone_id']))
            ->zonewise()->available()->active()->get();

        return [
            // Three apiece: what the User overview cards stack as avatars.
            'customers' => User::withStorage()->zone($params['zone_id'])->take(3)->get(),
            'delivery_man' => $zoned(DeliveryMan::withStorage())->Zonewise()->limit(3)->get(['id', 'image']),

            'active_deliveryman' => (int) $dmStats->active_deliveryman,
            'inactive_deliveryman' => (int) $dmStats->inactive_deliveryman,
            'blocked_deliveryman' => (int) $dmStats->blocked_deliveryman,
            'newly_joined_deliveryman' => (int) $dmStats->newly_joined_deliveryman,

            'reviews' => (int) $reviewStats->total,
            'positive_reviews' => (int) $reviewStats->positive,
            'good_reviews' => (int) $reviewStats->good,
            'neutral_reviews' => (int) $reviewStats->neutral,
            'negative_reviews' => (int) $reviewStats->negative,

            'user_data' => $this->signupsByMonth($params['zone_id']),

            'active_customers' => (int) $customerStats->active_customers,
            'blocked_customers' => (int) $customerStats->blocked_customers,
            'newly_joined' => (int) $customerStats->newly_joined,
            'this_month' => (int) $customerStats->this_month,
            'last_year_users' => (int) $customerStats->last_year_users,

            'employees' => Admin::withStorage()->zone()->with(['role'])->where('role_id', '!=', '1')
                ->when(is_numeric($params['zone_id']), fn ($q) => $q->where('zone_id', $params['zone_id']))
                ->get(),

            'deliveryMen' => Helpers::deliverymen_list_formatting($deliveryMen),

            'rider_data' => addon_published_status('RideShare') ? $this->riderData($params) : [],
        ];
    }

    /**
     * Customer sign-ups per month of the current year, as a 1..12 array with the gaps filled in.
     */
    private function signupsByMonth($zone_id): array
    {
        $users = User::zone($zone_id)
            ->toBase()
            ->select(
                DB::raw('(count(id)) as total'),
                DB::raw('YEAR(created_at) year, MONTH(created_at) month')
            )
            ->whereBetween('created_at', [Carbon::parse(now())->startOfYear(), Carbon::parse(now())->endOfYear()])
            ->groupBy('year', 'month')->get()
            ->map(fn ($row) => (array) $row)->all();

        $user_data = [];

        for ($inc = 1; $inc <= 12; $inc++) {
            $user_data[$inc] = 0;
            foreach ($users as $match) {
                if ($match['month'] == $inc) {
                    $user_data[$inc] = $match['total'];
                }
            }
        }

        return $user_data;
    }

    /**
     * The RideShare cards on `/admin/users`, only drawn when the addon is published.
     */
    private function riderData($params): array
    {
        $zoned = fn ($q) => $q->when(is_numeric($params['zone_id']), fn ($q) => $q->where('zone_id', $params['zone_id']));

        $data['rider_images'] = $zoned(Rider::withStorage())->limit(3)->get('image');

        $riderStats = $zoned(Rider::query())
            ->selectRaw("
                SUM(CASE WHEN active = 1 AND application_status = 'approved' THEN 1 ELSE 0 END) as active_rider,
                SUM(CASE WHEN application_status = 'approved' AND active = 0 THEN 1 ELSE 0 END) as inactive_rider,
                SUM(CASE WHEN application_status = 'approved' AND status = 0 THEN 1 ELSE 0 END) as blocked_rider,
                SUM(CASE WHEN application_status = 'approved' AND DATE(created_at) >= ? THEN 1 ELSE 0 END) as newly_joined_rider
            ", [now()->subDays(30)->format('Y-m-d')])
            ->first();

        $data['active_rider'] = (int) $riderStats->active_rider;
        $data['inactive_rider'] = (int) $riderStats->inactive_rider;
        $data['blocked_rider'] = (int) $riderStats->blocked_rider;
        $data['newly_joined_rider'] = (int) $riderStats->newly_joined_rider;

        $data['top_riders'] = $zoned(Rider::withStorage()->withCount('driverTrips'))
            ->having('driver_trips_count', '>', 0)
            ->orderBy('driver_trips_count', 'desc')
            ->take(6)
            ->get();

        $riders = $zoned(Rider::with('last_location'))->available()->active()->get();

        $data['map_riders'] = Helpers::deliverymen_list_formatting($riders);
        $data['total_riders'] = $data['active_rider'] + $data['inactive_rider'] + $data['blocked_rider'];

        return $data;
    }

    /**
     * The `/admin/dispatch` screen's deliveryman availability counters.
     *
     * `available` / `unavailable` are decided against the configured per-deliveryman order cap, so
     * a deliveryman carrying exactly the cap is in neither bucket -- unchanged.
     */
    public function dispatchScreen(array $params): array
    {
        $maxOrder = BusinessRules::dmMaximumOrders();
        $zoned = fn ($q) => $q->when(is_numeric($params['zone_id']), fn ($q) => $q->where('zone_id', $params['zone_id']));

        $stats = $zoned(DeliveryMan::query())
            ->Zonewise()
            ->selectRaw("
                COUNT(*) as total,

                SUM(CASE
                    WHEN active = 1
                    THEN 1 ELSE 0 END
                ) as active_deliveryman,

                SUM(CASE
                    WHEN application_status = 'approved'
                        AND active = 0
                    THEN 1 ELSE 0 END
                ) as inactive_deliveryman,

                SUM(CASE
                    WHEN application_status = 'approved'
                        AND status = 0
                    THEN 1 ELSE 0 END
                ) as suspend_deliveryman,

                SUM(CASE
                    WHEN active = 1
                        AND current_orders > {$maxOrder}
                    THEN 1 ELSE 0 END
                ) as unavailable_deliveryman,

                SUM(CASE
                    WHEN active = 1
                        AND current_orders < {$maxOrder}
                    THEN 1 ELSE 0 END
                ) as available_deliveryman
            ")
            ->first();

        $deliveryMen = $zoned(DeliveryMan::query())->zonewise()->available()->active()->get();

        return [
            'active_deliveryman' => $stats->active_deliveryman,
            'inactive_deliveryman' => $stats->inactive_deliveryman,
            'suspend_deliveryman' => $stats->suspend_deliveryman,
            'unavailable_deliveryman' => $stats->unavailable_deliveryman,
            'available_deliveryman' => $stats->available_deliveryman,
            'deliveryMen' => Helpers::deliverymen_list_formatting($deliveryMen),
        ];
    }

    /**
     * The ten order counters plus the item/store/customer totals, in two queries each.
     *
     * Every counter is a `SUM(CASE WHEN ...)` over one `orders` scan rather than its own query.
     * Null when another request is still building them and the wait ran out.
     */
    public function orderStats($zone_id, $module_id): ?array
    {
        $context = $this->orderStatsContext($zone_id, $module_id);

        // One build at a time per key: a request that finds the lock held waits for it and is
        // served from remember()'s own re-read. One that waits past the lock budget gets null --
        // "still building" -- rather than starting a second build beside the first. Its own lock
        // name, not flexible()'s: nothing builds this entry after the response.
        return $this->cachedOrderStats($zone_id, $module_id)
            ?? $this->waitingOnLock(
                'lock:'.ApiCache::key('admin_dashboard', $context),
                fn (): array => ApiCache::remember(
                    'admin_dashboard',
                    $context,
                    function () use ($zone_id, $module_id): array {
                        // This request may already have waited out the lock budget, so the build
                        // gets a time limit of its own rather than whatever of the 30 s is left.
                        @set_time_limit(300);

                        return $this->computeOrderStats($zone_id, $module_id);
                    }
                ),
                fn (): ?array => $this->cachedOrderStats($zone_id, $module_id)
            );
    }

    /**
     * The order stats if they are already cached, else null -- never computed. A page render reads
     * them this way and leaves a miss to the request its placeholder makes after the page loads.
     */
    public function cachedOrderStats($zone_id, $module_id): ?array
    {
        return ApiCache::get('admin_dashboard', $this->orderStatsContext($zone_id, $module_id));
    }

    private function orderStatsContext($zone_id, $module_id): array
    {
        $admin = auth('admin')->user();

        return [
            'zone' => $zone_id,
            'module' => $module_id,
            'type' => Config::get('module.current_module_type'),
            'period' => $this->params()['statistics_type'] ?? 'overall',
            // ZoneScope narrows Order, Store and Item to a zone-restricted admin's zone, so two
            // admins asking for the same zone_id can get different numbers. Same rule as
            // AdminSidebarCountService::context().
            'admin_zone' => ($admin && $admin->role_id != 1 && $admin->zone_id) ? $admin->zone_id : 'all',
        ];
    }

    private function computeOrderStats($zone_id, $module_id): array
    {
        $params = $this->params();
        $module_type = Config::get('module.current_module_type');

        $statistics_type = ($module_id && in_array($params['statistics_type'], ['today', 'this_year', 'this_month', 'this_week']))
            ? $params['statistics_type'] : 'overall';

        $isParcel = $module_id && $module_type == 'parcel';
        $zoneOnOrders = is_numeric($zone_id) && $module_id;
        $typeSql = $isParcel ? "`order_type` = 'parcel'" : "(`order_type` = 'take_away' or `order_type` = 'delivery')";

        $scheduledInSql = '((created_at <> schedule_at and (`schedule_at` between ? and ?) or `schedule_at` < ?) or created_at = schedule_at)';
        $scheduledInBind = [now()->toDateTimeString(), now()->addMinutes(30)->toDateTimeString(), now()->toDateTimeString()];
        $searchingSql = "`delivery_man_id` is null and `order_type` in ('delivery', 'parcel') and `order_status` not in ('delivered', 'failed', 'canceled', 'refund_requested', 'refund_request_canceled', 'refunded')";
        $failedSql = "`order_status` = 'failed' and not exists (select * from `offline_payments` where `orders`.`id` = `offline_payments`.`order_id`)";

        $dated = $statistics_type !== 'overall';

        $metrics = [
            'searching_for_dm' => [$searchingSql.' and '.$scheduledInSql, $scheduledInBind, 'created_at', true],
            'accepted_by_dm' => ["`order_status` = 'accepted'", [], 'accepted', true],
            'preparing_in_rs' => ["`order_status` in ('confirmed', 'processing', 'handover')", [], 'processing', true],
            'picked_up' => ["`order_status` = 'picked_up'", [], 'picked_up', true],
            'delivered' => ["`order_status` = 'delivered'", [], 'delivered', true],
            'canceled' => ["`order_status` = 'canceled'", [], 'canceled', true],
            'refund_requested' => [$dated ? "`order_status` = 'refund_requested'" : $failedSql, [], 'refund_requested', true],
            'refunded' => ["`order_status` = 'refunded'", [], 'refunded', true],
            'new_orders' => [null, [], 'schedule_at', (bool) $module_id],
            'total_orders' => [null, [], ($statistics_type == 'today' && $module_type == 'parcel') ? 'created_at' : null, (bool) $module_id],
        ];

        $select = [];
        $bindings = [];

        foreach ($metrics as $alias => [$statusSql, $statusBind, $dateColumn, $withType]) {
            $conditions = [];
            $binds = [];

            if ($statusSql !== null) {
                $conditions[] = $statusSql;
                $binds = array_merge($binds, $statusBind);
            }

            if ($withType) {
                $conditions[] = $typeSql;
            }

            if (! in_array($alias, ['refund_requested', 'refunded'], true)) {
                $conditions[] = Order::seriesCurrentSql();
            }

            if ($dateColumn !== null) {
                [$dateSql, $dateBind] = $alias == 'new_orders' && ! $dated
                    ? ['DATE(`schedule_at`) >= ?', [now()->subDays(30)->format('Y-m-d')]]
                    : $this->datePredicate($statistics_type, $dateColumn);

                if ($dateSql !== null) {
                    $conditions[] = $dateSql;
                    $binds = array_merge($binds, $dateBind);
                }
            }

            $select[] = empty($conditions)
                ? "count(*) as {$alias}"
                : 'sum(case when '.implode(' and ', $conditions)." then 1 else 0 end) as {$alias}";

            $bindings = array_merge($bindings, $binds);
        }

        $orderRow = Order::query()
            ->when($module_id, fn ($q) => $q->where('module_id', $module_id))
            ->when($zoneOnOrders, fn ($q) => $q->where('zone_id', $zone_id))
            ->toBase()
            ->selectRaw(implode(', ', $select), $bindings)
            ->first();

        [$newCase, $newBind] = $this->newDateCase('created_at', $module_id);
        $zoneOnStores = is_numeric($zone_id) && $module_id;
        $zoneOnCustomers = is_numeric($zone_id) && $module_id && $isParcel;

        $itemRow = Item::where('is_approved', 1)
            ->when($module_id, fn ($q) => $q->where('module_id', $module_id))
            ->toBase()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN {$newCase} THEN 1 ELSE 0 END) as new", $newBind)
            ->first();

        $storeRow = Store::approved()
            ->when($module_id, fn ($q) => $q->where('module_id', $module_id))
            ->when($zoneOnStores, fn ($q) => $q->where('zone_id', $zone_id))
            ->toBase()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN {$newCase} THEN 1 ELSE 0 END) as new", $newBind)
            ->first();

        $customerRow = User::when($zoneOnCustomers, fn ($q) => $q->where('zone_id', $zone_id))
            ->toBase()
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN {$newCase} THEN 1 ELSE 0 END) as new", $newBind)
            ->first();

        return [
            'searching_for_dm' => (int) ($orderRow?->searching_for_dm ?? 0),
            'accepted_by_dm' => (int) ($orderRow?->accepted_by_dm ?? 0),
            'preparing_in_rs' => (int) ($orderRow?->preparing_in_rs ?? 0),
            'picked_up' => (int) ($orderRow?->picked_up ?? 0),
            'delivered' => (int) ($orderRow?->delivered ?? 0),
            'canceled' => (int) ($orderRow?->canceled ?? 0),
            'refund_requested' => (int) ($orderRow?->refund_requested ?? 0),
            'refunded' => (int) ($orderRow?->refunded ?? 0),
            'total_orders' => (int) ($orderRow?->total_orders ?? 0),
            'total_items' => (int) $itemRow->total,
            'total_stores' => (int) $storeRow->total,
            'total_customers' => (int) $customerRow->total,
            'new_orders' => (int) ($orderRow?->new_orders ?? 0),
            'new_items' => (int) $itemRow->new,
            'new_stores' => (int) $storeRow->new,
            'new_customers' => (int) $customerRow->new,
        ];
    }

    /**
     * The customer / store / deliveryman counts behind the user-overview donut.
     */
    public function userOverview($zone_id, $module_id): array
    {
        $params = $this->params();

        if (is_numeric($zone_id)) {
            $customer = User::where('zone_id', $zone_id);
            $stores = Store::approved()->where('module_id', $module_id)->where(['zone_id' => $zone_id]);
            $delivery_man = DeliveryMan::where('application_status', 'approved')->where('zone_id', $zone_id)->Zonewise();
        } else {
            $customer = User::whereNotNull('id');
            $stores = Store::approved()->where('module_id', $module_id)->whereNotNull('id');
            $delivery_man = DeliveryMan::where('application_status', 'approved')->Zonewise();
        }

        $applyOverview = match ($params['user_overview']) {
            'overall' => fn ($q) => $q,
            // Ranges, not whereMonth/whereYear -- see the note on the yearly chart below.
            'this_month' => fn ($q) => $q->whereBetween('created_at', [
                now()->startOfMonth()->format('Y-m-d H:i:s'), now()->endOfMonth()->format('Y-m-d H:i:s'),
            ]),
            'this_year' => fn ($q) => $q->whereBetween('created_at', [
                now()->startOfYear()->format('Y-m-d H:i:s'), now()->endOfYear()->format('Y-m-d H:i:s'),
            ]),
            default => fn ($q) => $q->whereDate('created_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]),
        };

        return [
            'customer' => $applyOverview($customer)->count(),
            'stores' => $applyOverview($stores)->count(),
            'delivery_man' => $applyOverview($delivery_man)->count(),
        ];
    }

    /**
     * Everything a dashboard screen draws, in one array.
     *
     * `$withStats` is false only on `/admin/users`, which draws its own counters instead and never
     * had the order stats or the user overview in its `$data`. `$statsOnly` is true only on
     * `/admin/dispatch`, which stops after the order stats. Both used to be decided in here, one
     * from `url()` and one from `Route::currentRouteName()`; the caller knows which screen it is,
     * so it says so.
     *
     * `$defer` is a first page render: the order stats and the top customers come from cache or
     * not at all, and a miss is drawn as a placeholder the page fills after it loads --
     * `order_stats_pending` for the stats, a null `top_customers` for the leaderboard. `$wait`
     * builds a missing leaderboard inline instead of serving it empty. Either one can still come
     * back as a placeholder when another request's build outlasts the lock wait.
     */
    public function dashboardData(bool $withStats = true, bool $statsOnly = false, bool $defer = false, bool $wait = false): array
    {
        $params = $this->params();
        $dash_data = [];

        if ($withStats) {
            $data_os = ($defer
                ? $this->cachedOrderStats($params['zone_id'], $params['module_id'])
                : $this->orderStats($params['zone_id'], $params['module_id'])) ?? ['order_stats_pending' => true];

            if ($statsOnly) {
                return $data_os;
            }

            $dash_data = array_merge($data_os, $this->userOverview($params['zone_id'], $params['module_id']));
        }

        return array_merge($dash_data, $this->rankings($params, $defer, $wait), $this->commissionChart());
    }

    /**
     * The six top-6 lists.
     */
    private function rankings(array $params, bool $defer = false, bool $wait = false): array
    {
        // Ranked separately from $topOrderStoreIds below (wishlist count vs. order count are
        // different metrics), but the two rankings' top-6 lists overlap heavily in practice --
        // popular stores tend to rank high on both. Each used to hydrate its own Store models
        // (with the storage/translations/store_configs Store always eager-loads), so the shared
        // stores got fetched twice. Only the ranking queries run here; the actual Store rows are
        // hydrated once, together, below.
        $wishlistCounts = Wishlist::whereHas('store')
            ->when(is_numeric($params['module_id']), function ($q) use ($params) {
                return $q->whereHas('store', function ($query) use ($params) {
                    return $query->where('module_id', $params['module_id']);
                });
            })
            ->when(is_numeric($params['zone_id']), function ($q) use ($params) {
                return $q->whereHas('store', function ($query) use ($params) {
                    return $query->where('zone_id', $params['zone_id']);
                });
            })
            ->select('store_id', DB::raw('COUNT(store_id) as count'))->groupBy('store_id')
            ->having('count', '>', 0)
            ->orderBy('count', 'DESC')
            ->limit(6)->get();

        $top_sell = $this->topItems($params, 'order_count');
        $top_rated_foods = $this->topItems($params, 'rating_count');

        $top_deliveryman = DeliveryMan::select('id', 'f_name', 'phone', 'image')->with('storage')->withCount('orders')
            ->when(is_numeric($params['zone_id']), fn ($q) => $q->where('zone_id', $params['zone_id']))
            ->Zonewise()
            ->having('orders_count', '>', 0)
            ->orderBy('orders_count', 'desc')
            ->take(6)
            ->get();

        $top_customers = $this->topCustomers($params, $defer, $wait);

        $topOrderStoreIds = Store::select('id', 'order_count')->approved()
            ->when(is_numeric($params['module_id']), fn ($q) => $q->where('module_id', $params['module_id']))
            ->when(is_numeric($params['zone_id']), fn ($q) => $q->where('zone_id', $params['zone_id']))
            ->having('order_count', '>', 0)
            ->orderBy('order_count', 'desc')
            ->take(6)
            ->pluck('id');

        // One shared fetch for whichever stores either ranking needs -- id/name/logo/order_count
        // plus Store's own always-on storage/translations/store_configs eager loads, once, instead
        // of once per ranking.
        $topRatedStores = Config::get('module.current_module_type') === 'pharmacy'
            ? Store::select('id', 'name', 'logo')->withRatingAvg('avg_rating_all')->with('storage')->approved()
                ->when(is_numeric($params['module_id']), fn ($q) => $q->where('module_id', $params['module_id']))
                ->when(is_numeric($params['zone_id']), fn ($q) => $q->where('zone_id', $params['zone_id']))
                ->whereRatingAvg('>', 0)
                ->orderByDesc('avg_rating_all')
                ->take(6)
                ->get()
            : collect();

        $rankedStoreIds = $wishlistCounts->pluck('store_id')->merge($topOrderStoreIds)->unique()->values();
        $rankedStores = Store::select('id', 'name', 'logo', 'order_count')->with('storage')
            ->whereIn('id', $rankedStoreIds)->get()->keyBy('id');

        return [
            'popular' => $wishlistCounts
                ->map(fn ($row) => $row->setRelation('store', $rankedStores->get($row->store_id)))
                ->filter(fn ($row) => $row->store)
                ->values(),
            'top_sell' => $top_sell,
            'top_rated_foods' => $top_rated_foods,
            'top_rated_stores' => $topRatedStores,
            'top_deliveryman' => $top_deliveryman,
            'top_restaurants' => $topOrderStoreIds
                ->map(fn ($id) => $rankedStores->get($id))
                ->filter()
                ->values(),
            'top_customers' => $top_customers,
        ];
    }

    /**
     * The top-customer leaderboard. Null means "not built yet", which the page draws as a
     * placeholder: with `$defer` when nothing is cached, with `$wait` when another request's build
     * outlasted the wait. An empty collection still means no customers.
     */
    public function topCustomers(array $params, bool $defer = false, bool $wait = false): ?Collection
    {
        // Ranked from the orders side: withCount + having + orderByDesc ran a correlated
        // COUNT per user and sorted all of them to return six rows (12.9s, 2.2M rows examined
        // on 200k users), because HAVING on the counted alias cannot terminate early.
        // Grouping orders is served by orders_status_guest_user_index.
        // is_guest = 0 mirrors the User::orders() relation.
        // Even index-served this still counts every delivered order (27s on 2.5M orders), and no
        // covering index can be built portably -- its varchar columns must be prefixed. So a page
        // never waits for it: fresh for 10 minutes, refreshed after the response for up to a day,
        // and on a miss a placeholder whose follow-up request ($wait) builds it.
        $topCustomerOrderCounts = $this->cachedWithoutWaiting(
            'admin_top_customers',
            ['zone' => is_numeric($params['zone_id']) ? (int) $params['zone_id'] : 'all'],
            [600, 86400],
            function () use ($params) {
                @set_time_limit(300);

                return DB::table('orders')
                    ->where(fn ($orders) => $orders->whereNull('repeat_type')->orWhereNotNull('parent_order_id'))
                    ->selectRaw('user_id, COUNT(*) AS order_count')
                    ->where('order_status', 'delivered')
                    ->where('is_guest', 0)
                    ->whereNotNull('user_id')
                    ->when(is_numeric($params['zone_id']), function ($query) use ($params) {
                        // Users in the zone, not orders in it: orders.zone_id is the store's zone.
                        return $query->whereIn('user_id', User::select('id')->where('zone_id', $params['zone_id']));
                    })
                    ->groupBy('user_id')
                    ->orderByDesc('order_count')
                    ->limit(6)
                    ->pluck('order_count', 'user_id');
            },
            ($defer || $wait) ? null : collect(),
            $wait,
            $defer,
        );

        if ($topCustomerOrderCounts === null) {
            return null;
        }

        return User::select('id', 'f_name', 'phone', 'image')->with('storage')
            ->whereIn('id', $topCustomerOrderCounts->keys())
            ->get()
            ->each(function ($customer) use ($topCustomerOrderCounts) {
                $customer->order_count = (int) ($topCustomerOrderCounts[$customer->id] ?? 0);
            })
            ->sortByDesc('order_count')
            ->values();
    }

    /**
     * Top six items by one counter column.
     *
     * The zone filter has two arms because a pharmacy item can be shared across stores: it has no
     * `store_id` of its own and is reached through `pharmacyStoreItems`.
     */
    private function topItems(array $params, string $column)
    {
        return Item::withoutGlobalScope(ZoneScope::class)
            ->select('id', 'name', 'image', $column)
            ->with('storage')
            ->when(is_numeric($params['module_id']), fn ($q) => $q->where('items.module_id', $params['module_id']))
            ->when(is_numeric($params['zone_id']), fn ($q) => $q->where(fn ($zone) => $zone
                ->whereHas('store', fn ($query) => $query->where('zone_id', $params['zone_id']))
                ->orWhere(fn ($shared) => $shared->whereNull('items.store_id')
                    ->whereHas('pharmacyStoreItems.store', fn ($query) => $query->where('zone_id', $params['zone_id'])))))
            ->having($column, '>', 0)
            ->orderBy($column, 'desc')
            ->when($column === 'rating_count', fn ($q) => $q->orderBy('id'))
            ->take(6)
            ->get();
    }

    /**
     * The earning graph: sell, commission and delivery commission per bucket, plus the labels.
     *
     * The labels are pre-quoted because the view drops them straight into a JS array literal.
     */
    public function commissionChart(): array
    {
        $params = $this->params();
        $months = ['"Jan"', '"Feb"', '"Mar"', '"Apr"', '"May"', '"Jun"', '"Jul"', '"Aug"', '"Sep"', '"Oct"', '"Nov"', '"Dec"'];
        $days = ['"Mon"', '"Tue"', '"Wed"', '"Thu"', '"Fri"', '"Sat"', '"Sun"'];

        $total_sell = [];
        $commission = [];
        $delivery_commission = [];
        $label = [];
        $currentYear = now()->format('Y');

        $commissionSelect = [
            DB::raw('SUM(order_amount) as total_sell'),
            DB::raw("SUM(admin_commission + admin_expense - delivery_fee_comission + COALESCE((SELECT CASE WHEN orders.delivery_type = 'express' THEN orders.delivery_type_charge ELSE 0 END FROM orders WHERE orders.id = order_transactions.order_id), 0)) as commission"),
            DB::raw('SUM(delivery_fee_comission) as delivery_commission'),
        ];

        $applyFilters = function ($q) use ($params) {
            return $q->when(is_numeric($params['module_id']), function ($q) use ($params) {
                return $q->where('module_id', $params['module_id']);
            })
                ->when(is_numeric($params['zone_id']), function ($q) use ($params) {
                    return $q->where('zone_id', $params['zone_id']);
                });
        };

        switch ($params['commission_overview']) {
            case 'this_week':
                $weekStartDate = now()->startOfWeek();
                $rows = $applyFilters(OrderTransaction::NotRefunded())
                    ->whereBetween('created_at', [$weekStartDate->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')])
                    ->select(array_merge([DB::raw('DATE(created_at) as period')], $commissionSelect))
                    ->groupBy('period')
                    ->get()->keyBy('period');

                for ($i = 0; $i < 7; $i++) {
                    $row = $rows->get($weekStartDate->copy()->addDays($i)->format('Y-m-d'));
                    $total_sell[$i] = $row?->total_sell ?? 0;
                    $commission[$i] = $row?->commission ?? 0;
                    $delivery_commission[$i] = $row?->delivery_commission ?? 0;
                }

                $label = $days;
                break;

            case 'this_month':
                $start = now()->startOfMonth();
                $total_days = now()->daysInMonth;
                $weeks = [
                    '"Day 1-7"',
                    '"Day 8-14"',
                    '"Day 15-21"',
                    '"Day 22-'.$total_days.'"',
                ];

                $ranges = [];
                for ($i = 1; $i <= 4; $i++) {
                    $end = $start->copy()->addDays(6);
                    if ($i == 4) {
                        $end = now()->endOfMonth();
                    }
                    $ranges[$i] = ["{$start->format('Y-m-d')} 00:00:00", "{$end->format('Y-m-d')} 23:59:59"];
                    $start = $end->copy()->addDay();
                }

                $caseSql = 'CASE';
                foreach ($ranges as $idx => $range) {
                    $caseSql .= " WHEN created_at BETWEEN '{$range[0]}' AND '{$range[1]}' THEN {$idx}";
                }
                $caseSql .= ' END';

                $rows = $applyFilters(OrderTransaction::NotRefunded())
                    ->whereBetween('created_at', [$ranges[1][0], $ranges[4][1]])
                    ->select(array_merge([DB::raw("{$caseSql} as period")], $commissionSelect))
                    ->groupBy('period')
                    ->get()->keyBy('period');

                for ($i = 1; $i <= 4; $i++) {
                    $row = $rows->get($i);
                    $total_sell[$i] = $row?->total_sell ?? 0;
                    $commission[$i] = $row?->commission ?? 0;
                    $delivery_commission[$i] = $row?->delivery_commission ?? 0;
                }

                $label = $weeks;
                break;

            case 'this_year':
            default:
                // A range, not whereYear(): year(created_at) = ? cannot use the index.
                // Grouping by MONTH() is fine -- only the WHERE decides index usability.
                $rows = $applyFilters(OrderTransaction::NotRefunded())
                    ->whereBetween('created_at', [
                        $currentYear.'-01-01 00:00:00',
                        $currentYear.'-12-31 23:59:59',
                    ])
                    ->select(array_merge([DB::raw('MONTH(created_at) as period')], $commissionSelect))
                    ->groupBy('period')
                    ->get()->keyBy('period');

                for ($i = 1; $i <= 12; $i++) {
                    $row = $rows->get($i);
                    $total_sell[$i] = $row?->total_sell ?? 0;
                    $commission[$i] = $row?->commission ?? 0;
                    $delivery_commission[$i] = $row?->delivery_commission ?? 0;
                }
                $label = $months;
        }

        return [
            'total_sell' => $total_sell,
            'commission' => $commission,
            'delivery_commission' => $delivery_commission,
            'label' => $label,
        ];
    }

    /**
     * A cached value the admin never waits for, unless $wait. Fresh (younger than $ttl[0]):
     * served. Stale: served, and rebuilt after the response. Missing: $whileBuilding now, built
     * after the response -- or, with $wait, built inline under the build lock and cached; or, with
     * $placeholder, not built here at all, because the page's placeholder requests it with $wait.
     * Entries live $ttl[1] seconds. Uses Laravel's flexible-cache key names
     * (illuminate:cache:flexible:*, framework-internal in Laravel 12 -- re-check them on an upgrade)
     * so a build here and Cache::flexible() never overlap on the same key. StoreService has a copy
     * whose $wait builds without taking the lock.
     */
    private function cachedWithoutWaiting(string $group, mixed $context, array $ttl, callable $compute, mixed $whileBuilding, bool $wait = false, bool $placeholder = false): mixed
    {
        if (! ApiCache::enabled()) {
            // A page drawing a placeholder still leaves the build to the placeholder's request.
            return $placeholder ? $whileBuilding : $compute();
        }

        $store = ApiCache::store();
        $key = ApiCache::key($group, $context);
        $stamp = "illuminate:cache:flexible:created:{$key}";
        $cached = $store->many([$key, $stamp]);
        $value = $cached[$key];
        $created = $cached[$stamp];

        // Fresh: served from this one read. Handing it to flexible() instead would read again and
        // compute inline if the entry expired in between -- the one way a request could still wait.
        if ($value !== null && $created !== null && $created + $ttl[0] > now()->getTimestamp()) {
            return $value;
        }

        // A caller that waits builds a missing value inline, under the same lock the deferred build
        // takes: whichever of the two runs second re-reads the value instead of counting again. A
        // wait that runs out re-reads too and, still empty, answers $whileBuilding ("still
        // building") instead of starting a second build beside the one holding the lock.
        if ($wait && $value === null) {
            return $this->waitingOnLock(
                "illuminate:cache:flexible:lock:{$key}",
                function () use ($store, $key, $stamp, $ttl, $compute) {
                    $value = $store->get($key);

                    if ($value === null) {
                        $value = $compute();
                        $store->putMany([$key => $value, $stamp => now()->getTimestamp()], $ttl[1]);
                    }

                    return $value;
                },
                fn () => $store->get($key) ?? $whileBuilding
            );
        }

        // Missing, for a page that draws a placeholder: its own follow-up request builds the value.
        // Building here as well would only park that request on this build's lock -- a second
        // worker held for nothing.
        if ($placeholder && $value === null) {
            return $whileBuilding;
        }

        // Stale or missing: rebuilt after the response, one build at a time under flexible()'s own
        // lock name, and skipped when another build has finished since this request read the stamp.
        // A store without locks (APC) just builds.
        $build = function () use ($store, $key, $stamp, $created, $ttl, $compute) {
            if ($store->get($stamp) !== $created) {
                return;
            }

            $store->putMany([$key => $compute(), $stamp => now()->getTimestamp()], $ttl[1]);
        };
        defer(fn () => $store->getStore() instanceof LockProvider
            ? $store->getStore()->lock("illuminate:cache:flexible:lock:{$key}", self::LOCK_TTL)->get($build)
            : $build(), "cached_without_waiting:{$key}");

        // Stale, or written by remember() without a stamp: still right, so serve it meanwhile.
        return $value ?? $whileBuilding;
    }

    /**
     * Runs $callback holding the lock $name, waiting while another request holds it for at most
     * what is left of this request's LockWaitBudget (`api_cache.lock_wait`, shared by every wait in
     * the request). The callback re-reads the cache itself, so a request that waited is
     * served what the holder built. If the wait runs out -- a slow build, or a crashed holder whose
     * lock lapses after LOCK_TTL -- $onTimeout answers instead, so a waiter never starts a second
     * build. A store without locks (APC) just runs the callback.
     */
    private function waitingOnLock(string $name, callable $callback, callable $onTimeout): mixed
    {
        $store = ApiCache::store()->getStore();

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        return LockWaitBudget::run($store->lock($name, self::LOCK_TTL), $callback, $onTimeout);
    }
}
