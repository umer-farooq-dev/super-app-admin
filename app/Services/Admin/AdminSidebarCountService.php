<?php

namespace App\Services\Admin;

use App\Models\Module;
use App\Models\Order;
use App\Services\Item\PharmacyItemService;
use App\Support\Cache\ApiCache;
use App\Support\Cache\LockWaitBudget;
use App\Services\Item\TempProductService;
use App\Services\Store\StoreService;
use App\Services\Order\OrderService;
use Illuminate\Contracts\Cache\LockProvider;

class AdminSidebarCountService
{
    private const SCHEDULED_IN = '((created_at <> schedule_at and (schedule_at between ? and ?) or schedule_at < ?) or created_at = schedule_at)';

    private const OFFLINE_EXISTS = 'exists (select * from `offline_payments` where `orders`.`id` = `offline_payments`.`order_id`)';

    /** Seconds a build lock outlives a crashed holder: at least a request's own time limit. */
    private const LOCK_TTL = 300;

    public static function get(?int $moduleId, bool $isParcel): array
    {
        return self::remember(
            variant: $isParcel ? 'parcel' : 'store',
            moduleId: $moduleId,
            callback: fn (): array => self::compute(moduleId: $moduleId, isParcel: $isParcel)
        );
    }

    public static function remember(string $variant, ?int $moduleId, callable $callback): array
    {
        return ApiCache::remember(
            group: 'admin_sidebar_counts',
            context: self::context(moduleId: $moduleId, variant: $variant),
            callback: $callback,
            extraTags: self::moduleTags(moduleId: $moduleId)
        );
    }

    /**
     * The dispatch rail's two badges for one module, building them on a miss. One build at a time
     * per module: a request that finds the lock held waits for it and is served from remember()'s
     * own re-read; one that waits past the lock budget gets null -- "still building" -- rather
     * than counting beside the first.
     */
    public static function dispatch(int $moduleId, bool $isParcel): ?array
    {
        return self::cachedDispatch(moduleId: $moduleId) ?? self::waitingOnLock(
            name: 'lock:'.self::dispatchKey(moduleId: $moduleId),
            callback: fn (): array => self::remember(
                variant: 'dispatch',
                moduleId: $moduleId,
                callback: fn (): array => self::dispatchCounts(moduleId: $moduleId, isParcel: $isParcel)
            ),
            onTimeout: fn (): ?array => self::cachedDispatch(moduleId: $moduleId)
        );
    }

    /**
     * The dispatch badges for one module if they are already cached, else null -- never counted.
     * The rail renders a placeholder for a miss and fetches it after the page loads.
     */
    public static function cachedDispatch(int $moduleId): ?array
    {
        return ApiCache::enabled() ? ApiCache::store()->get(self::dispatchKey(moduleId: $moduleId)) : null;
    }

    /**
     * Ids of the given modules the dispatch rail shows this admin, keyed to whether each is parcel.
     *
     * @return array<int, bool>
     */
    public static function dispatchModules(array $moduleIds): array
    {
        $admin = auth('admin')->user();

        // The rail's own module query (_sidebar_v2_dispatch), so this never counts a module the
        // rail would not show.
        return Module::whereIn('id', array_map('intval', $moduleIds))
            ->whereNotIn('module_type', ['rental', 'ride-share'])
            ->when($admin?->zone_id, fn ($q) => $q->whereHas('zones', fn ($zones) => $zones->where('zone_id', $admin->zone_id)))
            ->Active()
            ->pluck('module_type', 'id')
            ->map(fn (string $type): bool => $type === 'parcel')
            ->all();
    }

    private static function dispatchKey(int $moduleId): string
    {
        return ApiCache::key(
            group: 'admin_sidebar_counts',
            context: self::context(moduleId: $moduleId, variant: 'dispatch'),
            extraTags: self::moduleTags(moduleId: $moduleId)
        );
    }

    private static function dispatchCounts(int $moduleId, bool $isParcel): array
    {
        // The badge loop may already have waited out the lock budget and counted other modules,
        // so each module's count gets a time limit of its own rather than whatever of 30 s is left.
        @set_time_limit(300);

        if ($isParcel) {
            return [
                'unassigned' => (int) Order::where('module_id', $moduleId)->SearchingForDeliveryman()->OrderScheduledIn(30)->ParcelOrder()->count(),
                'ongoing' => (int) Order::where('module_id', $moduleId)->Ongoing()->OrderScheduledIn(30)->ParcelOrder()->count(),
            ];
        }

        return [
            'unassigned' => (int) Order::where('module_id', $moduleId)->SearchingForDeliveryman()->OrderScheduledIn(30)->StoreOrder()->count(),
            'ongoing' => (int) Order::where('module_id', $moduleId)->Ongoing()->OrderScheduledIn(30)->StoreOrder()->count(),
        ];
    }

    /**
     * Runs $callback holding the lock $name, waiting while another request holds it for at most
     * what is left of this request's LockWaitBudget (`api_cache.lock_wait`, shared by every wait in
     * the request -- the badge loop takes one lock per module). If the wait runs out -- a slow build, or a crashed holder whose lock
     * lapses after LOCK_TTL -- $onTimeout answers instead, so a waiter never starts a second build.
     * A store without locks (APC) just runs the callback. Same as AdminDashboardService::waitingOnLock().
     */
    private static function waitingOnLock(string $name, callable $callback, callable $onTimeout): mixed
    {
        $store = ApiCache::store()->getStore();

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        return LockWaitBudget::run($store->lock($name, self::LOCK_TTL), $callback, $onTimeout);
    }

    public static function flush(?int $moduleId = null): void
    {
        ApiCache::bust($moduleId === null ? 'sidebar_counts' : self::moduleTag(moduleId: $moduleId));
    }

    private static function moduleTag(int $moduleId): string
    {
        return 'sidebar_counts_module_' . $moduleId;
    }

    private static function moduleTags(?int $moduleId): array
    {
        return $moduleId === null ? [] : [self::moduleTag(moduleId: $moduleId)];
    }

    private static function context(?int $moduleId, string $variant): array
    {
        $admin = auth('admin')->user();

        return [
            'module' => $moduleId ?? 'none',
            'variant' => $variant,
            'zone' => ($admin && $admin->role_id != 1 && $admin->zone_id) ? $admin->zone_id : 'all',
        ];
    }

    private static function compute(?int $moduleId, bool $isParcel): array
    {
        return array_merge(self::orderCounts(moduleId: $moduleId, isParcel: $isParcel), [
            'count_new_items' => self::newItemCount(moduleId: $moduleId),
            'count_new_stores' => app(StoreService::class)->countWithPendingVendor($moduleId),
        ]);
    }

    private static function newItemCount(?int $moduleId): int
    {
        if ($moduleId && config('module.current_module_type') === 'pharmacy') {
            return app(PharmacyItemService::class)->countPending($moduleId);
        }

        return app(TempProductService::class)->countUnscopedForModule($moduleId);
    }

    private static function orderCounts(?int $moduleId, bool $isParcel): array
    {
        $now = now()->toDateTimeString();
        $until = now()->addMinutes(30)->toDateTimeString();
        $window = [$now, $until, $now];

        $select = ['count(*) as count_all'];
        $bindings = [];

        $add = function (string $alias, string $condition, array $binds = []) use (&$select, &$bindings): void {
            $select[] = "sum(case when {$condition} then 1 else 0 end) as {$alias}";
            foreach ($binds as $bind) {
                $bindings[] = $bind;
            }
        };

        $add('count_pending', "order_status = 'pending' and " . self::SCHEDULED_IN, $window);
        $add('count_accepted', "order_status = 'accepted' and " . self::SCHEDULED_IN, $window);
        $add('count_processing', "order_status in ('confirmed', 'processing', 'handover') and " . self::SCHEDULED_IN, $window);
        $add('count_otw', "order_status = 'picked_up' and " . self::SCHEDULED_IN, $window);
        $add('count_delivered', "order_status = 'delivered'");
        $add('count_canceled', "order_status = 'canceled'");
        $add('count_failed', "order_status = 'failed' and not " . self::OFFLINE_EXISTS);
        $add('count_offline', "payment_method = 'offline_payment' and " . self::OFFLINE_EXISTS);

        if ($isParcel) {
            $add('count_unassigned', "delivery_man_id is null and order_type in ('delivery', 'parcel') and order_status not in ('delivered', 'failed', 'canceled', 'refund_requested', 'refund_request_canceled', 'refunded') and " . self::SCHEDULED_IN, $window);
            $add('count_ongoing', "order_status in ('accepted', 'confirmed', 'processing', 'handover', 'picked_up') and " . self::SCHEDULED_IN, $window);
        } else {
            $add('count_scheduled', "created_at <> schedule_at and scheduled = '1'");
            $add('count_repeat', 'repeat_type is not null');
        }

        $row = app(OrderService::class)->moduleOrderCounts(isParcel: $isParcel, moduleId: $moduleId, select: $select, bindings: $bindings, seriesCurrent: true);
        $refunds = $isParcel ? null : app(OrderService::class)->moduleOrderCounts(
            isParcel: false,
            moduleId: $moduleId,
            select: ["coalesce(sum(order_status = 'refunded'), 0) as count_refunded", "coalesce(sum(order_status = 'refund_requested'), 0) as count_refund_req"],
            bindings: [],
        );

        $defaults = [
            'count_all' => 0,
            'count_scheduled' => 0,
            'count_repeat' => 0,
            'count_pending' => 0,
            'count_accepted' => 0,
            'count_processing' => 0,
            'count_otw' => 0,
            'count_delivered' => 0,
            'count_canceled' => 0,
            'count_failed' => 0,
            'count_refunded' => 0,
            'count_offline' => 0,
            'count_refund_req' => 0,
            'count_unassigned' => 0,
            'count_ongoing' => 0,
        ];

        foreach ($defaults as $alias => $default) {
            $defaults[$alias] = (int) ($row?->{$alias} ?? $refunds?->{$alias} ?? $default);
        }

        return $defaults;
    }
}
