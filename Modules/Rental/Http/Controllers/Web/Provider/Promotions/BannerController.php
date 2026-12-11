<?php

namespace Modules\Rental\Http\Controllers\Web\Provider\Promotions;

use App\Models\Banner;
use Brian2694\Toastr\Facades\Toastr;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\BannerExport;
use Modules\Rental\Services\Promotion\BannerService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The provider's own rental banners.
 *
 * Every path is scoped to the selected store inside `BannerService` -- the list and the sheet by
 * query, the five routes that take a banner id by `providerAuthorize()`, which answers 404 for an
 * admin banner or another store's. A provider banner's type, store, zone and module come from the
 * store, never from the form.
 */
class BannerController extends Controller
{
    public function __construct(private readonly BannerService $banners)
    {
    }

    public function list(Request $request): View
    {
        return view('rental::provider.banner.list', $this->banners->providerScreen($request));
    }

    /** The failure path logs nothing here, unlike the admin twin. Unchanged. */
    public function store(Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->banners->providerRules(creating: true);
        $request->validate($rules, $messages);

        try {
            $this->banners->providerCreate($request);
        } catch (Exception) {
            Toastr::error(translate('messages.Failed to add banner'));

            return back();
        }

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(Banner $banner): View
    {
        $this->banners->providerAuthorize($banner);

        return view('rental::provider.banner.edit', $this->banners->providerEditScreen($banner));
    }

    public function update(Banner $banner, Request $request): RedirectResponse
    {
        $this->banners->providerAuthorize($banner);
        [$rules, $messages] = $this->banners->providerRules(creating: false);
        $request->validate($rules, $messages);

        try {
            $this->banners->providerUpdate($request, $banner);
        } catch (Exception) {
            Toastr::error(translate('messages.Failed to update banner'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return to_route('vendor.rental_banner.list');
    }

    public function status(Banner $banner): RedirectResponse
    {
        $this->banners->providerAuthorize($banner);
        $this->banners->providerToggleStatus($banner);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function updateFeatured(Banner $banner): RedirectResponse
    {
        $this->banners->providerAuthorize($banner);
        $this->banners->providerToggleFeatured($banner);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        $this->banners->providerAuthorize($banner);
        $this->banners->providerDelete($banner);
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->banners->providerExportRows($request),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new BannerExport($data), $request['type'] == 'csv' ? 'Banners.csv' : 'Banners.xlsx');
    }
}
