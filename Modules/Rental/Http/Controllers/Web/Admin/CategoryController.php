<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use Brian2694\Toastr\Facades\Toastr;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\VehicleCategoryExport;
use Modules\Rental\Services\Vehicle\VehicleCategoryService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The admin vehicle category screen, plus the select2 picker the vehicle forms use.
 *
 * Its twin is `Web/Admin/BrandController` -- the same screen over `vehicle_brands` -- and the half
 * they share lives in `VehicleTaxonomyTrait`, which both services already used for the API's list.
 * What is left here is this screen's own views, export class, wording and the picker (doc section
 * 89).
 */
class CategoryController extends Controller
{
    public function __construct(private readonly VehicleCategoryService $categories)
    {
    }

    public function list(Request $request): View
    {
        $data = $this->categories->adminScreen($request);

        return view('rental::admin.category.list', ['categories' => $data['rows']] + $data);
    }

    public function store(Request $request): RedirectResponse
    {
        [$rules, $messages] = $this->categories->adminRules();
        $request->validate($rules, $messages);

        try {
            $this->categories->adminSave($request);
        } catch (Exception) {
            Toastr::error(translate('messages.Failed to add category'));

            return back();
        }

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function edit(string $id): View
    {
        $data = $this->categories->adminFindForEdit($id);

        return view('rental::admin.category.edit', ['category' => $data['row']] + $data);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        [$rules, $messages] = $this->categories->adminRules($id);
        $request->validate($rules, $messages);

        $category = $this->categories->adminFind($id);

        if (! $category) {
            Toastr::error(translate('messages.information_not_found'));

            return back();
        }

        try {
            $this->categories->adminSave($request, $category);
        } catch (Exception) {
            Toastr::error(translate('messages.Failed to update category'));

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    /** The "not found" wording differs from the brand screen's. Unchanged. */
    public function status(Request $request, $id): RedirectResponse
    {
        $category = $this->categories->adminFind($id);

        if (! $category) {
            Toastr::error(translate('messages.category_not_found'));

            return back();
        }

        $this->categories->adminToggleStatus($category);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Request $request, $id): RedirectResponse
    {
        $category = $this->categories->adminFind($id);

        if (! $category) {
            Toastr::error(translate('messages.Failed to delete category'));

            return back();
        }

        $this->categories->adminDelete($category);
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->categories->adminExportRows($request),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new VehicleCategoryExport($data), $request['type'] == 'csv' ? 'Categories.csv' : 'Categories.xlsx');
    }

    /** The select2 picker on the vehicle forms. */
    public function getCategories(Request $request): JsonResponse
    {
        return response()->json($this->categories->adminPickerOptions($request['q']));
    }
}
