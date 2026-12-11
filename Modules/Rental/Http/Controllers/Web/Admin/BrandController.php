<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use Brian2694\Toastr\Facades\Toastr;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\VehicleBrandExport;
use Modules\Rental\Services\Vehicle\VehicleBrandService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The admin vehicle brand screen.
 *
 * Its twin is `Web/Admin/CategoryController` -- the same screen over `vehicle_categories` -- and
 * the half they share lives in `VehicleTaxonomyTrait`, which both services already used for the
 * API's list. What is left here is this screen's own views, export class and wording (doc section
 * 89).
 */
class BrandController extends Controller
{
    public function __construct(private readonly VehicleBrandService $brands)
    {
    }

    public function list(Request $request): View
    {
        $data = $this->brands->adminScreen($request);

        return view('rental::admin.brand.list', ['brands' => $data['rows']] + $data);
    }

    public function store(Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->brands->adminRules();
        $request->validate($rules, $messages);

        try {
            $this->brands->adminSave($request);
        } catch (Exception) {
            Toastr::error(translate('messages.Failed to add brand'));

            return back();
        }

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(string $id): View
    {
        $data = $this->brands->adminFindForEdit($id);

        return view('rental::admin.brand.edit', ['brand' => $data['row']] + $data);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        [$rules, $messages] = $this->brands->adminRules($id);
        $request->validate($rules, $messages);

        $brand = $this->brands->adminFind($id);

        if (! $brand) {
            Toastr::error(translate('messages.information_not_found'));

            return back();
        }

        try {
            $this->brands->adminSave($request, $brand);
        } catch (Exception) {
            Toastr::error(translate('messages.Failed to update brand'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function status(Request $request, $id): RedirectResponse
    {
        $brand = $this->brands->adminFind($id);

        if (! $brand) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $this->brands->adminToggleStatus($brand);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Request $request, $id): RedirectResponse
    {
        $brand = $this->brands->adminFind($id);

        if (! $brand) {
            Toastr::error(translate('messages.Failed to delete brand'));

            return back();
        }

        $this->brands->adminDelete($brand);
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    /** The sheet is named `BrandS`, as it was. */
    public function export(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->brands->adminExportRows($request),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new VehicleBrandExport($data), $request['type'] == 'csv' ? 'BrandS.csv' : 'BrandS.xlsx');
    }
}
