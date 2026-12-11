<?php

namespace App\Http\Controllers\Vendor\Item;

use Modules\TaxModule\Services\SystemTaxSetupService;
use App\Support\Vendor\StoreContext;
use App\Exports\StoreCategoryExport;
use App\Exports\StoreSubCategoryExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Item\CategoryExportRequest;
use App\Http\Requests\Panel\Vendor\Item\CategoryNameListRequest;
use App\Http\Requests\Panel\Vendor\Item\CategorySubListRequest;
use App\Services\Item\CategoryService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The store's category and sub-category listings, and their exports.
 *
 * Store and tax context resolve here and travel on as plain scalars, which is what
 * `Vendor\StoreCategoryController` already does — a service must not read auth (architecture
 * rule 1). Everything the templates render arrives finished.
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature and
 * PHP forbids narrowing a parameter type; see the refactor doc §5 D1. Every other action takes a
 * FormRequest.
 */
class CategoryController extends BaseController
{
    public function __construct(
        protected CategoryService $categoryService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $categoryWiseTax = $this->categoryWiseTax();

        $categories = $this->categoryService->getVendorList(
            filters: $this->listFilters($request?->input('search')) + ['category_wise_tax' => $categoryWiseTax],
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        return view('vendor-views.category.index', [
            'categories' => $categories,
            'categoryWiseTax' => $categoryWiseTax,
            'display' => $this->displayNames($categories, 30),
        ]);
    }

    public function subIndex(CategorySubListRequest $request): View
    {
        $categories = $this->categoryService->getVendorSubList(
            filters: $this->listFilters($request->filters()['search']),
            paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
        );

        return view('vendor-views.category.sub-index', [
            'categories' => $categories,
            'display' => $this->displaySubNames($categories),
        ]);
    }

    public function nameList(CategoryNameListRequest $request): JsonResponse
    {
        return response()->json($this->categoryService->getVendorNameOptions(
            filters: $this->listFilters($request->filters()['search']),
            withAllOption: $request->wantsAllOption(),
        ));
    }

    public function exportCategories(CategoryExportRequest $request): BinaryFileResponse
    {
        $search = $request->filters()['search'];
        $categoryWiseTax = $this->categoryWiseTax();

        $export = new StoreCategoryExport([
            'data' => $this->categoryService->getVendorExportRows(
                $this->listFilters($search) + ['category_wise_tax' => $categoryWiseTax]
            ),
            'search' => $search,
            'categoryWiseTax' => $categoryWiseTax,
        ]);

        return Excel::download($export, 'Categories.'.($request->isCsv() ? 'csv' : 'xlsx'));
    }

    public function exportSubCategories(CategoryExportRequest $request): BinaryFileResponse
    {
        $search = $request->filters()['search'];

        $export = new StoreSubCategoryExport([
            'data' => $this->categoryService->getVendorSubExportRows($this->listFilters($search)),
            'search' => $search,
        ]);

        return Excel::download($export, 'SubCategories.'.($request->isCsv() ? 'csv' : 'xlsx'));
    }

    /**
     * Truncated names for the listing, keyed by category id.
     *
     * D11: a panel template makes no class call at all, so `Str::limit` runs here and the Blade
     * only prints the result (rule 7).
     */
    private function displayNames(iterable $categories, int $limit): array
    {
        $rows = [];

        foreach ($categories as $category) {
            $rows[$category->id] = ['name' => Str::limit($category['name'], $limit, '...')];
        }

        return $rows;
    }

    /** As above, plus the parent's name — or the deleted-parent label the template used. */
    private function displaySubNames(iterable $categories): array
    {
        $rows = [];

        foreach ($categories as $category) {
            $rows[$category->id] = [
                'name' => Str::limit($category->name, 30, '...'),
                'parent_name' => Str::limit(
                    $category->parent ? $category->parent['name'] : translate('messages.Category deleted'),
                    20,
                    '...'
                ),
            ];
        }

        return $rows;
    }

    /** The store's module scopes every listing on this screen. */
    private function listFilters(?string $search): array
    {
        return [
            'module_id' => StoreContext::store()->module_id,
            'search' => $search,
        ];
    }

    private function categoryWiseTax(): bool
    {
        return (bool) app(SystemTaxSetupService::class)->getTaxSystemType()['categoryWiseTax'];
    }
}
