<?php

namespace Modules\Rental\Http\Controllers\Web\Admin\Promotions;

use App\Models\Coupon;
use Brian2694\Toastr\Facades\Toastr;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\CouponExport;
use Modules\Rental\Services\Promotion\CouponService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The admin rental coupon screen.
 *
 * Its provider twin is `Web/Provider/Promotions/CouponController`, which is a different feature
 * with the same method names -- see `CouponService` for what separates them.
 */
class CouponController extends Controller
{
    public function __construct(private readonly CouponService $coupons)
    {
    }

    public function list(Request $request): View
    {
        return view('rental::admin.coupon.list', $this->coupons->adminScreen($request));
    }

    public function store(Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->coupons->adminRules();
        $request->validate($rules, $messages);

        try {
            $this->coupons->adminSave($request);
        } catch (Exception $exception) {
            info([$exception->getFile(), $exception->getLine(), $exception->getMessage()]);
            Toastr::error(translate('messages.Failed to add coupon'));

            return back();
        }

        Toastr::success(translate('Added successfully'));

        return back();
    }

    /** No store scoping: an admin may open any coupon the binding resolves, a vendor's included. */
    public function edit(Coupon $coupon): View
    {
        return view('rental::admin.coupon.edit', $this->coupons->adminEditScreen($coupon));
    }

    public function update(Coupon $coupon, Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->coupons->adminRules($coupon->id);
        $request->validate($rules, $messages);

        try {
            $this->coupons->adminSave($request, $coupon);
        } catch (Exception $exception) {
            info([$exception->getFile(), $exception->getLine(), $exception->getMessage()]);
            Toastr::error(translate('messages.Failed to update coupon'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return to_route('admin.rental.coupon.add-new');
    }

    public function status(Coupon $coupon): RedirectResponse
    {
        if (! $this->coupons->adminToggleStatus($coupon)) {
            Toastr::warning(translate('messages.This coupon is expired and cannot be activated'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $this->coupons->adminDelete($coupon);
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->coupons->adminExportRows($request),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new CouponExport($data), $request['type'] == 'csv' ? 'Coupons.csv' : 'Coupons.xlsx');
    }
}
