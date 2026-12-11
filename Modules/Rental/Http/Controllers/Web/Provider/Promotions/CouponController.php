<?php

namespace Modules\Rental\Http\Controllers\Web\Provider\Promotions;

use App\Models\Coupon;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\CouponExport;
use Modules\Rental\Services\Promotion\CouponService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The provider's own rental coupons.
 *
 * Every read and write is scoped to the selected store inside `CouponService`, so a coupon id
 * typed into the URL cannot reach an admin coupon or another store's -- those are 404. Its admin
 * twin is `Web/Admin/Promotions/CouponController`, which is a different feature with the same
 * method names.
 */
class CouponController extends Controller
{
    public function __construct(private readonly CouponService $coupons)
    {
    }

    /**
     * `provider/coupon/list.blade.php` reads the paginator and nothing else -- it used to be
     * handed the zone list and every active customer (10,183 rows, 28 MB) as well.
     */
    public function list(Request $request): View
    {
        return view('rental::provider.coupon.list', ['coupons' => $this->coupons->providerList($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->coupons->providerRules();
        $request->validate($rules, $messages);

        $this->coupons->providerCreate($request);
        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit($id): View
    {
        return view('rental::provider.coupon.edit', ['coupon' => $this->coupons->providerFindForEdit($id)]);
    }

    public function update(Request $request, $id): RedirectResponse
    {
        [$rules, $messages] = $this->coupons->providerRules($id);
        $request->validate($rules, $messages);

        $this->coupons->providerUpdate($request, $id);
        Toastr::success(translate('Updated successfully'));

        return redirect()->route('vendor.rental_coupon.list');
    }

    public function status(Coupon $coupon): RedirectResponse
    {
        $this->coupons->providerAuthorize($coupon);
        $this->coupons->providerToggleStatus($coupon);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $this->coupons->providerAuthorize($coupon);
        $this->coupons->providerDelete($coupon);
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->coupons->providerExportRows($request),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new CouponExport($data), $request['type'] == 'csv' ? 'Coupons.csv' : 'Coupons.xlsx');
    }
}
