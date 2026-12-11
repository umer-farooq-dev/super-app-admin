<?php

namespace App\Http\Controllers\Vendor\Promotion;

use App\Services\System\DateTimeFormatService;
use App\Services\System\BusinessSettingService;
use App\Services\System\CurrencyService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Promotion\CouponStoreRequest;
use App\Http\Requests\Panel\Vendor\Promotion\CouponUpdateRequest;
use App\Services\Marketing\CouponService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The store's own coupons.
 *
 * Every operation already existed on `CouponService` and is already called by
 * `Api/V1/Vendor/Promotion/CouponController` — list, search, find, create, update, status, delete.
 * All of them are scoped to `created_by = 'vendor'` AND this store, which the old controller was
 * not (see §10).
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature;
 * see the refactor doc §5 D1.
 */
class CouponController extends BaseController
{
    public function __construct(
        protected CouponService $couponService,
        protected CurrencyService $currencyService,
        protected BusinessSettingService $businessSettingService,
        protected DateTimeFormatService $dateTimeFormatService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $search = $request?->input('search');
        $filters = ['store_id' => StoreContext::id(), 'search' => $search];
        $paginate = ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)];

        $coupons = $search
            ? $this->couponService->getSearchList($filters, $paginate)
            : $this->couponService->getList($filters, $paginate);

        return view('vendor-views.coupon.index', [
            'coupons' => $coupons,
            'language' => getWebConfig('language'),
            'display' => $this->couponDisplay($coupons),
        ] + $this->formConfig());
    }

    public function generateCheckCode(Request $request): JsonResponse
    {
        return response()->json($this->couponService->getUniqueCouponCode(title: $request['title']));
    }

    public function store(CouponStoreRequest $request): RedirectResponse
    {
        $this->couponService->create($request->payload() + [
            'store_id' => StoreContext::id(),
            'module_id' => StoreContext::store()->module_id,
        ]);

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(mixed $id): View|RedirectResponse
    {
        $coupon = $this->couponService->findWithTranslations($id, StoreContext::id());

        if (! $coupon) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        return view('vendor-views.coupon.edit', [
            'coupon' => $coupon,
            'language' => getWebConfig('language'),
        ] + $this->formConfig());
    }

    public function update(CouponUpdateRequest $request, mixed $id): RedirectResponse
    {
        $coupon = $this->couponService->update($id, $request->payload(), StoreContext::id());

        if (! $coupon) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return to_route('vendor.coupon.add-new');
    }

    public function updateStatus(mixed $id, mixed $status): RedirectResponse
    {
        $coupon = $this->couponService->updateStatus($id, $status, StoreContext::id());

        $coupon
            ? Toastr::success(translate('messages.Coupon status updated'))
            : Toastr::error(translate('messages.No data found'));

        return back();
    }

    public function destroy(mixed $id): RedirectResponse
    {
        $this->couponService->delete($id, StoreContext::id())
            ? Toastr::success(translate('Deleted successfully'))
            : Toastr::error(translate('messages.No data found'));

        return back();
    }

    public function viewCoupon(mixed $id): JsonResponse
    {
        $coupon = $this->couponService->findWithTranslations($id, StoreContext::id());

        if (! $coupon) {
            return response()->json(['view' => ''], 404);
        }

        return response()->json([
            'view' => view('vendor-views.coupon._view', [
                'coupon' => $coupon,
                'selectedCustomers' => 'all',
                'current_module_type' => config('module.current_module_type'),
                // D11: finished strings, so the partial makes no class call.
                'currency_symbol' => $this->currencyService->symbol(),
                'headline' => in_array($coupon['coupon_type'], ['free_delivery'])
                    ? translate('Free delivery')
                    : ($coupon['discount_type'] == 'amount'
                        ? '('.$this->currencyService->format($coupon['discount']).')'
                        : '('.$coupon['discount'].'%)'),
                'period' => $this->dateTimeFormatService->date($coupon['start_date']).' - '.$this->dateTimeFormatService->date($coupon['expire_date']),
                'discount_label' => $coupon['discount_type'] == 'amount'
                    ? $this->currencyService->format($coupon['discount'])
                    : $coupon['discount'].'%',
                'max_discount_label' => $this->currencyService->format($coupon['max_discount']),
                'min_purchase_label' => $this->currencyService->format($coupon['min_purchase']),
            ])->render(),
        ]);
    }

    private const COUPON_TYPE_LABELS = ['default' => 'Default', 'free_delivery' => 'Free delivery', 'first_order' => 'messages.first_order', 'store_wise' => 'messages.store_wise'];

    private const LIFECYCLE_LABELS = ['running' => 'messages.Running', 'scheduled' => 'messages.Scheduled', 'ended' => 'messages.Ended'];

    private const PREVIEW_LABELS = [
        'discount' => 'Discount', 'free_delivery' => 'Free delivery', 'max_discount' => 'Maximum discount',
        'total_days' => 'Total days', 'one_use' => 'One use per customer', 'placeholder_code' => 'Your code',
        'placeholder_title' => 'messages.New coupon', 'empty' => 'Not set yet',
    ];

    /**
     * Form copy and currency/locale settings the add-coupon screen needs.
     *
     * D11: a panel template makes no class call, so `$this->currencyService->symbol()`, the business
     * setting lookup and the Carbon month names resolve here.
     */
    private function formConfig(): array
    {
        $store = StoreContext::store();

        return [
            'coupon_type_labels' => array_map('translate', self::COUPON_TYPE_LABELS),
            'lifecycle_labels' => array_map('translate', self::LIFECYCLE_LABELS),
            'coupon_preview_lang' => array_map('translate', self::PREVIEW_LABELS),
            'currency_symbol' => $this->currencyService->symbol(),
            'currency_position' => $this->businessSettingService->value('currency_symbol_position') ?? 'left',
            'round_digit' => (int) (config('round_up_to_digit') ?? 2),
            'month_labels' => array_map(
                fn ($month) => Carbon::create(2000, $month, 1)->locale(app()->getLocale())->translatedFormat('M'),
                range(1, 12)
            ),
            'free_delivery_available' => $store->sub_self_delivery == 1
                && ! in_array($store->module?->module_type, ['service', 'rental']),
            'selected_coupon_type' => old('coupon_type', 'default'),
            'selected_discount_type' => old('discount_type', 'amount'),
        ];
    }

    /** Finished per-coupon values for the listing, keyed by coupon id. */
    private function couponDisplay(iterable $coupons): array
    {
        $rows = [];

        foreach ($coupons as $coupon) {
            $expires = $coupon['expire_date'] ? Carbon::parse($coupon['expire_date']) : null;
            $starts = $coupon['start_date'] ? Carbon::parse($coupon['start_date']) : null;
            $daysLeft = $expires
                ? (int) Carbon::now()->startOfDay()->diffInDays($expires->copy()->startOfDay(), false)
                : null;
            $notStarted = $starts && $starts->copy()->startOfDay()->gt(Carbon::now()->startOfDay());

            $rows[$coupon['id']] = [
                'title' => Str::limit($coupon['title'], 22, '...'),
                'has_expiry' => (bool) $expires,
                'days_left' => $daysLeft,
                'period' => $expires
                    ? ($starts ? $this->dateTimeFormatService->date($starts).' - ' : '').$this->dateTimeFormatService->date($expires)
                    : null,
                'expires_human' => $expires
                    ? $expires->copy()->startOfDay()->diffForHumans(
                        Carbon::now()->startOfDay(),
                        ['syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW]
                    )
                    : null,
                'discount_label' => $coupon['discount_type'] === 'amount'
                    ? $this->currencyService->format($coupon['discount'])
                    : $coupon['discount'].'%',
                'max_discount_label' => $this->currencyService->format($coupon['max_discount']),
                'min_purchase_label' => $this->currencyService->format($coupon['min_purchase']),
                'lifecycle' => is_null($daysLeft)
                    ? null
                    : ($daysLeft < 0 ? 'ended' : ($notStarted ? 'scheduled' : 'running')),
            ];
        }

        return $rows;
    }

}
