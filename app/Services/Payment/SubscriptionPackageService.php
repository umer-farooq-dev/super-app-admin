<?php

namespace App\Services\Payment;

use App\CentralLogics\Helpers;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Models\SubscriptionPackage;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use App\Services\System\ModuleService;

class SubscriptionPackageService extends BaseService
{
    public function typeFor($store): string
    {
        if ($store?->module_type == 'rental' && addon_published_status('Rental')) {
            return 'rental';
        }
        if ($store?->module_type == 'service' && addon_published_status('Service')) {
            return 'service';
        }

        return 'all';
    }

    /** One active package, or a 404 — what the plan drawer opens. */
    public function findActiveOrFail(mixed $id): mixed
    {
        return SubscriptionPackage::where('status', 1)->where('id', $id)->firstOrFail();
    }

    public function findWithTranslations(mixed $id): mixed
    {
        return SubscriptionPackage::withoutGlobalScope('translate')->with('translations')->find($id);
    }

    /**
     * Every package a given store may choose, newest first.
     *
     * `getList()` below paginates and resolves the module type from a module id, which is what the
     * API needs; the panel's plan picker shows them all at once for the store it already has.
     */
    public function getActiveForStore(mixed $store): Collection
    {
        return SubscriptionPackage::where('status', 1)
            ->where('module_type', $this->typeFor($store))
            ->latest()
            ->get();
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return SubscriptionPackage::where('status', 1)
            ->where('module_type', $this->typeFor(app(ModuleService::class)->find($filters['module_id'] ?? null)))
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }


    // ================================================================= the admin panel
    //
    // The package screens of `Admin\Subscription\SubscriptionController` (doc section 73).

    /**
     * Which packages the chosen module tab shows.
     *
     * **Not** the `moduleFilter` the subscriber list builds. That one maps to `order` / `rental` /
     * `service` and is matched against the *store's* module, so "order" means every module that is
     * not rental or service. This one maps to `all` / `rental` / `service` and is matched against
     * `subscription_packages.module_type`, where `all` is a literal stored value. Two different
     * vocabularies over the same query string, and merging them would silently change both lists.
     *
     * A module whose addon is not published falls back to `all`.
     */
    public function adminModuleType(Request $request): string
    {
        $module = $request->module;

        if ($module == 1 || $module === 'rental') {
            return addon_published_status('Rental') ? 'rental' : 'all';
        }

        if ($module === 'service') {
            return addon_published_status('Service') ? 'service' : 'all';
        }

        return 'all';
    }

    /**
     * The package cards, with how many stores are on each right now.
     *
     * **Not** `getList()`: that one is the store-facing list of packages a store may buy.
     */
    public function adminList(?string $search, string $moduleType): LengthAwarePaginator
    {
        return $this->adminQuery($search, $moduleType)->latest()->paginate(config('default_pagination'));
    }

    public function adminExportRows(?string $search, string $moduleType)
    {
        return $this->adminQuery($search, $moduleType)->latest()->get();
    }

    /**
     * The search guard is `$search` itself, not the exploded words: `'0'` is falsy in PHP, so
     * searching for a literal zero has always skipped the filter and listed everything. Preserved
     * -- changing it would quietly change what three screens return.
     */
    private function adminQuery(?string $search, string $moduleType)
    {
        $key = explode(' ', $search ?? '');

        return SubscriptionPackage::withcount('currentSubscribers')
            ->where('module_type', $moduleType)
            ->when($search, function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('package_name', 'like', "%{$value}%");
                    }
                });
            });
    }

    /**
     * What each package has sold, for the figure beside its card.
     *
     * Trials are excluded -- they are transactions with a zero paid amount. The window comes from
     * the `statistics` chip; anything unrecognised means all time.
     */
    public function adminSellCounts(string $moduleType, ?string $filter)
    {
        return SubscriptionPackage::where('module_type', $moduleType)
            ->withSum([
                'transactions' => function ($query) use ($filter) {
                    $query->where('is_trial', 0)
                        ->when(isset($filter) && $filter == 'this_year', function ($query) {
                            return $query->whereYear('created_at', now()->format('Y'));
                        })
                        ->when(isset($filter) && $filter == 'this_month', function ($query) {
                            return $query->whereMonth('created_at', now()->format('m'))->whereYear('created_at', now()->format('Y'));
                        })
                        ->when(isset($filter) && $filter == 'this_week', function ($query) {
                            return $query->whereBetween('created_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]);
                        });
                },
            ], 'paid_amount')->get();
    }

    /**
     * The active packages a given store or package could be switched to -- the ones of its own
     * module type.
     */
    public function adminActiveForType(mixed $subject, bool $latest = false)
    {
        return SubscriptionPackage::where('status', 1)
            ->where('module_type', $this->typeFor($subject))
            ->when($latest, fn ($q) => $q->latest())
            ->get();
    }

    public function adminFindActiveOrFail(mixed $id): SubscriptionPackage
    {
        return SubscriptionPackage::where('status', 1)->where('id', $id)->firstOrFail();
    }

    public function adminFindWithTranslations(mixed $id): ?SubscriptionPackage
    {
        return SubscriptionPackage::withoutGlobalScope('translate')->with('translations')->find($id);
    }

    public function adminFindName(mixed $id): mixed
    {
        return SubscriptionPackage::where('id', $id)->first()?->package_name;
    }

    /**
     * The rules and messages the create and update forms share.
     *
     * The only difference is the unique rule, which has to ignore the row being edited. Uniqueness
     * is **per module type**, so two modules may each have a "Basic".
     *
     * @return array{0: array, 1: array}
     */
    public function adminRules(Request $request, mixed $ignoreId = null): array
    {
        $unique = Rule::unique('subscription_packages')
            ->where(fn ($query) => $query->where('module_type', $request?->module ?? 'all'));

        if ($ignoreId !== null) {
            $unique = $unique->ignore($ignoreId);
        }

        return [[
            'package_name' => ['max:191', $unique],
            'package_name.0' => 'required',
            'package_price' => 'required|numeric|between:0,999999999999.999',
            'package_validity' => 'required|integer|between:0,36160',
            'max_order' => 'nullable|integer|between:0,999999999',
            'max_product' => 'nullable|integer|between:0,999999999',
            'pos_system' => 'nullable|boolean',
            'mobile_app' => 'nullable|boolean',
            'self_delivery' => 'nullable|boolean',
            'chat' => 'nullable|boolean',
            'review' => 'nullable|boolean',
            'text' => 'nullable|max:1000',
        ], [
            'price.required' => translate('Must enter Price for the Package'),
            'package_validity.required' => translate('Must enter a validity period for the Package in days'),
            'package_validity.between' => translate('Maximum validity').': '.\Carbon\CarbonInterval::years(99)->forHumans(),
            'package_name.0.required' => translate('Default package name is required'),
        ]];
    }

    public function adminCreate(Request $request): SubscriptionPackage
    {
        $package = new SubscriptionPackage;
        $package->module_type = $request?->module ?? 'all';

        return $this->adminFill($package, $request);
    }

    /**
     * Change a package. `module_type` is **not** reassigned -- a package cannot be moved between
     * modules once stores are on it.
     */
    public function adminUpdate(SubscriptionPackage $package, Request $request): SubscriptionPackage
    {
        return $this->adminFill($package, $request);
    }

    /**
     * `minimum_order_limit` / `maximum_item_limit` are the "unlimited" switches; when either is on
     * the column stores the literal string `unlimited` rather than a number.
     */
    private function adminFill(SubscriptionPackage $package, Request $request): SubscriptionPackage
    {
        $package->package_name = $request->package_name[array_search('default', $request->lang)];
        $package->text = $request->text[array_search('default', $request->lang)];
        $package->price = $request->package_price;
        $package->validity = $request->package_validity;
        $package->max_order = $request?->minimum_order_limit == 'on' ? 'unlimited' : $request->max_order;
        $package->max_product = $request?->maximum_item_limit == 'on' ? 'unlimited' : $request->max_product;
        $package->pos = $request->pos_system ?? 0;
        $package->mobile_app = $request->mobile_app ?? 0;
        $package->self_delivery = $request->self_delivery ?? 0;
        $package->chat = $request->chat ?? 0;
        $package->review = $request->review ?? 0;
        $package->colour = $request?->colour;
        $package->save();

        $repo = app(TranslationRepositoryInterface::class);
        $method = $package->wasRecentlyCreated ? 'addByModel' : 'updateByModel';

        foreach (['package_name', 'text'] as $attribute) {
            $repo->{$method}(
                request: $request,
                model: $package,
                modelPath: 'App\Models\SubscriptionPackage',
                attribute: $attribute,
            );
        }

        return $package;
    }

    public function adminToggleStatus(SubscriptionPackage $package): SubscriptionPackage
    {
        $package->status = ! $package->status;
        $package->save();

        return $package;
    }

    /**
     * The figures above a package's detail screen.
     *
     * Both halves count **distinct stores**, not rows: a store that renewed six times is one
     * subscriber. "Expired soon" is counted against the configured warning window.
     *
     * Note the two halves window on different columns -- subscribers on `renewed_at`, money on
     * `created_at` -- so the same chip means "renewed in this period" on one side and "paid in this
     * period" on the other. Unchanged.
     */
    public function adminOverview(SubscriptionPackage $package, ?string $type = 'all'): array
    {
        $warningDays = (int) Helpers::get_business_settings('subscription_deadline_warning_days', false) ?? 7;

        $subscribers = $this->adminWindow($package->subscribers(), $type, 'renewed_at')
            ->selectRaw('COUNT(DISTINCT store_id) AS total_subscribers,
                    COUNT(DISTINCT CASE WHEN status = 1 THEN store_id END) AS active_subscriptions,
                    COUNT(DISTINCT CASE WHEN status = 0 THEN store_id END) AS expired_subscriptions,
                    COUNT(DISTINCT CASE WHEN status = 1 AND expiry_date <= ? THEN store_id END) AS expired_soon',
                [Carbon::today()->addDays($warningDays)])
            ->first();

        $totals = $this->adminWindow($package->transactions(), $type, 'created_at')
            ->selectRaw('COUNT(DISTINCT CASE WHEN is_trial = 1 THEN store_id END) AS total_free_trials,
                    COUNT(DISTINCT CASE WHEN is_trial = 0 THEN store_id END) AS total_renewed,
                    SUM(CASE WHEN is_trial = 0 THEN paid_amount ELSE 0 END) AS total_amount')
            ->first();

        return [
            'total_subscribed_user' => $subscribers['total_subscribers'],
            'active_subscription' => $subscribers['active_subscriptions'],
            'expired_subscription' => $subscribers['expired_subscriptions'],
            'expired_soon' => $subscribers['expired_soon'],
            'total_free_trials' => $totals['total_free_trials'],
            'total_renewed' => $totals['total_renewed'],
            'total_amount' => $totals['total_amount'],
        ];
    }

    private function adminWindow($query, ?string $type, string $column)
    {
        return $query
            ->when($type == 'this_month', fn ($q) => $q->whereMonth($column, Carbon::now()->month))
            ->when($type == 'this_year', fn ($q) => $q->whereYear($column, Carbon::now()->year))
            ->when($type == 'this_week', fn ($q) => $q->whereBetween($column, [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]));
    }

    /**
     * Turn a package off and move everyone on it elsewhere.
     *
     * The target is either another package or the word `commission`, which drops the stores back to
     * commission billing. Only live subscriptions move: cancelled ones, trials and already-expired
     * rows are left where they are.
     */
    public function adminSwitchPlan(mixed $turnOffPackageId, mixed $targetPackageId): void
    {
        SubscriptionPackage::where('id', $turnOffPackageId)->update(['status' => 0]);

        $stores = StoreSubscription::where('package_id', $turnOffPackageId)
            ->where('status', 1)->where('is_canceled', 0)->where('is_trial', 0)
            ->get(['store_id']);

        $toCommission = $targetPackageId == 'commission';

        if ($toCommission) {
            StoreSubscription::where('package_id', $turnOffPackageId)->update(['status' => 0]);
        }

        foreach ($stores as $store) {
            if ($toCommission) {
                Store::where('id', $store->store_id)->update([
                    'store_business_model' => 'commission',
                    'item_section' => 1,
                ]);

                continue;
            }

            app(StoreSubscriptionService::class)->applyPlan(
                store_id: $store->store_id,
                package_id: $targetPackageId,
                payment_method: 'plan_shift_by_admin',
                discount: 0,
                pending_bill: app(SubscriptionBillingAndRefundHistoryService::class)->pendingBillTotal($store->store_id),
                reference: 'plan_shift_by_admin',
            );
        }
    }
}
