<?php

namespace Modules\ReelsModule\Http\Controllers\Vendor;

use Modules\ReelsModule\Services\Reel\ReelEngagementService;
use App\Services\Item\ItemService;
use App\Services\System\TranslationService;
use App\Services\System\CurrencyService;
use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use App\Exceptions\InvalidUploadException;
use App\Http\Controllers\Controller;
use App\Services\Item\PharmacyStoreItemService;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Modules\ReelsModule\Entities\Reel;
use Modules\ReelsModule\Services\Reel\ReelService;
use Modules\ReelsModule\Http\Requests\Vendor\ReelStoreRequest;
use Modules\ReelsModule\Http\Requests\Vendor\ReelUpdateRequest;
use Modules\ReelsModule\Support\ReelProductableResolver;
use App\Services\Store\StoreService;

class ReelController extends Controller
{
    private array $allowedModuleTypes = ['grocery', 'food', 'ecommerce', 'pharmacy', 'rental', 'service'];

    public function index(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->guardAccessibleStore()) {
            return $redirect;
        }

        $store = StoreContext::store();
        $query = $this->getFilteredQuery($request, $store->id);

        $reels = $query->latest('id')
            ->paginate(config('default_pagination'))
            ->appends($request->query());

        $overview = $this->getFilteredOverview($request, $store->id);
        $overviewCards = $this->buildOverviewCards($overview);

        return view('reelsmodule::vendor.reels.index', compact('reels', 'overview', 'overviewCards', 'store'));
    }

    public function create(): View|RedirectResponse
    {
        if ($redirect = $this->guardAccessibleStore()) {
            return $redirect;
        }

        $language = getWebConfig('language') ?? [];
        $defaultLang = str_replace('_', '-', app()->getLocale());
        $reel = new Reel([
            'is_always_visible' => false,
            'status' => true,
        ]);
        $store = StoreContext::store();
        $items = $this->getStoreItems($store->id);
        $selectedProductId = null;
        $productLabel = $this->productLabel($store->id);
        $actionLabel = $this->actionLabel($store->id);

        return view('reelsmodule::vendor.reels.create', compact('language', 'defaultLang', 'reel', 'store', 'items', 'selectedProductId', 'productLabel', 'actionLabel'));
    }

    public function store(ReelStoreRequest $request)
    {
        if ($redirect = $this->guardAccessibleStore()) {
            return response()->json(['message' => translate('messages.This feature is not available for the selected module')], 403);
        }
        if(getEnvMode() === 'demo') {
            return response()->json(['message' => translate('Uploads are disabled in demo mode')], 403);
        }
        $reel = new Reel();

        try {
            $this->fillAndPersistReel($reel, $request);
        } catch (InvalidUploadException $exception) {
            return response()->json(['errors' => [['message' => $exception->getMessage()]]], 422);
        }

        Toastr::success(translate('Added successfully'));

        return response()->json([
            'message' => translate('Added successfully'),
            'redirect' => route('vendor.reels.index'),
        ]);
    }

    public function edit(int $id): View|RedirectResponse
    {
        if ($redirect = $this->guardAccessibleStore()) {
            return $redirect;
        }

        $reel = $this->findAccessibleReel($id);
        if (!$reel) {
            Toastr::error(translate('No data found'));

            return redirect()->back();
        }

        $language = getWebConfig('language') ?? [];
        $defaultLang = str_replace('_', '-', app()->getLocale());
        $store = StoreContext::store();
        $items = $this->getStoreItems($store->id);
        $selectedProductId = $reel->productable_id;
        $productLabel = $this->productLabel($store->id);
        $actionLabel = $this->actionLabel($store->id);

        return view('reelsmodule::vendor.reels.edit', compact('language', 'defaultLang', 'reel', 'store', 'items', 'selectedProductId', 'productLabel', 'actionLabel'));
    }

    public function update(ReelUpdateRequest $request, int $id)
    {
        if ($redirect = $this->guardAccessibleStore()) {
            return response()->json(['message' => translate('messages.This feature is not available for the selected module')], 403);
        }
        
        if(getEnvMode() === 'demo') {
            return response()->json(['message' => translate('Uploads are disabled in demo mode')], 403);
        }

        $reel = $this->findAccessibleReel($id);
        if (!$reel) {
            return response()->json(['errors' => [['message' => translate('No data found')]]], 404);
        }

        try {
            $this->fillAndPersistReel($reel, $request);
        } catch (InvalidUploadException $exception) {
            return response()->json(['errors' => [['message' => $exception->getMessage()]]], 422);
        }

        Toastr::success(translate('Updated successfully'));

        return response()->json([
            'message' => translate('Updated successfully'),
            'redirect' => route('vendor.reels.index'),
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        if ($redirect = $this->guardAccessibleStore()) {
            return $redirect;
        }

        $reel = $this->findAccessibleReel($id);
        if (!$reel) {
            Toastr::error(translate('No data found'));

            return redirect()->back();
        }

        app(ReelService::class)->deleteAsset($reel->thumbnail);
        app(ReelService::class)->deleteAsset($reel->video);
        $reel->translations()->delete();
        $reel->storage()->delete();
        $reel->delete();

        Toastr::success(translate('Deleted successfully'));

        return redirect()->route('vendor.reels.index');
    }

    public function status(int $id, int $status): RedirectResponse
    {
        if ($redirect = $this->guardAccessibleStore()) {
            return $redirect;
        }

        $reel = $this->findAccessibleReel($id);
        if (!$reel) {
            Toastr::error(translate('No data found'));

            return redirect()->back();
        }

        $reel->status = $status;
        $reel->save();

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    private function guardAccessibleStore(): ?RedirectResponse
    {
        if (!addon_published_status('ReelsModule')) {
            abort(404);
        }

        if (!app(BusinessSettingService::class)->value('vendor_can_upload_reels')) {
            Toastr::error(translate('messages.This feature is not available for the selected module'));
            return redirect()->back();
        }

        $store = StoreContext::store();
        $moduleType = $store?->module?->module_type;

        if (!$store || !in_array($moduleType, $this->allowedModuleTypes, true)) {
            Toastr::error(translate('messages.This feature is not available for the selected module'));
            return redirect()->back();
        }

        return null;
    }

    private function getFilteredQuery(Request $request, int $storeId)
    {
        $keywords = array_filter(explode(' ', (string) $request->input('search', '')));
        $reelStatuses = array_values(array_filter((array) $request->input('reel_status', [])));
        $today = Carbon::today()->toDateString();

        $query = app(ReelService::class)->panelListQuery($storeId)
            ->when(!empty($keywords), function ($builder) use ($keywords) {
                foreach ($keywords as $value) {
                    $builder->where(function ($subQuery) use ($value) {
                        $subQuery->where('id', 'like', "%{$value}%")
                            ->orWhere('description', 'like', "%{$value}%")
                            ->orWhereHas('translations', function ($translationQuery) use ($value) {
                                $translationQuery->where('key', 'description')
                                    ->where('value', 'like', "%{$value}%");
                            });
                    });
                }
            })
            ->when($request->filled('filter') && $request->input('filter') !== 'all_time', function ($builder) use ($request) {
                $filter = $request->input('filter');
                if ($filter === 'this_week') {
                    $builder->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
                } elseif ($filter === 'this_month') {
                    $builder->whereBetween('created_at', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()]);
                } elseif ($filter === 'this_year') {
                    $builder->whereYear('created_at', Carbon::now()->year);
                } elseif ($filter === 'previous_year') {
                    $builder->whereYear('created_at', Carbon::now()->year - 1);
                } elseif ($filter === 'custom') {
                    if ($request->filled('from')) {
                        $builder->whereDate('created_at', '>=', $request->from);
                    }
                    if ($request->filled('to')) {
                        $builder->whereDate('created_at', '<=', $request->to);
                    }
                }
            });

        $this->applyReelStatusFilter($query, $reelStatuses, $today);

        return $query;
    }

    private function applyReelStatusFilter($query, array $statuses, string $today): void
    {
        $statuses = array_values(array_diff($statuses, ['all']));
        if (empty($statuses)) {
            return;
        }

        $query->where(function ($builder) use ($statuses, $today) {
            foreach ($statuses as $status) {
                if ($status === 'deactivated') {
                    $builder->orWhere('status', 0);
                }

                if ($status === 'live') {
                    $builder->orWhere(function ($subQuery) use ($today) {
                        $subQuery->where('status', 1)
                            ->where(function ($liveQuery) use ($today) {
                                $liveQuery->where('is_always_visible', 1)
                                    ->orWhere(function ($dateQuery) use ($today) {
                                        $dateQuery->where('is_always_visible', 0)
                                            ->whereDate('start_date', '<=', $today)
                                            ->whereDate('end_date', '>=', $today);
                                    });
                            });
                    });
                }

                if ($status === 'upcoming') {
                    $builder->orWhere(function ($subQuery) use ($today) {
                        $subQuery->where('status', 1)
                            ->where('is_always_visible', 0)
                            ->whereDate('start_date', '>', $today);
                    });
                }

                if ($status === 'expired') {
                    $builder->orWhere(function ($subQuery) use ($today) {
                        $subQuery->where('status', 1)
                            ->where('is_always_visible', 0)
                            ->whereDate('end_date', '<', $today);
                    });
                }
            }
        });
    }

    private function getFilteredOverview(Request $request, int $storeId): array
    {
        $reelIds = app(ReelService::class)->panelReelIds($storeId, function ($baseQuery) use ($request) {
            if (! $request->filled('filter') || $request->input('filter') === 'all_time') {
                return;
            }

            $filter = $request->input('filter');
            if ($filter === 'this_week') {
                $baseQuery->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
            } elseif ($filter === 'this_month') {
                $baseQuery->whereBetween('created_at', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()]);
            } elseif ($filter === 'this_year') {
                $baseQuery->whereYear('created_at', Carbon::now()->year);
            } elseif ($filter === 'previous_year') {
                $baseQuery->whereYear('created_at', Carbon::now()->year - 1);
            } elseif ($filter === 'custom') {
                if ($request->filled('from')) {
                    $baseQuery->whereDate('created_at', '>=', $request->from);
                }
                if ($request->filled('to')) {
                    $baseQuery->whereDate('created_at', '<=', $request->to);
                }
            }
        });

        return ['total_reels' => $reelIds->count()]
            + app(ReelEngagementService::class)->totalsForReels($reelIds);
    }

    private function buildOverviewCards(array $overview): array
    {
        $isService = StoreContext::store()?->module?->module_type === 'service';

        return [
            [
                'value' => number_format((int) ($overview['total_reels'] ?? 0)),
                'label' => translate('Total reels'),
                'icon' => 'tio-video-camera-outlined',
                'tone' => 'violet',
            ],
            [
                'value' => number_format((int) ($overview['total_views'] ?? 0)),
                'label' => translate('Total views'),
                'icon' => 'tio-visible-outlined',
                'tone' => 'blue',
            ],
            [
                'value' => number_format((int) ($overview['total_likes'] ?? 0)),
                'label' => translate('Total likes'),
                'icon' => 'tio-heart-outlined',
                'tone' => 'red',
            ],
            [
                'value' => number_format((int) ($overview['total_store_visits'] ?? 0)),
                'label' => translate('Store visits'),
                'icon' => 'tio-home-vs-2-outlined',
                'tone' => 'green',
            ],
            [
                'value' => app(CurrencyService::class)->format($overview['total_sale_amount'] ?? 0),
                'label' => $isService ? translate('Total booking amount') : translate('Total sale amount'),
                'tooltip' => $isService ? translate('Total booking value from reel book now bookings') : translate('Total order value from reel order now purchases'),
                'icon' => 'tio-money',
                'tone' => 'teal',
            ],
            [
                'value' => number_format((int) ($overview['total_sale'] ?? 0)),
                'label' => $isService ? translate('Total booking') : translate('Total sale'),
                'tooltip' => $isService ? translate('Total bookings placed using the reel book now button') : translate('Total orders placed using the reel order now button'),
                'icon' => 'tio-shopping-cart',
                'tone' => 'amber',
            ],
        ];
    }

    private function fillAndPersistReel(Reel $reel, Request $request): void
    {
        [$startDate, $endDate] = $this->parseDateRange($request);
        $store = StoreContext::store();

        $reel->store_id = $store->id;
        $reel->module_id = (int) $store->module_id;
        $reel->module_type = (string) $store->module_type;
        $product = ReelProductableResolver::resolve($store, $request->input('product_id'));
        $reel->productable_type = $product['type'];
        $reel->productable_id = $product['id'];
        $reel->order_now_button = $request->boolean('order_now_button');
        $reel->description = $request->description[array_search('default', $request->lang)] ?? $request->description[0];
        $reel->is_always_visible = $request->boolean('is_always_visible');
        $reel->start_date = $reel->is_always_visible ? null : $startDate;
        $reel->end_date = $reel->is_always_visible ? null : $endDate;

        if (!$reel->exists) {
            if (auth('vendor_employee')->check()) {
                $reel->created_by_id = auth('vendor_employee')->id();
                $reel->created_by_type = 'App\\Models\\VendorEmployee';
            } else {
                $reel->created_by_id = auth('vendor')->id();
                $reel->created_by_type = 'App\\Models\\Vendor';
            }
        }

        if ($request->hasFile('thumbnail')) {
            if ($reel->thumbnail) {
                app(ReelService::class)->deleteAsset($reel->thumbnail);
            }

            $reel->thumbnail = app(ReelService::class)->storeAsset($request->file('thumbnail'), 'thumbnail');
        }

        if ($request->hasFile('video')) {
            if ($reel->video) {
                app(ReelService::class)->deleteAsset($reel->video);
            }

            $reel->video = app(ReelService::class)->storeAsset($request->file('video'), 'video');
        }

        $reel->save();

        // Positional: the service names its parameters in camelCase where the Helpers delegate
        // used snake_case, so the old named arguments would not bind.
        app(TranslationService::class)->addOrUpdate(
            $request, 'description', 'description', Reel::class, $reel->id, $reel->description, true
        );
    }

    private function parseDateRange(Request $request): array
    {
        if ($request->boolean('is_always_visible') || !$request->filled('dates')) {
            return [null, null];
        }

        [$startDate, $endDate] = array_map('trim', explode(' - ', $request->dates));

        return [
            Carbon::createFromFormat('m/d/Y', $startDate)->startOfDay(),
            Carbon::createFromFormat('m/d/Y', $endDate)->endOfDay(),
        ];
    }



    private function findAccessibleReel(int $id): ?Reel
    {
        return app(ReelService::class)->panelFindForStore($id, StoreContext::id());
    }

    private function getStoreEngagementCount(int $storeId, string $type): int
    {
        return app(ReelEngagementService::class)->storeCount($storeId, $type);
    }

    /**
     * Module type of a store, resolved at most once per store per request.
     *
     * isRentalStore() and isServiceStore() both call this, and productLabel(),
     * actionLabel() and getStoreItems() each call those — so rendering one page re-ran
     * this Store lookup six or seven times, each firing the Store's translate and storage
     * global scopes plus the module's. It was the worst single route in the vendor panel.
     *
     * The authenticated vendor's Store is already hydrated, so it is used directly when
     * the id matches instead of being fetched again.
     */
    private array $moduleTypeCache = [];

    private function storeModuleType(?int $storeId): ?string
    {
        if (!$storeId) {
            return null;
        }

        if (array_key_exists($storeId, $this->moduleTypeCache)) {
            return $this->moduleTypeCache[$storeId];
        }

        $authStore = StoreContext::store();
        $store = ($authStore && (int) $authStore->id === (int) $storeId)
            ? $authStore
            : app(StoreService::class)->findStoreWithModuleType($storeId);

        return $this->moduleTypeCache[$storeId] = $store?->module?->module_type;
    }

    private function isRentalStore(?int $storeId): bool
    {
        return $this->storeModuleType($storeId) === 'rental';
    }

    private function isServiceStore(?int $storeId): bool
    {
        return $this->storeModuleType($storeId) === 'service';
    }

    private function productLabel(?int $storeId): string
    {
        if ($this->isRentalStore($storeId)) {
            return translate('messages.Vehicle');
        }

        if ($this->isServiceStore($storeId)) {
            return translate('messages.Service');
        }

        return translate('messages.Product');
    }

    private function actionLabel(?int $storeId): string
    {
        return $this->isRentalStore($storeId) || $this->isServiceStore($storeId)
            ? translate('messages.Book Now')
            : translate('messages.Order now');
    }

    private function getStoreItems(?int $storeId): Collection
    {
        if (!$storeId) {
            return collect();
        }

        if ($this->isRentalStore($storeId)) {
            if (!class_exists(\Modules\Rental\Entities\Vehicle::class)) {
                return collect();
            }

            return app(ReelService::class)->vendorRentalVehicleOptions($storeId);
        }

        if ($this->isServiceStore($storeId)) {
            if (!class_exists(\Modules\Service\Entities\Service::class)) {
                return collect();
            }

            return app(ReelService::class)->vendorServiceOptions($storeId);
        }

        if ($this->storeModuleType($storeId) === 'pharmacy') {
            $items = app(PharmacyStoreItemService::class)->posItemQuery($storeId)
                ->with(['translations' => fn ($query) => $query->where('locale', app()->getLocale())])
                ->orderBy('name')
                ->get(['id', 'name', 'price', 'store_id']);
            app(PharmacyStoreItemService::class)->withStoreListings($items, $storeId);

            return $items;
        }

        return app(ItemService::class)->pickerOptionsForStore($storeId);
    }

}
