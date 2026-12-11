<?php

namespace App\Services\Admin;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use Illuminate\Support\Facades\DB;
use App\Models\Newsletter;
use App\Models\Order;
use App\Models\Store;
use Modules\Builder\Entities\TenantDomainConfig;
use App\Models\User;
use App\Services\BaseService;
use Modules\Rental\Entities\Trips;
use Illuminate\Support\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * The admin's customer screens (doc section 66).
 *
 * One service for this screen family rather than three, because its queries span `User`, `Order`
 * and the Rental module's `Trips` — and reaching into `Modules/Rental` to add a method there is
 * outside this refactor's remit (AGENTS.md keeps module work inside the module).
 *
 * **What is shared here is only what was proved identical.** The list and the export spell their
 * filters differently — 61 lines against 136, and even their opening differs
 * (`User::withStorage()->when(...)` against `User::when(...)`) — so each keeps its own query. An
 * earlier attempt to merge them rested on a diff taken with the wrong boundaries; see §66.3. The
 * two things that *were* checked line for line are the storefront context and the limited
 * paginator, and those are the only two that moved.
 */
class CustomerPanelService extends BaseService
{
    /**
     * The storefront tab the screen is on, and which storefronts it may filter by.
     *
     * Checked against `search()`'s copy: these four values are spelled identically in both. What
     * differs there -- how each builds its store lookup -- stays with its caller, because the list
     * needs an ordered id+name collection for a dropdown and the search needs a bare map.
     *
     * @return array{builder_published: bool, tab: string, published_store_ids: Collection, storefront_id: mixed}
     */
    public function storefrontContext(?string $tab, mixed $storefrontId): array
    {
        $builderPublished = (bool) addon_published_status('Builder');
        $tab = $tab === 'storefront' && $builderPublished ? 'storefront' : 'main';

        $publishedStoreIds = $builderPublished
            ? TenantDomainConfig::where('website_visibility', true)->pluck('sub_tenant_id')->unique()->values()
            : collect();

        if ($storefrontId !== null && ! $publishedStoreIds->contains((int) $storefrontId)) {
            $storefrontId = null;
        }

        return [
            'builder_published' => $builderPublished,
            'tab' => $tab,
            'published_store_ids' => $publishedStoreIds,
            'storefront_id' => $storefrontId,
        ];
    }

    /** The ordered id+name list the filter dropdown renders. */
    public function storefrontsForFilter(Collection $publishedStoreIds): Collection
    {
        return $publishedStoreIds->isEmpty()
            ? collect()
            : Store::whereIn('id', $publishedStoreIds)->select('id', 'name')->orderBy('name')->get();
    }

    /** The bare id => name map the search partial reads. */
    public function storefrontLookup(Collection $publishedStoreIds): array
    {
        return $publishedStoreIds->isEmpty()
            ? []
            : Store::whereIn('id', $publishedStoreIds)->toBase()->pluck('name', 'id')->all();
    }

    /**
     * A page of an already-filtered query, honouring the screen's `show_limit`.
     *
     * The caller's own 14-line copy of this appeared twice -- in the customer list and in the
     * subscriber list -- identical line for line, which is why it moved. With a limit set it takes
     * that many rows and pages them in memory; without one it pages in the database. Both shapes
     * are preserved, including that the in-memory one reports the *limited* count as the total.
     */
    public function limitedPaginator(mixed $query, mixed $showLimit, mixed $page): LengthAwarePaginator
    {
        if (! (isset($showLimit) && $showLimit > 0)) {
            return $query->paginate(config('default_pagination'));
        }

        $rows = $query->take($showLimit)->get();
        $perPage = config('default_pagination');
        $page = $page ?? 1;

        return new LengthAwarePaginator(
            $rows->slice(($page - 1) * $perPage, $perPage),
            $rows->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );
    }

    /** The ajax customer search: fifty busiest matches on the current tab. */
    public function search(array $key, string $tab, mixed $storefrontId): Collection
    {
        return User::where(function ($q) use ($key) {
            foreach ($key as $value) {
                $q->orWhere('f_name', 'like', "%{$value}%")
                    ->orWhere('l_name', 'like', "%{$value}%")
                    ->orWhere('email', 'like', "%{$value}%")
                    ->orWhere('phone', 'like', "%{$value}%");
            }
        })
            ->when($tab === 'main', fn ($query) => $query->where('tenant_id', 0)->where('sub_tenant_id', 0))
            ->when($tab === 'storefront', fn ($query) => $query->where('sub_tenant_id', '>', 0))
            ->when($tab === 'storefront' && $storefrontId, fn ($query) => $query->where('sub_tenant_id', (int) $storefrontId))
            ->orderBy('order_count', 'desc')->limit(50)->get();
    }

    /** The customer the detail screens show, with what those screens read. */
    public function findForScreen(mixed $id): ?User
    {
        return User::withStorage()->with('addresses')->find($id);
    }

    public function findPlain(mixed $id): ?User
    {
        return User::find($id);
    }

    /** Blocking a customer also revokes their tokens; activating does not grant any. */
    public function setStatus(User $customer, int $status): void
    {
        $customer->status = $status;
        $customer->save();

        if ($status === 0) {
            $customer->tokens()->delete();
        }
    }

    /** @return array{total: mixed, orders: LengthAwarePaginator} */
    public function ordersForScreen(mixed $id, ?string $search): array
    {
        $scoped = fn () => Order::latest()->where(['user_id' => $id])
            ->when(isset($search), fn ($query) => $query->where('id', 'like', "%{$search}%"))
            ->Notpos();

        return [
            'total' => $scoped()->selectRaw('sum(order_amount) as total_order_amount')->get(),
            'orders' => Order::with('store')->withCount('details')->latest()->where(['user_id' => $id])
                ->when(isset($search), fn ($query) => $query->where('id', 'like', "%{$search}%"))
                ->Notpos()->paginate(config('default_pagination')),
        ];
    }

    /**
     * The orders a customer's export carries.
     *
     * `store` and `details` are what `file-exports/customer-order.blade.php` reads off each row.
     * Only `orderProDiscount` used to be eager-loaded, so the view's first `$order->store` hit the
     * lazy-load guard and every export answered 500 (D-20).
     */
    public function ordersForExport(mixed $id): mixed
    {
        return Order::with(['orderProDiscount', 'store', 'details'])
            ->latest()->where(['user_id' => $id])->Notpos()->get();
    }

    /** The customers behind a page of newsletter subscribers, keyed by lowercased email. */
    public function linkedCustomers(mixed $subscribers): Collection
    {
        $emails = $subscribers->pluck('email')->filter()->unique()->values();

        if ($emails->isEmpty()) {
            return collect();
        }

        return User::whereIn('email', $emails)
            ->select(['id', 'f_name', 'l_name', 'email', 'phone', 'image', 'status', 'order_count', 'pro_status', 'created_at'])
            ->with('storage')
            ->get()
            ->keyBy(fn ($user) => strtolower($user->email));
    }
    /**
     * The 57 lines of filters the customer list and its export share.
     *
     * Diffed line for line before being shared, with the boundaries checked: the two blocks differ
     * in **exactly two lines** -- the list starts from `User::withStorage()` and adds a
     * `withMax('orders as last_order_at')`. Both are the caller's, so the list passes its own
     * starting query and `$withOrderMax = true`. Section 66.3 records the earlier attempt at this,
     * which rested on a diff taken with the wrong boundaries and would have merged two blocks I had
     * not actually compared.
     *
     * `$withOrderMax` is applied where the original had it, mid-chain, rather than appended.
     */
    private function applyCustomerFilters(mixed $query, array $f, bool $withOrderMax): mixed
    {
        $key = $f['key'];
        $tab = $f['tab'];
        $storefront_id = $f['storefront_id'];
        $zone_id = $f['zone_id'];
        $filter = $f['filter'];
        $order_wise = $f['order_wise'];
        $order_date_start = $f['order_date_start'];
        $order_date_end = $f['order_date_end'];
        $join_date_start = $f['join_date_start'];
        $join_date_end = $f['join_date_end'];
        // The raw values, because the two date filters test `isset()` on them rather than on the
        // parsed ones. They were `isset($request->…)` in the controller, and `$request` does not
        // exist here -- `isset()` on an undefined variable is false *silently*, so both filters
        // stopped applying and the list quietly returned more rows (doc section 66).

        return $query->when(count($key) > 0, function ($query) use ($key) {
            $query->where(function ($query) use ($key) {
                foreach ($key as $value) {
                    $query->orWhere('f_name', 'like', "%{$value}%")
                        ->orWhere('l_name', 'like', "%{$value}%")
                        ->orWhere('email', 'like', "%{$value}%")
                        ->orWhere('phone', 'like', "%{$value}%");
                }
            });
        })->withcount('orders')
        ->withSum('orders as total_order_amount', 'order_amount')
        ->when($withOrderMax, fn ($query) => $query->withMax('orders as last_order_at', 'created_at'))
        ->when($tab === 'main', function ($query) {
            $query->where('tenant_id', 0)->where('sub_tenant_id', 0);
        })
        ->when($tab === 'storefront', function ($query) {
            $query->where('sub_tenant_id', '>', 0);
        })
        ->when($tab === 'storefront' && $storefront_id, function ($query) use ($storefront_id) {
            $query->where('sub_tenant_id', (int) $storefront_id);
        })
        ->when(isset($f['join_date']) , function ($query) use($join_date_start, $join_date_end) {
            $query->WhereBetween('created_at', [$join_date_start, $join_date_end]);
        })
        ->when(isset($f['order_date']) , function ($query) use($order_date_start, $order_date_end) {
            $query->wherehas('orders',function ($query) use($order_date_start, $order_date_end){
                $query->WhereBetween('created_at', [$order_date_start, $order_date_end]);
            });
        })
        ->when(isset($zone_id) && is_numeric($zone_id) , function ($query) use($zone_id){
            $query->where('zone_id' ,$zone_id);
        })
        ->when(isset($filter) && $filter == 'active' , function ($query) {
            $query->where('status' ,1);
        })
        ->when(isset($filter) && $filter == 'blocked' , function ($query) {
            $query->where('status' ,0);
        })
        ->when(isset($filter) && $filter == 'new' , function ($query) {
            $query->whereDate('created_at', '>=', now()->subDays(30)->format('Y-m-d'));
        })
        ->when(isset($order_wise) && $order_wise == 'top' , function ($query) {
            $query->orderBy('orders_count', 'desc');
        })
        ->when(isset($order_wise) && $order_wise == 'least' , function ($query) {
            $query->orderBy('orders_count', 'asc');
        })
        ->when(isset($order_wise) && $order_wise == 'latest' , function ($query) {
            $query->latest();
        })
        ->when(isset($order_wise) && $order_wise == 'oldest' , function ($query) {
            $query->oldest();
        })
        ->when(isset($order_wise) && $order_wise == 'order_amount', function ($query) {
            $query->orderByDesc('total_order_amount');
        })
        ->when(!$order_wise, function ($query) {
            $query->orderByDesc('users.id');
        });
    }

    /** The customer list: the shared filters, this screen's eager loads, and its paging. */
    public function customerList(array $filters, mixed $showLimit, mixed $page): LengthAwarePaginator
    {
        $query = $this->applyCustomerFilters(User::withStorage(), $filters, withOrderMax: true);

        return $this->limitedPaginator($query, $showLimit, $page);
    }

    /**
     * The same rows for the file: no paging and no order-date maximum.
     *
     * `addresses` is eager-loaded because `file-exports/customer-list.blade.php` reads
     * `$customer->addresses`, and the original query loaded nothing at all -- so asking for the
     * file with `type=csv` or `type=excel` was always a 500 against this project's lazy-load guard
     * (D-21). Only a request with no `type` escaped it, by downloading nothing.
     */
    public function customerExport(array $filters, mixed $showLimit): mixed
    {
        $query = $this->applyCustomerFilters(User::with('addresses'), $filters, withOrderMax: false);

        return isset($showLimit) && $showLimit > 0 ? $query->take($showLimit)->get() : $query->get();
    }

    /** Newsletter subscribers, filtered by email and sign-up date. */
    private function subscriberQuery(array $key, mixed $joinDate, mixed $joinDateStart, mixed $joinDateEnd): mixed
    {
        return Newsletter::when($key ? implode(' ', $key) : null, function($query) use($key) {
            $query->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('newsletters.email', 'like', "%". $value."%");
                }
            });
        })
        ->when(isset($joinDate) , function ($query) use($joinDateStart, $joinDateEnd) {
            $query->WhereBetween('newsletters.created_at', [$joinDateStart, $joinDateEnd]);
        });
    }

    /**
     * The four counts above the subscriber list.
     *
     * `registered` joins `users` on the email, so a subscriber who later signed up is counted
     * there and `guest` is whatever is left -- clamped at zero, because the join can return more
     * rows than the subscriber count if two users share an email.
     */
    public function subscriberStats(array $key, mixed $joinDate, mixed $joinDateStart, mixed $joinDateEnd): array
    {
        $base = fn () => $this->subscriberQuery($key, $joinDate, $joinDateStart, $joinDateEnd);

        $stats = [
            'total' => $base()->count(),
            'registered' => $base()->join('users', 'users.email', '=', 'newsletters.email')
                ->distinct()->count('newsletters.id'),
            'this_month' => $base()->where('newsletters.created_at', '>=', now()->startOfMonth())->count(),
        ];
        $stats['guest'] = max($stats['total'] - $stats['registered'], 0);

        return $stats;
    }

    public function subscriberList(array $key, mixed $joinDate, mixed $joinDateStart, mixed $joinDateEnd, ?string $filter, mixed $showLimit, mixed $page): LengthAwarePaginator
    {
        $query = $this->subscriberQuery($key, $joinDate, $joinDateStart, $joinDateEnd);
        $query = $filter === 'oldest' ? $query->oldest() : $query->latest();

        return $this->limitedPaginator($query, $showLimit, $page);
    }

    public function subscriberExport(array $key, mixed $joinDate, mixed $joinDateStart, mixed $joinDateEnd, ?string $filter, mixed $showLimit): mixed
    {
        $query = $this->subscriberQuery($key, $joinDate, $joinDateStart, $joinDateEnd);
        $query = $filter === 'oldest' ? $query->oldest() : $query->latest();

        return isset($showLimit) && $showLimit > 0 ? $query->take($showLimit)->get() : $query->get();
    }

    /**
     * The customer picker's options: eight matches as `Name (phone)`.
     *
     * `makeHidden('image_full_url')` matters -- the accessor would be appended to every row and
     * each one costs a storage lookup for a label that never shows the image.
     */
    public function pickerOptions(array $key, bool $withAll): mixed
    {
        $data = User::query()
            ->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('f_name', 'like', "%{$value}%")
                        ->orWhere('l_name', 'like', "%{$value}%")
                        ->orWhere('phone', 'like', "%{$value}%");
                }
            })
            ->limit(8)
            ->get([DB::raw('id, CONCAT(f_name, " ", l_name, " (", phone ,")") as text')])
            ->makeHidden('image_full_url');

        if ($withAll) {
            $data[] = (object) ['id' => 'all', 'text' => translate('All customers')];
        }

        return $data;
    }

    /** The wallet, loyalty and referral settings this screen edits, as key => value. */
    public function settingsValues(): array
    {
        $rows = BusinessSetting::where('key', 'like', 'wallet_%')
            ->orWhere('key', 'like', 'loyalty_%')
            ->orWhere('key', 'like', 'ref_earning_%')
            ->orWhere('key', 'like', 'ref_earning_%')
            ->get();

        return array_column($rows->toArray(), 'value', 'key');
    }

    /** Each key is written as sent, or 0 when the form left its checkbox off. */
    public function saveSettings(array $keys, mixed $request): void
    {
        foreach ($keys as $key) {
            Helpers::businessUpdateOrInsert(['key' => $key], ['value' => $request->$key ?? 0]);
        }
    }

    // ---------------------------------------------------------------------------------------
    // The Rental module's trips, read from here rather than from a method added inside
    // `Modules/Rental`: AGENTS.md keeps module work inside the module, and these four queries
    // belong to the admin customer screens, not to Rental's own surfaces.
    // ---------------------------------------------------------------------------------------

    /** Null when the Rental addon is not published — the view then hides the card. */
    public function rentalTripCount(mixed $userId): ?int
    {
        return addon_published_status('Rental') ? Trips::where('user_id', $userId)->count() : null;
    }

    /** Completed trips only: cancelled or unpaid trips earned nothing. */
    public function tripTotalsForScreen(mixed $userId, ?string $search): mixed
    {
        return Trips::selectRaw('sum(trip_amount) as total_trip_amount, count(*) as completed_trip_count')
            ->where(['user_id' => $userId])->completed()
            ->when(isset($search), fn ($query) => $query->where('id', 'like', "%{$search}%"))
            ->get();
    }

    public function tripsForScreen(mixed $userId, ?string $search): LengthAwarePaginator
    {
        return Trips::with('provider')->withCount('trip_details')->latest()->where(['user_id' => $userId])
            ->when(isset($search), fn ($query) => $query->where('id', 'like', "%{$search}%"))
            ->paginate(config('default_pagination'));
    }

    public function tripsForExport(mixed $userId, array $key, ?string $search): mixed
    {
        return Trips::latest()->where(['user_id' => $userId])
            ->when($search, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->get();
    }
}
