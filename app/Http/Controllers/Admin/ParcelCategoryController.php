<?php

namespace App\Http\Controllers\Admin;

use App\Rules\ImageFile;
use App\Http\Controllers\Controller;
use App\Models\ParcelCategory;
use App\Services\Parcel\ParcelCategoryService;
use Illuminate\Http\Request;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Config;
use App\Services\System\BusinessSettingService;
use App\Support\Storage\FileStorage;
use Modules\TaxModule\Services\SystemTaxSetupService;
use App\Services\Item\CategoryService;

class ParcelCategoryController extends Controller
{
    public function __construct(
        protected ParcelCategoryService $parcelCategoryService,
    ) {
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $module_id = Config::get('module.current_module_id');
        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType(getTaxVatList: true, taxPayer: 'parcel');
        $categoryWiseTax = $taxData['categoryWiseTax'];
        $status = in_array($request->query('status'), ['active', 'inactive']) ? $request->query('status') : 'all';
        $search = $request->query('search');

        $parcel_categories = $this->parcelCategoryService->listForPage($module_id, $status, $search, $request, $categoryWiseTax);
        $taxVats = $taxData['taxVats'];
        $translatedLocales = $this->parcelCategoryService->getTranslatedLocales($parcel_categories->pluck('id')->all());
        $language = app(BusinessSettingService::class)->value('language', false) ?? null;
        $language = $language ? json_decode($language) : null;

        return view('admin-views.parcel.category.index',compact('parcel_categories','categoryWiseTax','taxVats','status','translatedLocales','language','module_id'));
    }


    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $request->validate([
            'name'=>'required|array',
            'name.0'=>'unique:parcel_categories,name',
            'name.*'=>'max:191|unique:parcel_categories,name',
            'image' => ImageFile::rules('required'),
            'description'=>'required|array',
            'description.0'=>'required',
            // One charge now, and it is ADDITIONAL (owner decision 2026-09-03). Nullable rather
            // than required: a category that adds nothing is a legitimate configuration.
            'charge'=>'nullable|numeric|min:0',
            'name.0' => 'required',
            'description.0' => 'required',
        ],[
            'name.0.required'=>translate('Default name is required'),
            'description.0.required'=>translate('Default description is required'),
        ]);

        $parcel_category = new ParcelCategory;
        $parcel_category->module_id = Config::get('module.current_module_id');
        $parcel_category->name = $request->name[array_search('default', $request->lang)];
        $parcel_category->description =  $request->description[array_search('default', $request->lang)];
        $parcel_category->image = FileStorage::upload('parcel_category/', $request->file('image'));
        // The two deprecated columns are no longer written. They keep whatever they held so a
        // rollback loses nothing, and nothing reads them.
        $parcel_category->charge = (float) ($request->charge ?? 0);
        $parcel_category->save();

        if(addon_published_status('TaxModule')){
                $SystemTaxVat= app(CategoryService::class)->taxSetupFor('parcel');
                if($SystemTaxVat?->tax_type == 'category_wise'){

                    foreach($request['tax_ids'] ?? [] as $tax_ids){
                        app(SystemTaxSetupService::class)->addTaxable(ParcelCategory::class, $parcel_category->id, $SystemTaxVat->id, $tax_ids);
                    }

                }
            }

        $data = [];
        $default_lang = str_replace('_', '-', app()->getLocale());
        foreach ($request->lang as $index => $key) {
            if($default_lang == $key && !($request->name[$index])){
                if ($key != 'default') {
                    array_push($data, array(
                        'translationable_type' => 'App\Models\ParcelCategory',
                        'translationable_id' => $parcel_category->id,
                        'locale' => $key,
                        'key' => 'name',
                        'value' => $parcel_category->name,
                    ));
                }
            }else{
                if ($request->name[$index] && $key != 'default') {
                    array_push($data, array(
                        'translationable_type' => 'App\Models\ParcelCategory',
                        'translationable_id' => $parcel_category->id,
                        'locale' => $key,
                        'key' => 'name',
                        'value' => $request->name[$index],
                    ));
                }
            }

            if($default_lang == $key && !($request->description[$index])){
                if (isset($parcel_category->description) && $key != 'default') {
                    array_push($data, array(
                        'translationable_type' => 'App\Models\ParcelCategory',
                        'translationable_id' => $parcel_category->id,
                        'locale' => $key,
                        'key' => 'description',
                        'value' => $parcel_category->description,
                    ));
                }
            }else{
                if ($request->description[$index] && $key != 'default') {
                    array_push($data, array(
                        'translationable_type' => 'App\Models\ParcelCategory',
                        'translationable_id' => $parcel_category->id,
                        'locale' => $key,
                        'key' => 'description',
                        'value' => $request->description[$index],
                    ));
                }
            }
        }
        $this->parcelCategoryService->insertTranslations($data);

        Toastr::success(translate('Added successfully'));
        return back();
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $parcel_category= $this->parcelCategoryService->findWithTranslationsOrFail($id);

        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType(getTaxVatList: true, taxPayer: 'parcel');
        $categoryWiseTax = $taxData['categoryWiseTax'];
        $taxVats = $taxData['taxVats'];
        $taxVatIds =  $categoryWiseTax ? $parcel_category->taxVats()->pluck('tax_id')->toArray(): [];
        return view('admin-views.parcel.category.edit',compact('parcel_category','categoryWiseTax','taxVats','taxVatIds'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'name'=>'required|array',
            'name.0'=>'unique:parcel_categories,name,'.$id,
            'name.*'=>'max:191',
            'description'=>'required|array',
            // One charge now, and it is ADDITIONAL (owner decision 2026-09-03). Nullable rather
            // than required: a category that adds nothing is a legitimate configuration.
            'charge'=>'nullable|numeric|min:0',
            'name.0' => 'required',
            'description.0' => 'required',
        ],[
            'name.0.required'=>translate('Default name is required'),
            'description.0.required'=>translate('Default description is required'),
        ]);

        $parcel_category = $this->parcelCategoryService->findOrFailById($id);
        $parcel_category->name = $request->name[array_search('default', $request->lang)];
        $parcel_category->description =  $request->description[array_search('default', $request->lang)];
        $parcel_category->image = FileStorage::update('parcel_category/', $parcel_category->image, $request->file('image'));
        // The two deprecated columns are no longer written. They keep whatever they held so a
        // rollback loses nothing, and nothing reads them.
        $parcel_category->charge = (float) ($request->charge ?? 0);
        $parcel_category->save();
       if(addon_published_status('TaxModule') && $parcel_category['position'] == 0){
            $taxVatIds = $parcel_category->taxVats()->pluck('tax_id')->toArray() ?? [];
            $newTaxVatIds =  array_map('intval', $request['tax_ids'] ?? []);
            sort($newTaxVatIds);
            sort($taxVatIds);
                if( $newTaxVatIds != $taxVatIds ){
                    $parcel_category->taxVats()->delete();
                $SystemTaxVat= app(CategoryService::class)->taxSetupFor('parcel');
                    if($SystemTaxVat?->tax_type == 'category_wise'){
                        foreach($request['tax_ids'] ?? [] as $tax_ids){
                            app(SystemTaxSetupService::class)->addTaxable(ParcelCategory::class, $parcel_category->id, $SystemTaxVat->id, $tax_ids);
                        }

                    }
                }
            }
        $default_lang = str_replace('_', '-', app()->getLocale());

        foreach ($request->lang as $index => $key) {
            if($default_lang == $key && !($request->name[$index])){
                if ($key != 'default') {
                    $this->parcelCategoryService->saveTranslation($parcel_category->id, $key, 'name', $parcel_category->name);
                }
            }else{

                if ($request->name[$index] && $key != 'default') {
                    $this->parcelCategoryService->saveTranslation($parcel_category->id, $key, 'name', $request->name[$index]);
                }
            }
            if($default_lang == $key && !($request->description[$index])){
                if (isset($parcel_category->description) && $key != 'default') {
                    $this->parcelCategoryService->saveTranslation($parcel_category->id, $key, 'description', $parcel_category->description);
                }

            }else{

                if ($request->description[$index] && $key != 'default') {
                    $this->parcelCategoryService->saveTranslation($parcel_category->id, $key, 'description', $request->description[$index]);
                }
            }
        }

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $parcel_category = $this->parcelCategoryService->findOrFailById($id);
        if($parcel_category->image)
        {
            FileStorage::delete('parcel_category/' , $parcel_category['image']);
        }
        $parcel_category?->taxVats()->delete();
        $parcel_category->translations()->delete();
        $parcel_category->delete();
        Toastr::success(translate('Deleted successfully'));
        return back();
    }

    public function status(Request $request)
    {
        $parcel_category = $this->parcelCategoryService->findOrFailById($request->id);
        $parcel_category->status = $request->status;
        $parcel_category->save();
        Toastr::success(translate('messages.Parcel category status updated'));
        return back();
    }
}
