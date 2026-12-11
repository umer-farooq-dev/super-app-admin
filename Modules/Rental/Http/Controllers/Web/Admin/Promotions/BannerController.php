<?php

namespace Modules\Rental\Http\Controllers\Web\Admin\Promotions;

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
 * The admin rental banner screen.
 *
 * Its provider twin is `Web/Provider/Promotions/BannerController`; `BannerService` records what
 * separates them. Nothing here is store-scoped: the banner comes from route binding, and an admin
 * may open a provider's.
 *
 * `status` and `featured` take a `{status}` path segment that neither method reads -- both toggle.
 * Unchanged (doc section 86).
 */
class BannerController extends Controller
{
    public function __construct(private readonly BannerService $banners)
    {
    }

    public function list(Request $request): View
    {
        return view('rental::admin.banner.list', $this->banners->adminScreen($request));
    }

    public function store(Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->banners->adminRules(creating: true);
        $request->validate($rules, $messages);

        try {
            $this->banners->adminSave($request);
        } catch (Exception $exception) {
            info([$exception->getFile(), $exception->getLine(), $exception->getMessage()]);
            Toastr::error(translate('messages.Failed to add banner'));

            return back();
        }

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(Banner $banner): View
    {
        return view('rental::admin.banner.edit', $this->banners->adminEditScreen($banner));
    }

    public function update(Banner $banner, Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->banners->adminRules(creating: false);
        $request->validate($rules, $messages);

        try {
            $this->banners->adminSave($request, $banner);
        } catch (Exception $exception) {
            info([$exception->getFile(), $exception->getLine(), $exception->getMessage()]);
            Toastr::error(translate('messages.Failed to update banner'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return to_route('admin.rental.banner.add-new');
    }

    public function status(Banner $banner): RedirectResponse
    {
        $this->banners->adminToggleStatus($banner);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function updateFeatured(Banner $banner): RedirectResponse
    {
        $this->banners->adminToggleFeatured($banner);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        $this->banners->adminDelete($banner);
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->banners->adminExportRows($request),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new BannerExport($data), $request['type'] == 'csv' ? 'Banners.csv' : 'Banners.xlsx');
    }
}
