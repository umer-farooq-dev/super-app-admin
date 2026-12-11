<?php

namespace App\Services\Vendor;

use App\Models\Item;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Models\TempProduct;
use App\Models\Vendor;
use App\Services\BaseService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Order\OrderTransactionService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Rental\Entities\TripTransaction;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\Vehicle;
use Modules\Service\Entities\BookingTransaction;
use Modules\Service\Entities\Service;
use Modules\Service\Entities\ServiceBooking;
use Modules\Service\Entities\TempService;

/**
 * The Business level's figures: the vendor's stores taken together (multi-store plan, Phase 5).
 *
 * Items and orders carry module and store scopes that answer for one store at a time, so every
 * query here drops them and filters on the vendor's own store ids instead (plan §7: aggregates
 * across modules must neither leak nor miss rows).
 *
 * A vendor's stores sell in three ways, each in its own tables: orders (food, grocery, pharmacy,
 * ecommerce), rental trips and service bookings. Every figure takes all three (settled
 * 2026-11-11) -- a module whose addon is not published is skipped, its tables may not exist.
 * Earning is the provider's `store_amount` everywhere; commission given is the admin's cut:
 * `admin_commission` on a trip or booking, the order's item commission otherwise.
 */
class BusinessOverviewService extends BaseService
{
    public const PERIODS = ['today', 'this_week', 'this_month', 'this_year', 'overall'];

    /**
     * Every status of each kind of sale, one tile each, in the order the dashboard shows them. A
     * section's tiles add up to its total exactly: `awaiting_payment` / `awaiting_deposit` are the
     * pending orders and trips still waiting for money, and `other` catches any status not listed.
     */
    public const SECTION_STATUSES = [
        'order' => ['pending', 'awaiting_payment', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up', 'delivered',
            'refund_requested', 'refund_request_canceled', 'refunded', 'canceled', 'failed'],
        'rental' => ['pending', 'awaiting_deposit', 'confirmed', 'ongoing', 'completed', 'canceled', 'payment_failed'],
        'service' => ['pending', 'accepted', 'confirmed', 'ongoing', 'on_hold', 'completed', 'canceled'],
    ];

    /** The trip / booking statuses a provider's details page counts as ongoing. */
    private const PROVIDER_RUNNING = [
        'rental' => ['pending', 'awaiting_deposit', 'confirmed', 'ongoing'],
        'service' => ['pending', 'accepted', 'confirmed', 'ongoing', 'on_hold'],
    ];

    /** @return int[] */
    public function storeIds(Vendor $vendor): array
    {
        return Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->orderBy('id')->pluck('id')->all();
    }

    /** $storeIds narrows it to some of the vendor's stores — one, for the app's store home. */
    public function counters(Vendor $vendor, string $period, ?array $storeIds = null): array
    {
        $ids = $storeIds ?? $this->storeIds($vendor);
        $sections = $this->statusSections($ids, $period);

        return [
            // Approved stores, as the profile and My Stores count them; the rest are requests.
            'stores' => Store::withoutGlobalScopes()->whereIn('id', $ids)->where('approval_status', Store::APPROVAL_APPROVED)->count(),
            'stores_requested' => Store::withoutGlobalScopes()->whereIn('id', $ids)->where('approval_status', '!=', Store::APPROVAL_APPROVED)->count(),
            'items' => $this->catalogueCount($ids),
            // Every order, trip and booking: the sections' totals added up.
            'orders' => array_sum(array_column($sections, 'total')),
            'sections' => $sections,
        ] + $this->groupedStatuses($sections);
    }

    /**
     * What a vendor's stores sell, and so which cards and order blocks they get: items for any
     * ordinary store (or none at all), trips once there is at least one Rental provider and the
     * addon is published, bookings likewise for Service. One rule for the overview's cards and
     * its order blocks, in the panel, the app and the admin's vendor page.
     *
     * @return array{order: bool, rental: bool, service: bool}
     */
    public function kinds(Collection $types): array
    {
        $types = $types->filter()->unique();

        return [
            'order' => $types->isEmpty() || $types->diff(['rental', 'service'])->isNotEmpty(),
            'rental' => $types->contains('rental') && addon_published_status('Rental') === 1,
            'service' => $types->contains('service') && service_addon_active(),
        ];
    }

    /**
     * The overview's cards. Every count includes what is still pending, and says how much of it is.
     *
     * Stores are the approved ones, with the pending ones under them (Rental and Service providers
     * included), as the admin's vendor page counts them. Items, services and
     * vehicles are what each store's line in the store switcher counts (catalogueCounts(): a
     * pharmacy's own listings, a provider's services or vehicles, an ordinary store's items), so
     * the cards add up to the switcher. Each gets a card only by kinds(). The count is what is
     * listed now; requests still waiting for the admin are not in it and show only as pending
     * under it. Vehicles have no approval step. Orders are every
     * order, trip and booking over the period (`counters()`), with the ones not finished yet.
     *
     * @param  array  $counters  counters() for the same vendor and period
     * @return array<string, array<string, int>> stores, items?, services?, vehicles?, orders
     */
    public function overviewCards(Vendor $vendor, array $counters): array
    {
        $stores = Store::withoutGlobalScopes()->with('module:id,module_type')->where('vendor_id', $vendor->id)
            ->get(['id', 'vendor_id', 'module_id', 'approval_status']);
        $typeOf = fn (Store $store) => $store->module?->module_type;
        $kinds = $this->kinds($stores->map($typeOf));
        $catalogue = app(VendorLayoutService::class)->catalogueCounts($stores);
        $idsOf = fn (array $types, bool $in = true) => $stores->filter(fn (Store $store) => in_array($typeOf($store), $types, true) === $in)->pluck('id')->all();
        $listed = fn (array $ids) => array_sum(array_map(fn ($id) => $catalogue[$id]['count'] ?? 0, $ids));
        // The panel's StoreScope would narrow the request tables to the selected store: none here.
        $requests = fn (mixed $model, array $ids) => $model::withoutGlobalScopes()->whereIn('store_id', $ids)->where('is_rejected', 0)->count();

        $approved = $stores->where('approval_status', Store::APPROVAL_APPROVED)->count();
        $pending = $stores->where('approval_status', Store::APPROVAL_PENDING)->count();
        $cards = ['stores' => ['total' => $approved, 'pending' => $pending]];

        if ($kinds['order']) {
            $ids = $idsOf(['rental', 'service'], false);
            $cards['items'] = ['total' => $listed($ids), 'pending' => $requests(TempProduct::class, $ids)];
        }

        if ($kinds['service']) {
            $ids = $idsOf(['service']);
            $cards['services'] = ['total' => $listed($ids), 'pending' => $requests(TempService::class, $ids)];
        }

        if ($kinds['rental']) {
            $cards['vehicles'] = ['total' => $listed($idsOf(['rental']))];
        }

        $cards['orders'] = ['total' => $counters['orders'], 'ongoing' => $counters['pending'] + $counters['ongoing']];

        return $cards;
    }

    /**
     * The pending stores and the listed items (services / vehicles) of the vendor's Service and
     * Rental providers, each only when the vendor runs that kind (kinds()). The same counts the
     * overview cards and the store switcher use, split by kind.
     *
     * @return array<string, array{pending_stores: int, total_items: int}> service_providers?, rental_providers?
     */
    public function providerScopes(Vendor $vendor): array
    {
        $stores = Store::withoutGlobalScopes()->with('module:id,module_type')->where('vendor_id', $vendor->id)
            ->get(['id', 'vendor_id', 'module_id', 'approval_status']);
        $kinds = $this->kinds($stores->map(fn (Store $store) => $store->module?->module_type));
        $catalogue = app(VendorLayoutService::class)->catalogueCounts($stores);
        $scopes = [];

        foreach (['service' => 'service_providers', 'rental' => 'rental_providers'] as $type => $key) {
            if (! $kinds[$type]) {
                continue;
            }
            $ofKind = $stores->filter(fn (Store $store) => $store->module?->module_type === $type);
            $scopes[$key] = [
                'pending_stores' => $ofKind->where('approval_status', Store::APPROVAL_PENDING)->count(),
                'total_items' => (int) $ofKind->sum(fn (Store $store) => $catalogue[$store->id]['count'] ?? 0),
            ];
        }

        return $scopes;
    }

    /**
     * overviewCards() as the cards draw them, in the admin's vendor-page look: label, icon, tone,
     * value and a foot of label => count (pending, or ongoing for orders). Shared by the panel's
     * Business overview and the admin's vendor page so the two cannot drift.
     *
     * @return list<array{key: string, label: string, icon: string, tone: string, value: int, foot: array<string, int>}>
     */
    public function presentCards(array $cards): array
    {
        $defs = [
            'stores' => [translate('messages.Stores'), 'tio-shop-outlined', 'teal', 'pending', translate('Pending')],
            'items' => [translate('messages.Items'), 'tio-category-outlined', 'violet', 'pending', translate('Pending')],
            'services' => [translate('messages.Services'), 'tio-briefcase-outlined', 'amber', 'pending', translate('Pending')],
            'vehicles' => [translate('messages.Vehicles'), 'tio-car', 'green', null, null],
            'orders' => [translate('messages.Orders'), 'tio-shopping-cart', 'blue', 'ongoing', translate('Ongoing orders')],
        ];

        return collect($cards)->map(function (array $card, string $key) use ($defs) {
            [$label, $icon, $tone, $footKey, $footLabel] = $defs[$key];

            return [
                'key' => $key,
                'label' => $label,
                'icon' => $icon,
                'tone' => $tone,
                'value' => (int) $card['total'],
                'foot' => $footKey ? [$footLabel => (int) $card[$footKey]] : [],
            ];
        })->values()->all();
    }

    /** Store-level counts for the profile cards: stores (pending), items (pending / active), orders (ongoing). */
    public function profileCounters(Vendor $vendor): array
    {
        $stores = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->get(['id', 'approval_status']);
        $ids = $stores->pluck('id')->all();
        $items = Item::withoutGlobalScopes()->whereIn('store_id', $ids);
        $orders = $this->counters($vendor, 'overall', $ids);

        return [
            'stores' => $stores->where('approval_status', Store::APPROVAL_APPROVED)->count(),
            'stores_pending' => $stores->where('approval_status', Store::APPROVAL_PENDING)->count(),
            // Items, services and rental vehicles together; pending and active are items' own.
            'items' => $this->catalogueCount($ids),
            'items_pending' => (clone $items)->where('is_approved', 0)->count(),
            'items_active' => (clone $items)->where('status', 1)->count(),
            'orders' => $orders['orders'],
            'orders_ongoing' => $orders['ongoing'],
        ];
    }

    /**
     * Gross earning (the vendor's share of each order) over the period, bucketed for the chart:
     * by hour today, by day this week / month, by month this year. Overall is by year, from the
     * year the first store was created; when that is this year -- a single, lone point -- it is by
     * month like this year (MONTH() alone would add up the same month of different years).
     *
     * @return array{total: float, labels: string[], values: float[], commission_total: float, commission_values: float[]}
     */
    public function earningChart(Vendor $vendor, string $period, ?array $storeIds = null): array
    {
        $storeIds ??= $this->storeIds($vendor);
        $created = $storeIds ? Store::withoutGlobalScopes()->whereIn('id', $storeIds)->min('created_at') : null;
        $firstYear = min($created ? Carbon::parse($created)->year : now()->year, now()->year);
        $buckets = $period === 'overall' && $firstYear < now()->year ? 'years' : $period;

        $labels = match ($buckets) {
            'years' => collect(range($firstYear, now()->year))->mapWithKeys(fn ($y) => [$y => (string) $y]),
            'today' => collect(range(0, 23))->mapWithKeys(fn ($h) => [$h => sprintf('%02d:00', $h)]),
            'this_week' => collect(range(0, 6))->mapWithKeys(fn ($d) => [
                now()->startOfWeek()->addDays($d)->toDateString() => now()->startOfWeek()->addDays($d)->translatedFormat('D'),
            ]),
            'this_month' => collect(range(1, now()->daysInMonth))->mapWithKeys(fn ($d) => [$d => (string) $d]),
            default => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create(null, $m)->translatedFormat('M')]),
        };
        $bucketOf = fn (string $column) => match ($buckets) {
            'years' => "YEAR({$column})",
            'today' => "HOUR({$column})",
            'this_week' => "DATE({$column})",
            'this_month' => "DAY({$column})",
            default => "MONTH({$column})",
        };

        $earning = $commission = array_fill_keys($labels->keys()->all(), 0.0);

        foreach ($this->earnings($storeIds) as [$query, $table, $commissionSql]) {
            $rows = $this->inPeriod($query, $period)->toBase()
                ->selectRaw($bucketOf("{$table}.created_at")." as bucket, SUM({$table}.store_amount) as earning, SUM({$commissionSql}) as commission")
                ->groupBy('bucket')->get();

            foreach ($rows as $row) {
                if (array_key_exists($row->bucket, $earning)) {
                    $earning[$row->bucket] += (float) $row->earning;
                    $commission[$row->bucket] += (float) $row->commission;
                }
            }
        }

        $series = fn (array $sums) => array_map(fn ($value) => round($value, 2), array_values($sums));

        return [
            'total' => round(array_sum($earning), 2),
            'labels' => $labels->values()->all(),
            'values' => $series($earning),
            // Beside the earnings, in the same buckets, for the chart's second line.
            'commission_total' => round(array_sum($commission), 2),
            'commission_values' => $series($commission),
        ];
    }

    /** Each store's share of the period's earning, for the donut. */
    public function storeWiseEarning(Vendor $vendor, string $period): Collection
    {
        // Hydrated with translations rather than pluck()ed: the name is a translated accessor, which
        // pluck() still runs — one translations query per store.
        $stores = Store::withoutGlobalScopes()->with('translations')->where('vendor_id', $vendor->id)
            ->get(['id', 'name'])->mapWithKeys(fn (Store $store) => [$store->id => $store->name]);
        $sums = [];
        foreach ($this->earnings($stores->keys()->all()) as [$query, $table, , $ownerColumn]) {
            $rows = $this->inPeriod($query, $period)->toBase()
                ->selectRaw("{$table}.{$ownerColumn} as store_id, SUM({$table}.store_amount) as earning")
                ->groupBy("{$table}.{$ownerColumn}")->pluck('earning', 'store_id');

            foreach ($rows as $id => $amount) {
                $sums[$id] = ($sums[$id] ?? 0) + (float) $amount;
            }
        }

        return $stores->map(fn ($name, $id) => ['name' => $name, 'earning' => round((float) ($sums[$id] ?? 0), 2)])
            ->filter(fn ($row) => $row['earning'] > 0)->sortByDesc('earning')->values();
    }

    /**
     * Trips and bookings per Rental / Service provider, keyed by store id, for the My Stores list.
     * Orders are not in here: the list reads those from the `orders` count it already loads.
     */
    public function providerSaleCounts(array $storeIds): array
    {
        $counts = [];
        foreach ($this->sales($storeIds)->except('order') as [$query]) {
            foreach ($query->toBase()->selectRaw('provider_id, COUNT(*) as total')->groupBy('provider_id')->pluck('total', 'provider_id') as $id => $total) {
                $counts[$id] = ($counts[$id] ?? 0) + (int) $total;
            }
        }

        return $counts;
    }

    /**
     * A Rental or Service provider's details-page figures, as the overview counts them: every trip
     * or booking, the ones still running, the completed ones, and the earning (`store_amount`).
     *
     * @return array{total: int, ongoing: int, delivered: int, earning: float}
     */
    public function providerCardCounts(Store $store): array
    {
        $kind = $store->module_type;
        $section = $this->statusSections([$store->id], 'overall')[$kind] ?? ['total' => 0, 'statuses' => []];
        $earning = 0.0;
        foreach ($this->earnings([$store->id]) as [$query, $table]) {
            $earning += (float) $query->toBase()->sum("{$table}.store_amount");
        }

        return [
            'total' => $section['total'],
            'ongoing' => array_sum(array_intersect_key($section['statuses'], array_flip(self::PROVIDER_RUNNING[$kind] ?? []))),
            'delivered' => $section['statuses']['completed'] ?? 0,
            'earning' => round($earning, 2),
        ];
    }

    /**
     * The dashboard's two rails. Ten each: the design has no "View all" link, and the Business
     * level has no all-items page to send one to, so the rail is the whole list.
     *
     * A vendor's stores sell different things -- items, services, rental vehicles -- and each lives
     * in its own table, so the rails take the best of each kind and rank them together. Every row
     * carries `type` (item / service / vehicle) because their ids overlap.
     *
     * @return array{top_selling: Collection, top_rated: Collection}
     */
    public function topItems(Vendor $vendor, int $limit = 10): array
    {
        // Pharmacies are left out: a pharmacy sells the admin's medicines through its own listings,
        // so its rows in `items` are not its sales. The dashboard says so above the two rails.
        $storeIds = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)
            ->whereDoesntHave('module', fn ($q) => $q->where('module_type', 'pharmacy'))->orderBy('id')->pluck('id')->all();

        $pharmacyIds = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)
            ->whereHas('module', fn ($q) => $q->where('module_type', 'pharmacy'))->orderBy('id')->pluck('id');

        $pharmacySales = $pharmacyIds->flatMap(fn ($storeId) => app(PharmacyStoreItemService::class)->dashboardHighlights($storeId, $limit)['top_sell']
            ->map(fn ($item) => (object) [
                'id' => $item->id,
                'type' => 'item',
                'name' => $item->name,
                'image_full_url' => $item->image_full_url,
                'order_count' => (int) $item->order_count,
                'avg_rating' => 0.0,
                'rating_count' => 0,
                'store_id' => $storeId,
                'store' => (object) ['id' => $storeId, 'name' => $item->store?->name],
            ]));

        return [
            'top_selling' => $this->rail($storeIds, 'sales', $limit)->concat($pharmacySales)->sortByDesc('order_count')->take($limit)->values(),
            'top_rated' => $this->rail($storeIds, 'rating', $limit),
        ];
    }

    /** @return Collection<int, object> rows shaped like an item: id, type, name, image_full_url, order_count, avg_rating, rating_count, store */
    /**
     * Where a rail card opens: the store the item, service or vehicle belongs to, and its page in
     * that store. Null for an unknown kind, an addon that is off, or a row that is gone.
     *
     * @return array{store_id: int, route: string, parameters: array}|null
     */
    public function railTarget(string $type, int $id, ?int $storeId = null): ?array
    {
        [$model, $ownerColumn, $route, $addon] = match ($type) {
            'item' => [Item::class, 'store_id', 'vendor.item.view', null],
            'order' => [Order::class, 'store_id', 'vendor.order.details', null],
            'service' => [\Modules\Service\Entities\Service::class, 'store_id', 'vendor.service.details.index', 'Service'],
            'vehicle' => [\Modules\Rental\Entities\Vehicle::class, 'provider_id', 'vendor.vehicle.details', 'Rental'],
            default => [null, null, null, null],
        };

        if ($model === null || ($addon !== null && ! addon_published_status($addon))) {
            return null;
        }

        $ownerId = $model::withoutGlobalScopes()->whereKey($id)->value($ownerColumn);
        $ownerId ??= $type === 'item' && $storeId && PharmacyStoreItem::where(['store_id' => $storeId, 'item_id' => $id])->exists() ? $storeId : null;

        return $ownerId ? ['store_id' => (int) $ownerId, 'route' => $route, 'parameters' => [$id]] : null;
    }

    private function rail(array $storeIds, string $by, int $limit): Collection
    {
        // [model, owner column, sales column, rating-count column, image accessor, addon that owns the table]
        $sources = [
            'item' => [Item::class, 'store_id', 'order_count', 'rating_count', 'image_full_url', null],
            'service' => [\Modules\Service\Entities\Service::class, 'store_id', 'order_count', 'rating_count', 'thumbnail_full_url', 'Service'],
            'vehicle' => [\Modules\Rental\Entities\Vehicle::class, 'provider_id', 'total_trip', 'total_reviews', 'thumbnail_full_url', 'Rental'],
        ];

        $rows = collect();

        foreach ($sources as $type => [$model, $ownerColumn, $salesColumn, $ratingCountColumn, $image, $addon]) {
            if (! $storeIds || ($addon !== null && ! addon_published_status($addon))) {
                continue;
            }

            $column = $by === 'sales' ? $salesColumn : 'avg_rating';

            $model::withoutGlobalScopes()->with(['translations', 'storage'])
                ->whereIn($ownerColumn, $storeIds)->where($column, '>', 0)
                ->orderByDesc($column)->take($limit)->get()
                ->each(fn ($row) => $rows->push((object) [
                    'id' => $row->id,
                    'type' => $type,
                    'name' => $row->name,
                    'image_full_url' => $row->{$image},
                    'order_count' => (int) $row->{$salesColumn},
                    'avg_rating' => (float) $row->avg_rating,
                    'rating_count' => (int) $row->{$ratingCountColumn},
                    'store_id' => $row->{$ownerColumn},
                ]));
        }

        $top = $rows->sortByDesc($by === 'sales' ? 'order_count' : 'avg_rating')->take($limit)->values();

        // The store's name is a translated accessor, so hydrate with translations (one query for all
        // of them) instead of plucking.
        $stores = Store::withoutGlobalScopes()->with('translations')->whereIn('id', $top->pluck('store_id')->unique())
            ->get(['id', 'name'])->keyBy('id');

        return $top->each(fn ($row) => $row->store = (object) ['id' => $row->store_id, 'name' => $stores[$row->store_id]?->name]);
    }

    /**
     * The vendor's sales among these stores, one query per kind: [kind => [query, status column]].
     * Each query is unexecuted and filtered to the stores only, so the caller adds its own.
     */
    /**
     * One section per kind of sale the stores take (orders; rental trips; service bookings), each
     * with its total, a count per status that adds up to it, and how many are scheduled (already
     * inside those counts).
     *
     * @return array<string, array{total: int, scheduled: int, statuses: array<string, int>}>
     */
    private function statusSections(array $storeIds, string $period): array
    {
        $types = Store::withoutGlobalScopes()->whereIn('stores.id', $storeIds)
            ->join('modules', 'modules.id', '=', 'stores.module_id')->distinct()->pluck('modules.module_type');
        $kinds = array_filter($this->kinds($types));

        $sections = [];

        foreach ($this->sales($storeIds)->only(array_keys($kinds)) as $kind => [$query, $column]) {
            // A pending order still waiting for its offline / digital payment, or a trip still
            // waiting for its deposit, is its own tile, so the plain pending tile leaves it out.
            $waiting = match ($kind) {
                'order' => "{$column} = 'pending' AND payment_method IN ('digital_payment', 'offline_payment')",
                'rental' => 'awaiting_deposit = 1',
                default => '0',
            };

            $select = $this->inPeriod($query, $period)->toBase()
                ->selectRaw('COUNT(*) as total')->selectRaw('COALESCE(SUM(scheduled = 1), 0) as scheduled');

            foreach (self::SECTION_STATUSES[$kind] as $status) {
                in_array($status, ['awaiting_payment', 'awaiting_deposit'], true)
                    ? $select->selectRaw("COALESCE(SUM({$waiting}), 0) as {$status}")
                    : $select->selectRaw("COALESCE(SUM({$column} = ? AND NOT ({$waiting})), 0) as {$status}", [$status]);
            }

            $row = array_map('intval', (array) $select->first());
            $statuses = array_intersect_key($row, array_flip(self::SECTION_STATUSES[$kind]));
            $other = $row['total'] - array_sum($statuses);

            $sections[$kind] = [
                'total' => $row['total'],
                'scheduled' => $row['scheduled'],
                'statuses' => $statuses + ($other > 0 ? ['other' => $other] : []),
            ];
        }

        return $sections;
    }

    /**
     * The sections as the dashboard and the app draw them: a list in display order, each with its
     * key, label, total and scheduled count, and its statuses as a list of key, label, count, share
     * of the section (%), tone (colour name) and icon (the panel's icon font).
     *
     * @return list<array{key: string, label: string, total: int, scheduled: int, statuses: list<array>}>
     */
    public function presentSections(array $sections): array
    {
        $tiles = $this->statusTiles();

        return collect($sections)->map(fn (array $section, string $kind) => [
            'key' => $kind,
            'label' => $tiles[$kind]['label'],
            'total' => $section['total'],
            'scheduled' => $section['scheduled'],
            'statuses' => collect($section['statuses'])->map(fn (int $count, string $status) => ['key' => $status] + $tiles[$kind]['tiles'][$status] + [
                'count' => $count,
                'share' => $section['total'] > 0 ? (int) round($count / $section['total'] * 100) : 0,
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * Each section's title and each status tile's label, icon and tone, in the order
     * BusinessOverviewService::SECTION_STATUSES lists them. Labels are literal for translate().
     */
    private function statusTiles(): array
    {
        $tile = fn (string $label, string $icon, string $tone) => compact('label', 'icon', 'tone');
        $other = $tile(translate('Other'), 'tio-help-outlined', 'slate');

        return [
            'order' => ['label' => translate('Orders'), 'tiles' => [
                'pending' => $tile(translate('messages.Pending'), 'tio-time', 'amber'),
                'awaiting_payment' => $tile(translate('Awaiting payment'), 'tio-wallet-outlined', 'amber'),
                'accepted' => $tile(translate('messages.Accepted'), 'tio-checkmark-circle-outlined', 'slate'),
                'confirmed' => $tile(translate('messages.Confirmed'), 'tio-checkmark-square-outlined', 'blue'),
                'processing' => $tile(translate('messages.Processing'), 'tio-hourglass', 'violet'),
                'handover' => $tile(translate('messages.Ready for delivery'), 'tio-shopping-basket-outlined', 'orange'),
                'picked_up' => $tile(translate('messages.On the way'), 'tio-bike', 'teal'),
                'delivered' => $tile(translate('messages.Delivered'), 'tio-done', 'green'),
                'refund_requested' => $tile(translate('messages.Refund requested'), 'tio-replay', 'orange'),
                'refund_request_canceled' => $tile(translate('Refund rejected'), 'tio-blocked', 'slate'),
                'refunded' => $tile(translate('messages.Refunded'), 'tio-restore', 'slate'),
                'canceled' => $tile(translate('messages.Canceled'), 'tio-clear-circle-outlined', 'red'),
                'failed' => $tile(translate('messages.Failed'), 'tio-error-outlined', 'red'),
                'other' => $other,
            ]],
            'rental' => ['label' => translate('Rental trips'), 'tiles' => [
                'pending' => $tile(translate('messages.Pending'), 'tio-time', 'amber'),
                'awaiting_deposit' => $tile(translate('Awaiting deposit'), 'tio-wallet-outlined', 'amber'),
                'confirmed' => $tile(translate('messages.Confirmed'), 'tio-checkmark-square-outlined', 'blue'),
                'ongoing' => $tile(translate('messages.Ongoing'), 'tio-car', 'violet'),
                'completed' => $tile(translate('messages.Completed'), 'tio-done', 'green'),
                'canceled' => $tile(translate('messages.Canceled'), 'tio-clear-circle-outlined', 'red'),
                'payment_failed' => $tile(translate('Payment failed'), 'tio-error-outlined', 'red'),
                'other' => $other,
            ]],
            'service' => ['label' => translate('Service bookings'), 'tiles' => [
                'pending' => $tile(translate('messages.Pending'), 'tio-time', 'amber'),
                'accepted' => $tile(translate('messages.Accepted'), 'tio-checkmark-circle-outlined', 'slate'),
                'confirmed' => $tile(translate('messages.Confirmed'), 'tio-checkmark-square-outlined', 'blue'),
                'ongoing' => $tile(translate('messages.Ongoing'), 'tio-sync', 'violet'),
                'on_hold' => $tile(translate('On hold'), 'tio-pause-circle-outlined', 'orange'),
                'completed' => $tile(translate('messages.Completed'), 'tio-done', 'green'),
                'canceled' => $tile(translate('messages.Canceled'), 'tio-clear-circle-outlined', 'red'),
                'other' => $other,
            ]],
        ];
    }

    /**
     * The earlier grouped figures, across every section, for the app versions that read them.
     * pending + ongoing + delivered + canceled + refunded = orders; scheduled is inside them.
     */
    private function groupedStatuses(array $sections): array
    {
        $sum = fn (array $statuses) => collect($sections)->sum(fn ($section) => array_sum(array_intersect_key($section['statuses'], array_flip($statuses))));

        $grouped = [
            'pending' => $sum(['pending', 'awaiting_payment', 'awaiting_deposit']),
            'delivered' => $sum(['delivered', 'refund_request_canceled', 'completed']),
            'canceled' => $sum(['canceled', 'failed', 'payment_failed']),
            'refunded' => $sum(['refund_requested', 'refunded']),
        ];

        return $grouped + [
            'ongoing' => array_sum(array_column($sections, 'total')) - array_sum($grouped),
            'scheduled' => array_sum(array_column($sections, 'scheduled')),
        ];
    }

    private function sales(array $storeIds): Collection
    {
        $sales = ['order' => [Order::withoutGlobalScopes()->withoutRepeatContainer()->whereIn('store_id', $storeIds), 'order_status']];

        if (addon_published_status('Rental')) {
            // A trip still waiting for its deposit is counted too, as its own status.
            $sales['rental'] = [Trips::withoutGlobalScope(Trips::PLACED_SCOPE)->whereIn('provider_id', $storeIds), 'trip_status'];
        }

        if (addon_published_status('Service')) {
            $sales['service'] = [ServiceBooking::withoutGlobalScopes()->withoutRepeatContainer()->whereIn('provider_id', $storeIds), 'booking_status'];
        }

        return collect($sales);
    }

    /**
     * The transactions earning is read from: [query, table, commission SQL, owner column] per kind,
     * refunds left out. The orders join only feeds the order's commission rate, so it is a LEFT
     * join (a transaction whose order row is gone still counts toward earning).
     */
    private function earnings(array $storeIds): array
    {
        $earnings = [[
            OrderTransaction::NotRefunded()->leftJoin('orders as o', 'o.id', '=', 'order_transactions.order_id')
                ->whereIn('order_transactions.store_id', $storeIds),
            'order_transactions',
            app(OrderTransactionService::class)->adminItemCommissionSql('order_transactions', 'o'),
            'store_id',
        ]];

        if (addon_published_status('Rental')) {
            $earnings[] = [TripTransaction::withoutGlobalScopes()->whereIn('trip_transactions.provider_id', $storeIds), 'trip_transactions', 'trip_transactions.admin_commission', 'provider_id'];
        }

        if (addon_published_status('Service')) {
            $earnings[] = [BookingTransaction::withoutGlobalScopes()->whereIn('booking_transactions.provider_id', $storeIds), 'booking_transactions', 'booking_transactions.admin_commission', 'provider_id'];
        }

        return $earnings;
    }

    /** Items, services and rental vehicles: everything the vendor's stores offer. */
    private function catalogueCount(array $storeIds): int
    {
        if (! $storeIds) {
            return 0;
        }

        return Item::withoutGlobalScopes()->whereIn('store_id', $storeIds)->count()
            + (addon_published_status('Service') ? Service::withoutGlobalScopes()->whereIn('store_id', $storeIds)->count() : 0)
            + (addon_published_status('Rental') ? Vehicle::withoutGlobalScopes()->whereIn('provider_id', $storeIds)->count() : 0);
    }

    private function inPeriod($query, string $period)
    {
        // Qualified: earningChart() joins `orders`, which has its own created_at.
        $created = $query->qualifyColumn('created_at');

        return match ($period) {
            'today' => $query->whereDate($created, now()->toDateString()),
            'this_week' => $query->whereBetween($created, [now()->startOfWeek(), now()->endOfWeek()]),
            'this_month' => $query->whereYear($created, now()->year)->whereMonth($created, now()->month),
            'this_year' => $query->whereYear($created, now()->year),
            default => $query,
        };
    }
}
