<?php

namespace App\Http\Controllers\Admin\Item;

use App\Exports\AddonCategoryExport;
use App\Http\Controllers\Controller;
use App\Models\AddonCategory;
use App\Services\Item\AddonCategoryService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\System\TranslationService;
use Modules\TaxModule\Services\SystemTaxSetupService;

class AddonCategoryController extends Controller
{

    public function index(Request $request, AddonCategoryService $addonCategoryService)
    {
        $key = explode(' ', $request['search'] ?? '');

        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType();
        $categoryWiseTax = $taxData['categoryWiseTax'];
        $taxVats = $taxData['taxVats'];

        $categories = $addonCategoryService->listForPage($request, $key, $categoryWiseTax);

        $translatedLocales = $addonCategoryService->getTranslatedLocales(categoryIds: $categories->pluck('id')->all());
        $language = getWebConfig('language');
        return view('admin-views.addon.addon-category.index', compact('categories', 'language', 'categoryWiseTax', 'taxVats', 'translatedLocales'));
    }
    public function store(Request $request)
    {
        $request->validate([
            'name.0' => 'required',
            'name.*' => 'max:255',
        ]);
        $addonCategory = new AddonCategory();
        $addonCategory->name = $request->name[array_search('default', $request->lang)];
        $addonCategory->module_id = Config::get('module.current_module_id');
        $addonCategory->save();

        if (addon_published_status('TaxModule')) {
            $SystemTaxVat = app(SystemTaxSetupService::class)->defaultSetup();
            if ($SystemTaxVat?->tax_type == 'category_wise') {
                foreach ($request['tax_ids'] ?? [] as $tax_id) {
                    app(SystemTaxSetupService::class)->addTaxable(AddonCategory::class, $addonCategory->id, $SystemTaxVat->id, $tax_id);
                }
            }
        }
        app(TranslationService::class)->addOrUpdate($request, 'name', 'name', 'AddonCategory', $addonCategory->id, $addonCategory->name);

        Toastr::success(translate('Added successfully'));
        return back();
    }

    public function edit(Request $request)
    {
        $addonCategory = app(AddonCategoryService::class)->findWithTranslationsOrFail($request->id);
        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType();
        $categoryWiseTax = $taxData['categoryWiseTax'];
        $taxVats = $taxData['taxVats'];
        $taxVatIds = $categoryWiseTax ? $addonCategory->taxVats()->pluck('tax_id')->toArray() : [];

        $language = getWebConfig('language');
        return response()->json([
            'view' => view('admin-views.addon.addon-category._edit', compact('addonCategory', 'taxVats', 'categoryWiseTax', 'language', 'taxVatIds'))->render(),
        ]);
    }
    public function update(Request $request)
    {
        $addonCategory = app(AddonCategoryService::class)->findOrFailById($request->id);
        $addonCategory->name = $request->name[array_search('default', $request->lang)];
        $addonCategory->status = $request->status ?? 0;

        if (addon_published_status('TaxModule')) {
            $SystemTaxVat = app(SystemTaxSetupService::class)->defaultSetup();
            if ($SystemTaxVat?->tax_type == 'category_wise') {
                $addonCategory->taxVats()->delete();
                foreach ($request['tax_ids'] ?? [] as $tax_id) {
                    app(SystemTaxSetupService::class)->addTaxable(AddonCategory::class, $addonCategory->id, $SystemTaxVat->id, $tax_id);
                }
            }
        }

        $addonCategory->save();
        app(TranslationService::class)->addOrUpdate($request, 'name', 'name', 'AddonCategory', $addonCategory->id, $addonCategory->name);

        return back();
    }

    public function status(Request $request)
    {
        $addonCategory = app(AddonCategoryService::class)->findOrFailById($request->id);
        $addonCategory->status =  !$addonCategory->status;
        $addonCategory->save();
        Toastr::success(translate('messages.Status updated'));
        return back();
    }

    public function delete(Request $request)
    {
        $addonCategory = app(AddonCategoryService::class)->findOrFailById($request->id);
        $addonCategory?->translations()->delete();
        $addonCategory?->taxVats()->delete();
        $addonCategory->delete();
        Toastr::success(translate('Deleted successfully'));
        return back();
    }


    public function exportAddonCategories(Request $request)
    {
        try {
            $key = explode(' ', $request['search'] ?? '');
            $categoryWiseTax = app(SystemTaxSetupService::class)->getTaxSystemType(getTaxVatList: false)['categoryWiseTax'];
            $categories = app(AddonCategoryService::class)->listForExport($request, $key, $categoryWiseTax);


            $data = [
                'data' => $categories,
                'search' => $request['search'] ?? null,
                'categoryWiseTax' => $categoryWiseTax
            ];
            if ($request->type == 'csv') {
                return Excel::download(new AddonCategoryExport($data), 'AddonCategories.csv');
            }
            return Excel::download(new AddonCategoryExport($data), 'AddonCategories.xlsx');
        } catch (\Exception $e) {
            Toastr::error("line___{$e->getLine()}", $e->getMessage());
            info(["line___{$e->getLine()}", $e->getMessage()]);
            return back();
        }
    }
}
