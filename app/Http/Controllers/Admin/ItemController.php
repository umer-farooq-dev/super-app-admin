<?php

namespace App\Http\Controllers\Admin;

use App\Events\Store\ProductRequestReviewed;
use App\Traits\Report\ExportRowFormatTrait;
use App\Services\Item\ProductVideoService;
use App\Services\Item\ItemValidation;
use App\Services\Item\ItemBulkService;
use App\Services\Item\VariationService;
use App\Services\Promotion\ItemDiscountService;
use App\Services\Store\StoreCategoryService;
use App\Services\System\BulkSummaryService;
use App\Services\System\BusinessSettingService;
use App\Services\System\CurrencyService;
use App\Services\System\ModuleService;
use App\Services\System\TranslationService;
use App\Services\System\ValidationErrorService;
use App\Services\Zone\ZoneService;
use App\Support\ExportCellLimit;
use App\Support\ExportRows;
use App\Support\SeoMeta;
use App\Support\Storage\FileStorage;
use Modules\TaxModule\Services\SystemTaxSetupService;
use App\Exports\ItemListExport;
use App\Exports\ItemReviewExport;
use App\Exports\StoreItemExport;
use App\Http\Controllers\Controller;
use App\Services\Item\CategoryService;
use App\Services\Item\TagService;
use App\Services\Item\NutritionService;
use App\Services\Item\AllergyService;
use App\Services\Item\GenericNameService;
use App\Models\Allergy;
use App\Models\EcommerceItemDetails;
use App\Models\GenericName;
use App\Models\Item;
use App\Models\PharmacyItemDetails;
use App\Models\Review;
use App\Models\TempProduct;
use App\Scopes\StoreScope;
use App\Services\Item\ItemService;
use App\Services\Item\PharmacyItemService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Item\ReviewService;
use App\Services\Item\TempProductService;
use App\Traits\Report\ExportRowStreamTrait;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Rap2hpoutre\FastExcel\FastExcel;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Admin\Item\PharmacyItemController;
use App\Http\Controllers\Admin\Item\PharmacyStockController;
use App\Traits\Item\PharmacyBranchTrait;
use App\Services\Item\ItemSeoDataService;
use App\Services\Marketing\ItemCampaignService;
use App\Services\Store\StoreService;
use App\Services\Item\CommonConditionService;
use App\Services\Item\BrandService;
use App\Models\Nutrition;
use App\Models\Tag;

class ItemController extends Controller
{
    use PharmacyBranchTrait;
    use ExportRowFormatTrait;

    use ExportRowStreamTrait;

    public function index(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyItemController::class, 'create');
        }

        $categories = app(CategoryService::class)->mainCategories();

        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'];
        $taxVats = $taxData['taxVats'];

        return view('admin-views.product.index', compact('categories', 'productWiseTax', 'taxVats'));
    }

    public function store(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyItemController::class, 'store');
        }

        $validator = app(ItemValidation::class)->store($request);

        if(!isset($request['discount']) || $request['discount'] == null){
            $request['discount'] = 0;
        }

        if ($request['discount_type'] == 'percent') {
            $dis = ($request['price'] / 100) * $request['discount'];
        } else {
            $dis = $request['discount'];
        }

        if ($dis > 0 && $request['price'] <= $dis) {
            $validator->getMessageBag()->add('unit_price', translate('Discount must be less than the unit price'));
        }

        if (($dis > 0 && $request['price'] <= $dis )|| $validator->fails()) {
            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
        }

        $images = [];

        $gallerySourceItem = null;

        if ($request->item_id && $request?->product_gellary == 1) {
            $item_data = app(ItemService::class)->findAnyStoreOrFail($request->item_id);
            $gallerySourceItem = $item_data;
            if (! $request->has('image')) {

                $oldDisk = 'public';
                if ($item_data->storage && count($item_data->storage) > 0) {
                    foreach ($item_data->storage as $value) {
                        if ($value['key'] == 'image') {
                            $oldDisk = $value['value'];
                        }
                    }
                }
                $oldPath = "product/{$item_data->image}";
                $newFileNamethumb = Carbon::now()->toDateString().'-'.uniqid().'.png';
                $newPath = "product/{$newFileNamethumb}";
                $dir = 'product/';
                $newDisk = FileStorage::getDisk();

                try {
                    if ($newDisk == 's3' && $item_data->image) {
                        Storage::disk($newDisk)->put($newPath, Storage::disk($oldDisk)->get($oldPath));
                    } else {
                        if (Storage::disk($oldDisk)->exists($oldPath)) {
                            if (! Storage::disk($newDisk)->exists($dir)) {
                                Storage::disk($newDisk)->makeDirectory($dir);
                            }
                            $fileContents = Storage::disk($oldDisk)->get($oldPath);
                            Storage::disk($newDisk)->put($newPath, $fileContents);
                        }
                    }
                } catch (\Exception $e) {
                    Log::warning('admin.item_controller.store_failed', [
                        'error' => $e->getMessage(),
                        'file' => $e->getFile().':'.$e->getLine(),
                    ]);
                }
            }
            foreach ($item_data->images as $key => $value) {
                if (! in_array(is_array($value) ? $value['img'] : $value, explode(',', $request->removedImageKeys))) {
                    $value = is_array($value) ? $value : ['img' => $value, 'storage' => 'public'];
                    $oldDisk = $value['storage'];
                    $oldPath = "product/{$value['img']}";
                    $newFileName = Carbon::now()->toDateString().'-'.uniqid().'.png';
                    $newPath = "product/{$newFileName}";
                    $dir = 'product/';
                    $newDisk = FileStorage::getDisk();
                    try {
                        if ($newDisk == 's3') {
                            Storage::disk($newDisk)->put($newPath, Storage::disk($oldDisk)->get($oldPath));
                        } else {
                            if (Storage::disk($oldDisk)->exists($oldPath)) {
                                if (! Storage::disk($newDisk)->exists($dir)) {
                                    Storage::disk($newDisk)->makeDirectory($dir);
                                }
                                $fileContents = Storage::disk($oldDisk)->get($oldPath);
                                Storage::disk($newDisk)->put($newPath, $fileContents);
                            }
                        }

                    } catch (\Exception $e) {
                        Log::warning('admin.item_controller.store_failed', [
                            'error' => $e->getMessage(),
                            'file' => $e->getFile().':'.$e->getLine(),
                        ]);
                    }
                    $images[] = ['img' => $newFileName, 'storage' => FileStorage::getDisk()];
                }
            }
        }

        $tag_ids = [];
        if ($request->tags != null) {
            $tags = explode(',', $request->tags);
        }
        if (isset($tags)) {
            $tag_ids = app(TagService::class)->idsForValues($tags);
        }

        $nutrition_ids = [];
        if ($request->nutritions != null) {
            $nutritions = $request->nutritions;
        }
        if (isset($nutritions)) {
            $nutrition_ids = app(NutritionService::class)->idsForValues($nutritions);
        }
        $generic_ids = [];
        if ($request->generic_name != null) {
            $generic_ids = app(GenericNameService::class)->idsForValues($request->generic_name);
        }

        $allergy_ids = [];
        if ($request->allergies != null) {
            $allergies = $request->allergies;
        }
        if (isset($allergies)) {
            $allergy_ids = app(AllergyService::class)->idsForValues($allergies);
        }

        $item = new Item;
        $item->name = $request->name[array_search('default', $request->lang)];

        $category = [];
        if ($request->category_id != null) {
            array_push($category, [
                'id' => $request->category_id,
                'position' => 1,
            ]);
        }
        if ($request->sub_category_id != null) {
            array_push($category, [
                'id' => $request->sub_category_id,
                'position' => 2,
            ]);
        }
        if ($request->sub_sub_category_id != null) {
            array_push($category, [
                'id' => $request->sub_sub_category_id,
                'position' => 3,
            ]);
        }
        $item->category_ids = json_encode($category);
        $item->category_id = $request->sub_category_id ? $request->sub_category_id : $request->category_id;
        $item->store_category_id = $request->filled('store_category_id') ? (int) $request->store_category_id : null;
        $item->description = $request->description[array_search('default', $request->lang)];

        $choice_options = [];
        if ($request->has('choice')) {
            foreach ($request->choice_no as $key => $no) {
                $str = 'choice_options_'.$no;
                if ($request[$str][0] == null) {
                    $validator->getMessageBag()->add('name', translate('messages.Attribute choice option value can not be null'));

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                $temp['name'] = 'choice_'.$no;
                $temp['title'] = $request->choice[$key];
                $temp['options'] = explode(',', implode('|', preg_replace('/\s+/', ' ', $request[$str])));
                array_push($choice_options, $temp);
            }
        }
        $item->choice_options = json_encode($choice_options);
        $variations = [];
        $options = [];
        if ($request->has('choice_no')) {
            foreach ($request->choice_no as $key => $no) {
                $name = 'choice_options_'.$no;
                $my_str = implode('|', $request[$name]);
                array_push($options, explode(',', $my_str));
            }
        }
        $combinations = app(VariationService::class)->combinations($options);
        if (count($combinations[0]) > 0) {
            foreach ($combinations as $key => $combination) {
                $str = '';
                foreach ($combination as $k => $temp) {
                    if ($k > 0) {
                        $str .= '-'.str_replace(' ', '', $temp);
                    } else {
                        $str .= str_replace(' ', '', $temp);
                    }
                }
                $temp = [];
                $temp['type'] = $str;
                $temp['price'] = abs($request['price_'.str_replace('.', '_', $str)]);

                if ($request->discount_type == 'amount' && $temp['price'] < $request->discount) {
                    $validator->getMessageBag()->add('unit_price', translate('Variation price must be greater than discount amount'));

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }

                $temp['stock'] = abs($request['stock_'.str_replace('.', '_', $str)]);
                array_push($variations, $temp);
            }
        }

        if (! empty($request->file('item_images'))) {
            foreach ($request->item_images as $img) {
                $image_name = FileStorage::upload('product/', $img);
                $images[] = ['img' => $image_name, 'storage' => FileStorage::getDisk()];
            }
        }
        $food_variations = [];
        if (isset($request->options)) {
            foreach (array_values($request->options) as $key => $option) {

                $temp_variation['name'] = $option['name'];
                $temp_variation['type'] = $option['type'];
                $temp_variation['min'] = $option['min'] ?? 0;
                $temp_variation['max'] = $option['max'] ?? 0;
                $temp_variation['required'] = $option['required'] ?? 'off';
                if ($option['min'] > 0 && $option['min'] > $option['max']) {
                    $validator->getMessageBag()->add('name', translate('messages.Minimum value can not be greater then maximum value'));

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                if (! isset($option['values'])) {
                    $validator->getMessageBag()->add('name', translate('messages.Please add options for').$option['name']);

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                if ($option['max'] > count($option['values'])) {
                    $validator->getMessageBag()->add('name', translate('messages.Please add more options or change the max value for').$option['name']);

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                $temp_value = [];

                foreach (array_values($option['values']) as $value) {
                    if (isset($value['label'])) {
                        $temp_option['label'] = $value['label'];
                    }
                    $temp_option['optionPrice'] = $value['optionPrice'];
                    array_push($temp_value, $temp_option);
                }
                $temp_variation['values'] = $temp_value;
                array_push($food_variations, $temp_variation);
            }
        }

        $item->food_variations = json_encode($food_variations);
        $item->variations = json_encode($variations);
        $item->price = $request->price;
        $item->image = $request->has('image') ? FileStorage::upload('product/', $request->file('image')) : $newFileNamethumb ?? null;
        $videoData = $this->resolveCreateVideoData($request, $gallerySourceItem);
        $item->video = $videoData['video'];
        $item->video_link = $videoData['video_link'];
        $item->available_time_starts = $request->available_time_starts ?? '00:00:00';
        $item->available_time_ends = $request->available_time_ends ?? '23:59:59';
        $item->discount = $request->discount_type == 'amount' ? $request->discount : $request->discount;
        $item->discount_type = $request->discount_type;
        $item->unit_id = $request->unit;
        $item->attributes = $request->has('attribute_id') ? json_encode($request->attribute_id) : json_encode([]);
        $item->add_ons = $request->has('addon_ids') ? json_encode($request->addon_ids) : json_encode([]);
        $item->store_id = $request->store_id;
        $item->maximum_cart_quantity = $request->maximum_cart_quantity;
        $item->veg = $request->veg ?? 0;
        $item->module_id = Config::get('module.current_module_id');
        $module_type = Config::get('module.current_module_type');
        if ($module_type == 'grocery') {
            $item->organic = $request->organic ?? 0;
        }
        $item->stock = $request->current_stock ?? 0;
        $item->images = $images;
        $item->is_halal = $request->is_halal ?? 0;
        $item->save();
        $item->tags()->sync($tag_ids);
        $item->nutritions()->sync($nutrition_ids);
        $item->allergies()->sync($allergy_ids);
        if ($module_type == 'pharmacy') {
            $item_details = new PharmacyItemDetails;
            $item_details->item_id = $item->id;
            $item_details->common_condition_id = $request->condition_id;
            $item_details->is_basic = $request->basic ?? 0;
            $item_details->is_prescription_required = $request->is_prescription_required ?? 0;
            $item_details->unit_value = $request->unit_value;
            $item_details->manufacturer = $request->manufacturer;
            $item_details->save();
            $item->generic()->sync($generic_ids);
        }
        if (in_array($module_type, ['ecommerce', 'grocery'])) {
            $item_details = new EcommerceItemDetails;
            $item_details->item_id = $item->id;
            $item_details->brand_id = $request->brand_id;
            $item_details->save();
        }

        if (addon_published_status('TaxModule')) {
            $SystemTaxVat = app(SystemTaxSetupService::class)->defaultSetup();
            if ($SystemTaxVat?->tax_type == 'product_wise') {
                foreach ($request['tax_ids'] ?? [] as $tax_id) {
                    app(SystemTaxSetupService::class)->addTaxable(Item::class, $item->id, $SystemTaxVat->id, $tax_id);
                }
            }
        }

        app(TranslationService::class)->addOrUpdate($request, 'name', 'name', 'Item', $item->id, $item->name);
        app(TranslationService::class)->addOrUpdate($request, 'description', 'description', 'Item', $item->id, $item->description);
        if ($module_type == 'ecommerce') {
            $this->addOrUpdateMetaData($request, $item->id);
        }

        return response()->json(['success' => translate('Added successfully')], 200);
    }

    public function view($id)
    {
        if ($this->isPharmacyAdmin($id)) {
            return $this->pharmacy(PharmacyItemController::class, 'view');
        }

        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'];
        $relations = ['translations', 'store.storage', 'store.zone', 'store.module', 'module.translations',
            'category.parent', 'tags', 'nutritions', 'allergies', 'generic', 'unit'];
        $product = app(ItemService::class)->findForViewOrFail($productWiseTax, $relations, $id);

        $reviews = app(ReviewService::class)->reviewsOfItem($id);
        $pending_request = app(TempProductService::class)->pendingRequestIdFor($product->id);

        return view('admin-views.product.view', compact('product', 'reviews', 'productWiseTax', 'pending_request'));
    }

    public function edit(Request $request, $id)
    {
        if ($this->isPharmacyAdmin($id)) {
            return $this->pharmacy(PharmacyItemController::class, 'edit');
        }

        $temp_product = false;
        if ($request->temp_product) {
            $product = app(TempProductService::class)->findForEditOrFail($id);
            $temp_product = true;
        } else {
            $product = app(ItemService::class)->findForEditOrFail($id);
        }
        if (! $product) {
            Toastr::error(translate('No data found'));

            return back();
        }
        $temp = $product->category;
        if ($temp?->position) {
            $sub_category = $temp;
            $category = $temp->loadMissing('parent')->parent;
        } else {
            $category = $temp;
            $sub_category = null;
        }

        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'];
        $taxVats = $taxData['taxVats'];
        $taxVatIds = $productWiseTax ? $product->taxVats()->pluck('tax_id')->toArray() : [];

        $store_categories = app(StoreCategoryService::class)->featureEnabled()
            ? app(StoreCategoryService::class)->activeByPriorityForStore($product->store_id)
            : collect();

        return view('admin-views.product.edit', compact('product', 'sub_category', 'category', 'temp_product', 'productWiseTax', 'taxVats', 'taxVatIds', 'store_categories'));
    }

    public function status(Request $request)
    {
        if ($this->isPharmacyAdmin($request->route('id'))) {
            return $this->pharmacy(PharmacyItemController::class, 'updateStatus');
        }

        $product = app(ItemService::class)->findAnyStoreOrFail($request->id);
        $product->status = $request->status;
        $product->save();
        Toastr::success(translate('messages.Item status updated'));

        return back();
    }

    public function new_tag(Request $request)
    {
        $product = app(ItemService::class)->findAnyStoreOrFail($request->id);
        $product->new_tag = $request->status ? 1 : 0;
        $product->save();
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function update(Request $request, $id)
    {
        if ($this->isPharmacyAdmin($id)) {
            return $this->pharmacy(PharmacyItemController::class, 'update');
        }

        $validator = app(ItemValidation::class)->update($request);

        if(!isset($request['discount']) || $request['discount'] == null){
            $request['discount'] = 0;
        }

        if ($request['discount_type'] == 'percent') {
            $dis = ($request['price'] / 100) * $request['discount'];
        } else {
            $dis = $request['discount'];
        }

        if ($dis > 0 && $request['price'] <= $dis) {
            $validator->getMessageBag()->add('unit_price', translate('Discount must be less than the unit price'));
        }

        if (($dis > 0 && $request['price'] <= $dis )|| $validator->fails()) {
            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
        }

        $item = app(ItemService::class)->findWithCategory($id);
        $oldVideo = $item->video;
        $tempProduct = $item->temp_product;
        $tag_ids = [];
        if ($request->tags != null) {
            $tags = explode(',', $request->tags);
        }
        if (isset($tags)) {
            $tag_ids = app(TagService::class)->idsForValues($tags);
        }
        $nutrition_ids = [];
        if ($request->nutritions != null) {
            $nutritions = $request->nutritions;
        }
        if (isset($nutritions)) {
            $nutrition_ids = app(NutritionService::class)->idsForValues($nutritions);
        }
        $allergy_ids = [];
        if ($request->allergies != null) {
            $allergies = $request->allergies;
        }
        if (isset($allergies)) {
            $allergy_ids = app(AllergyService::class)->idsForValues($allergies);
        }

        $generic_ids = [];
        if ($request->generic_name != null) {
            $generic_ids = app(GenericNameService::class)->idsForValues($request->generic_name);
        }

        $item->name = $request->name[array_search('default', $request->lang)];

        $category = [];
        if ($request->category_id != null) {
            array_push($category, [
                'id' => $request->category_id,
                'position' => 1,
            ]);
        }
        if ($request->sub_category_id != null) {
            array_push($category, [
                'id' => $request->sub_category_id,
                'position' => 2,
            ]);
        }
        if ($request->sub_sub_category_id != null) {
            array_push($category, [
                'id' => $request->sub_sub_category_id,
                'position' => 3,
            ]);
        }

        $images = $item['images'];
        if (! $request?->temp_product) {
            foreach ($item->images as $key => $value) {
                if (in_array(is_array($value) ? $value['img'] : $value, explode(',', $request->removedImageKeys))) {
                    $value = is_array($value) ? $value : ['img' => $value, 'storage' => 'public'];
                    FileStorage::delete('product/', $value['img']);
                    unset($images[$key]);
                }
            }
            $images = array_values($images);
            if ($request->has('item_images')) {
                foreach ($request->item_images as $img) {
                    $image = FileStorage::upload('product/', $img);
                    array_push($images, ['img' => $image, 'storage' => FileStorage::getDisk()]);
                }
            }
        }

        $item->category_id = $request->sub_category_id ? $request->sub_category_id : $request->category_id;
        $item->category_ids = json_encode($category);
        $item->store_category_id = $request->filled('store_category_id') ? (int) $request->store_category_id : null;
        $item->description = $request->description[array_search('default', $request->lang)];

        $choice_options = [];
        if ($request->has('choice')) {
            foreach ($request->choice_no as $key => $no) {
                $str = 'choice_options_'.$no;
                if ($request[$str][0] == null) {
                    $validator->getMessageBag()->add('name', translate('messages.Attribute choice option value can not be null'));

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                $temp['name'] = 'choice_'.$no;
                $temp['title'] = $request->choice[$key];
                $temp['options'] = explode(',', implode('|', preg_replace('/\s+/', ' ', $request[$str])));
                array_push($choice_options, $temp);
            }
        }
        $item->choice_options = $request->has('attribute_id') ? json_encode($choice_options) : json_encode([]);
        $variations = [];
        $options = [];
        if ($request->has('choice_no')) {
            foreach ($request->choice_no as $key => $no) {
                $name = 'choice_options_'.$no;
                $my_str = implode('|', $request[$name]);
                array_push($options, explode(',', $my_str));
            }
        }
        $combinations = app(VariationService::class)->combinations($options);
        if (count($combinations[0]) > 0) {
            foreach ($combinations as $key => $combination) {
                $str = '';
                foreach ($combination as $k => $temp) {
                    if ($k > 0) {
                        $str .= '-'.str_replace(' ', '', $temp);
                    } else {
                        $str .= str_replace(' ', '', $temp);
                    }
                }
                $temp = [];
                $temp['type'] = $str;
                $temp['price'] = abs($request['price_'.str_replace('.', '_', $str)]);

                if ($request->discount_type == 'amount' && $temp['price'] < $request->discount) {
                    $validator->getMessageBag()->add('unit_price', translate('Variation price must be greater than discount amount'));

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                $temp['stock'] = abs($request['stock_'.str_replace('.', '_', $str)]);
                array_push($variations, $temp);
            }
        }

        $food_variations = [];
        if (isset($request->options)) {
            foreach (array_values($request->options) as $key => $option) {
                $temp_variation['name'] = $option['name'];
                $temp_variation['type'] = $option['type'];
                $temp_variation['min'] = $option['min'] ?? 0;
                $temp_variation['max'] = $option['max'] ?? 0;
                if ($option['min'] > 0 && $option['min'] > $option['max']) {
                    $validator->getMessageBag()->add('name', translate('messages.Minimum value can not be greater then maximum value'));

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                if (! isset($option['values'])) {
                    $validator->getMessageBag()->add('name', translate('messages.Please add options for').$option['name']);

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                if ($option['max'] > count($option['values'])) {
                    $validator->getMessageBag()->add('name', translate('messages.Please add more options or change the max value for').$option['name']);

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                $temp_variation['required'] = $option['required'] ?? 'off';
                $temp_value = [];
                foreach (array_values($option['values']) as $value) {
                    if (isset($value['label'])) {
                        $temp_option['label'] = $value['label'];
                    }
                    $temp_option['optionPrice'] = $value['optionPrice'];
                    array_push($temp_value, $temp_option);
                }
                $temp_variation['values'] = $temp_value;
                array_push($food_variations, $temp_variation);
            }
        }
        $slug = Str::slug($request->name[array_search('default', $request->lang)]);
        $item->slug = $item->slug ? $item->slug : "{$slug}{$item->id}";
        $item->food_variations = json_encode($food_variations);
        $item->variations = $request->has('attribute_id') ? json_encode($variations) : json_encode([]);
        $item->price = $request->price;
        $item->image = $request->has('image') ? FileStorage::update('product/', $item->image, $request->file('image')) : $item->image;
        $videoData = $request?->temp_product
            ? $this->resolvePromotedVideoData($request, $tempProduct)
            : $this->resolvePersistedVideoData($request, $item->video, $item->video_link);
        $item->video = $videoData['video'];
        $item->video_link = $videoData['video_link'];
        $item->available_time_starts = $request->available_time_starts ?? '00:00:00';
        $item->available_time_ends = $request->available_time_ends ?? '23:59:59';

        $item->discount = $request->discount;
        $item->discount_type = $request->discount_type;
        $item->unit_id = $request->unit;
        $item->attributes = $request->has('attribute_id') ? json_encode($request->attribute_id) : json_encode([]);
        $item->add_ons = $request->has('addon_ids') ? json_encode($request->addon_ids) : json_encode([]);
        $item->store_id = $request->store_id;
        $item->maximum_cart_quantity = $request->maximum_cart_quantity;
        $item->stock = $request->current_stock ?? 0;
        $item->is_halal = $request->is_halal ?? 0;
        $item->organic = $request->organic ?? 0;
        $item->veg = $request->veg ?? 0;
        $item->images = $images;
        if (app(BusinessSettingService::class)->value('product_approval') && $request?->temp_product) {

            $images = $item->temp_product?->images ?? [];

            if ($request->removedImageKeys) {
                foreach ($images as $key => $value) {
                    if (in_array(is_array($value) ? $value['img'] : $value, explode(',', $request->removedImageKeys))) {
                        unset($images[$key]);
                    }
                }
                $images = array_values($images);
            }

            foreach ($images as $k => $value) {
                $value = is_array($value) ? $value : ['img' => $value, 'storage' => 'public'];
                $oldDisk = $value['storage'];
                $oldPath = "product/{$value['img']}";
                $newFileName = Carbon::now()->toDateString().'-'.uniqid().'.png';
                $newPath = "product/{$newFileName}";
                $dir = 'product/';
                $newDisk = FileStorage::getDisk();
                try {
                    if (Storage::disk($oldDisk)->exists($oldPath)) {
                        if (! Storage::disk($newDisk)->exists($dir)) {
                            Storage::disk($newDisk)->makeDirectory($dir);
                        }
                        $fileContents = Storage::disk($oldDisk)->get($oldPath);
                        Storage::disk($newDisk)->put($newPath, $fileContents);
                        unset($images[$k]);
                    }
                } catch (\Exception $e) {
                    Log::warning('admin.item_controller.update_failed', [
                        'error' => $e->getMessage(),
                        'file' => $e->getFile().':'.$e->getLine(),
                    ]);
                }
                $images[] = ['img' => $newFileName, 'storage' => FileStorage::getDisk()];
            }

            $images = array_values($images);

            if ($request->has('item_images')) {
                foreach ($request->item_images as $img) {
                    $image = FileStorage::upload('product/', $img);
                    array_push($images, ['img' => $image, 'storage' => FileStorage::getDisk()]);
                }
            }

            $item->images = $images;

            $item->temp_product?->translations()->delete();
            $item?->pharmacy_item_details()?->delete();
            if ($item->module->module_type == 'pharmacy') {
                app(ItemService::class)->adoptTempPharmacyDetails($item->temp_product?->id, $item->id);
            }
            $item->temp_product?->taxVats()->delete();
            if ($item->module->module_type == 'ecommerce') {
                $itemSeo = app(ItemSeoDataService::class)->findByTempItemId($item);
                if ($itemSeo) {
                    if ($item->seoData) {
                        $item->seoData->delete();
                    }
                    $itemSeo->item_id = $item->id;
                    $itemSeo->temp_item_id = null;
                    $itemSeo->save();
                }
            }
            $item->temp_product?->seoData()->delete();

            $item->temp_product?->delete();
            $item->is_approved = 1;
            try {
                if ($item->store) {
                    ProductRequestReviewed::dispatch($item->store, approved: true, itemId: $item->id);
                }
            } catch (\Exception $e) {
                Log::error('admin.item_controller.update_failed', [
                    'error' => $e->getMessage(),
                    'file' => $e->getFile().':'.$e->getLine(),
                ]);
            }
        }
        $item->save();
        if ($oldVideo && $oldVideo !== $item->video) {
            FileStorage::delete('product/', $oldVideo);
        }
        if ($request?->temp_product && $tempProduct?->video && $tempProduct->video !== $item->video) {
            FileStorage::delete('product/', $tempProduct->video);
        }
        $item->tags()->sync($tag_ids);
        $item->nutritions()->sync($nutrition_ids);
        $item->allergies()->sync($allergy_ids);
        if ($item->module->module_type == 'pharmacy') {
            $item->generic()->sync($generic_ids);
            app(ItemService::class)->savePharmacyDetails($item->id, [
                    'common_condition_id' => $request->condition_id,
                    'is_basic' => $request->basic ?? 0,
                    'is_prescription_required' => $request->is_prescription_required ?? 0,
                    'unit_value' => $request->unit_value,
                    'manufacturer' => $request->manufacturer,
                ]);
        }
        if (in_array($item->module->module_type, ['ecommerce', 'grocery'])) {
            app(ItemService::class)->saveItemBrand($item->id, $request->brand_id);
        }

        if (addon_published_status('TaxModule')) {
            $taxVatIds = $item->taxVats()->pluck('tax_id')->toArray() ?? [];
            $newTaxVatIds = array_map('intval', $request['tax_ids'] ?? []);
            sort($newTaxVatIds);
            sort($taxVatIds);
            if ($newTaxVatIds != $taxVatIds) {
                $item->taxVats()->delete();
                $SystemTaxVat = app(SystemTaxSetupService::class)->defaultSetup();
                if ($SystemTaxVat?->tax_type == 'product_wise') {
                    foreach ($request['tax_ids'] ?? [] as $tax_id) {
                        app(SystemTaxSetupService::class)->addTaxable(Item::class, $item->id, $SystemTaxVat->id, $tax_id);
                    }
                }
            }
        }

        app(TranslationService::class)->addOrUpdate($request, 'name', 'name', 'Item', $item->id, $item->name);
        app(TranslationService::class)->addOrUpdate($request, 'description', 'description', 'Item', $item->id, $item->description);
        if ($item->module->module_type == 'ecommerce') {
            $this->addOrUpdateMetaData($request, $item->id);
        }

        return response()->json(['success' => translate('Updated successfully')], 200);
    }

    public function delete(Request $request)
    {
        if ($this->isPharmacyAdmin($request->route('id'))) {
            return $this->pharmacy(PharmacyItemController::class, 'delete');
        }

        if ($request?->temp_product) {
            $product = app(TempProductService::class)->findAnyOrNull($request->id);
        } else {
            $product = app(ItemService::class)->findForDeleteOrNull($request);
            if ($product?->temp_product?->video) {
                FileStorage::delete('product/', $product->temp_product->video);
            }
            $product?->temp_product?->translations()?->delete();
            $product?->temp_product()?->delete();
            $product?->carts()?->delete();
        }
        if ($product->image) {
            FileStorage::delete('product/', $product['image']);
        }
        if ($product->video) {
            FileStorage::delete('product/', $product['video']);
        }
        foreach ($product->images as $value) {
            $value = is_array($value) ? $value : ['img' => $value, 'storage' => 'public'];
            FileStorage::delete('product/', $value['img']);
        }
        $product?->translations()->delete();
        $product?->taxVats()->delete();

        $product->delete();
        Toastr::success(translate('Deleted successfully'));

        if ($request->boolean('from_detail')) {
            return redirect()->route('admin.item.list');
        }

        return back();
    }

    public function variant_combination(Request $request)
    {
        $options = [];
        $price = $request->price;
        $product_name = $request->name;

        if ($request->has('choice_no')) {
            foreach ($request->choice_no as $key => $no) {
                $name = 'choice_options_'.$no;
                $my_str = implode('', $request[$name]);
                array_push($options, explode(',', $my_str));
            }
        }

        $result = [[]];
        foreach ($options as $property => $property_values) {
            $tmp = [];
            foreach ($result as $result_item) {
                foreach ($property_values as $property_value) {
                    $tmp[] = array_merge($result_item, [$property => $property_value]);
                }
            }
            $result = $tmp;
        }

        $data = [];
        foreach ($result as $combination) {
            $str = '';
            foreach ($combination as $key => $item) {
                if ($key > 0) {
                    $str .= '-'.str_replace(' ', '', $item);
                } else {
                    $str .= str_replace(' ', '', $item);
                }
            }

            $price_field = 'price_'.$str;
            $stock_field = 'stock_'.$str;
            $item_price = $request->input($price_field);
            $item_stock = $request->input($stock_field);

            $data[] = [
                'name' => $str,
                'price' => $item_price ?? $price,
                'stock' => $item_stock ?? 1,
            ];
        }
        $combinations = $result;
        $stock = $request->stock == 'true' ? true : false;

        return response()->json([
            'view' => view('admin-views.product.partials._variant-combinations', compact('combinations', 'price', 'product_name', 'stock', 'data'))->render(),
            'length' => count($combinations),
            'stock' => $stock,
            'combinations' => $combinations,
        ]);
    }

    public function variant_price(Request $request)
    {
        if ($request->item_type == 'item') {
            $product = app(ItemService::class)->findAnyStore($request->id);
        } else {
            $product = app(ItemCampaignService::class)->findCampaign($request);
        }
        if (isset($product->module_id) && $product->module->module_type == 'food' && $product->food_variations) {
            $price = $product->price;
            $addon_price = 0;
            if ($request['addon_id']) {
                foreach ($request['addon_id'] as $id) {
                    $addon_price += $request['addon-price'.$id] * $request['addon-quantity'.$id];
                }
            }
            $product_variations = json_decode($product->food_variations, true);
            if ($request->variations && $product_variations && count($product_variations)) {

                $price += app(VariationService::class)->foodVariationPrice($product_variations, $request->variations);
                $price -= app(ItemDiscountService::class)->productDiscount($product, $price, $product->store)['discount_amount'];
            } else {
                $price = $product->price - app(ItemDiscountService::class)->productDiscount($product, $product->price, $product->store)['discount_amount'];
            }
        } else {
            $str = '';
            $quantity = 0;
            $price = 0;
            $addon_price = 0;

            foreach (json_decode($product->choice_options) as $key => $choice) {
                if ($str != null) {
                    $str .= '-'.str_replace(' ', '', $request[$choice->name]);
                } else {
                    $str .= str_replace(' ', '', $request[$choice->name]);
                }
            }

            if ($request['addon_id']) {
                foreach ($request['addon_id'] as $id) {
                    $addon_price += $request['addon-price'.$id] * $request['addon-quantity'.$id];
                }
            }

            if ($str != null) {
                $count = count(json_decode($product->variations));
                for ($i = 0; $i < $count; $i++) {
                    if (json_decode($product->variations)[$i]->type == $str) {
                        $price = json_decode($product->variations)[$i]->price - app(ItemDiscountService::class)->productDiscount($product, json_decode($product->variations)[$i]->price, $product->store)['discount_amount'];
                    }
                }
            } else {
                $price = $product->price - app(ItemDiscountService::class)->productDiscount($product, $product->price, $product->store)['discount_amount'];
            }
        }

        return ['price' => app(CurrencyService::class)->format(($price * $request->quantity) + $addon_price)];
    }

    public function get_categories(Request $request)
    {
        $key = explode(' ', $request['q'] ?? '');
        $cat = app(CategoryService::class)->pickerCategories($request, $key);

        return response()->json($cat);
    }

    /**
     * Ceiling on the ajax item pickers.
     *
     * Both build <option> markup for a server-rendered select, so the response size is bounded
     * by what a browser can take, not by the query. Unbounded, get_items() hydrated every item
     * in the catalogue with its store and exhausted 512MB before responding. Ids already
     * selected are fetched separately and always included, so editing a record can never lose
     * its own selection to the cap.
     */
    private const ITEM_PICKER_LIMIT = 1000;

    public function get_items(Request $request)
    {
        $selectedIds = array_values(array_filter(array_map('intval', (array) $request->data)));

        $itemQuery = fn () => app(ItemService::class)->itemSearchQuery($request);

        $items = ($selectedIds ? $itemQuery()->whereIn('items.id', $selectedIds)->get() : collect())
            ->concat(
                $itemQuery()
                    ->when($selectedIds, fn ($q) => $q->whereNotIn('items.id', $selectedIds))
                    ->limit(self::ITEM_PICKER_LIMIT)
                    ->get()
            );

        $selected = $request->data ? array_flip(array_map('strval', (array) $request->data)) : [];

        $options = [];
        if ($items->isNotEmpty() && ! $request->data) {
            $options[] = '<option value="0" disabled selected>'.translate('Select').'</option>';
        }

        foreach ($items as $row) {
            $options[] = '<option value="'.$row->id.'" '
                .(isset($selected[(string) $row->id]) ? 'selected ' : '')
                .'>'.e($row->name).' ('.e($row->store?->name ?? '').')</option>';
        }

        return response()->json([
            'options' => implode('', $options),
        ]);
    }

    public function get_items_flashsale(Request $request)
    {
        // Bounded the same way as get_items() -- see ITEM_PICKER_LIMIT.
        $chosenIds = array_values(array_filter(array_map('intval', (array) $request->data)));

        $itemQuery = fn () => app(ItemService::class)->flashSaleItemSearchQuery($request);

        $items = ($chosenIds ? $itemQuery()->whereIn('items.id', $chosenIds)->get() : collect())
            ->concat(
                $itemQuery()
                    ->when($chosenIds, fn ($q) => $q->whereNotIn('items.id', $chosenIds))
                    ->limit(self::ITEM_PICKER_LIMIT)
                    ->get()
            );

        $selectedIds = $request->data ? array_flip(array_map('strval', (array) $request->data)) : [];

        $options = [];
        if ($items->isNotEmpty() && ! $request->data) {
            $options[] = '<option value="0" disabled selected>'.translate('Select').'</option>';
        }

        foreach ($items as $row) {
            $storeName = $row->store?->name ?? '';

            $options[] = '<option value="'.e($row->id).'" '
                .(isset($selectedIds[(string) $row->id]) ? 'selected' : '').'>'
                .e($row->name).' ('.translate('stock') . ':'.' '.e($row->stock ?? 0).')'
                .($storeName ? ' ('.e($storeName).')' : '')
                .'</option>';
        }

        return response()->json([
            'options' => implode('', $options),
        ]);
    }

    public function list(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyItemController::class, 'index');
        }

        $item_service = app(ItemService::class);
        $filters = $item_service->adminListFilters(array_merge($request->all(), ['module_id' => Config::get('module.current_module_id')]));
        $productWiseTax = app(SystemTaxSetupService::class)->getTaxSystemType(getTaxVatList: false)['productWiseTax'];

        $items = $item_service->adminList($filters, ['page' => $request['page']], $productWiseTax);
        $summary = $item_service->adminListSummary($filters);
        $filter_count = $item_service->adminListFilterCount($filters);

        $store = $filters['store_id'] ? app(StoreService::class)->findWithConfigOrFail($filters['store_id']) : null;
        $category = $filters['category_id'] ? app(CategoryService::class)->findOrFailForFilter($filters['category_id']) : null;
        $sub_category = $filters['sub_category_id'] ? app(CategoryService::class)->findOrFailForFilter($filters['sub_category_id']) : null;
        $condition = $filters['condition_id'] ? app(CommonConditionService::class)->findOrFailById($filters['condition_id']) : null;
        $brand = $filters['brand_id'] ? app(BrandService::class)->findOrFailById($filters['brand_id']) : null;

        $store_categories = (app(StoreCategoryService::class)->featureEnabled() && $filters['store_id'])
            ? app(StoreCategoryService::class)->activeByPriorityForStore($filters['store_id'])
            : collect();

        $pending_requests = app(BusinessSettingService::class)->value('product_approval')
            ? app(TempProductService::class)->countInCurrentModule()
            : 0;

        return view('admin-views.product.list', compact('items', 'summary', 'filters', 'filter_count', 'store', 'category', 'sub_category', 'condition', 'brand', 'productWiseTax', 'store_categories', 'pending_requests'));
    }

    public function remove_image(Request $request)
    {

        if ($request?->temp_product) {
            $item = app(TempProductService::class)->findAnyOrNull($request['id']);
        } else {
            $item = app(ItemService::class)->findAnyStore($request['id']);
        }

        if (!$item) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $array = [];
        if (count($item['images']) < 2) {
            Toastr::warning(translate('You cannot delete all images!'));

            return back();
        }

        FileStorage::delete('product/', $request['name']);

        foreach ($item['images'] as $image) {
            if (is_array($image)) {
                if ($image['img'] != $request['name']) {
                    array_push($array, $image);
                }
            } else {
                if ($image != $request['name']) {
                    array_push($array, $image);
                }
            }
        }

        if ($request?->temp_product) {
            app(TempProductService::class)->updateImagesById($request, $array);
        } else {
            app(ItemService::class)->updateImagesById($request, $array);
        }
        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function review_list(Request $request)
    {
        $review_service = app(ReviewService::class);
        $filters = $review_service->adminFilters(array_merge($request->all(), [
            'module_id' => Config::get('module.current_module_id'),
            'is_pharmacy' => Config::get('module.current_module_type') === 'pharmacy',
        ]));
        $reviews = $review_service->adminList($filters, ['page' => $request['page']]);
        $summary = $review_service->adminSummary($filters);
        $filter_count = $review_service->adminFilterCount($filters);

        $is_pharmacy = Config::get('module.current_module_type') === 'pharmacy';

        return view('admin-views.product.reviews-list', compact('is_pharmacy', 'reviews', 'summary', 'filters', 'filter_count'));
    }

    public function reviews_status(Request $request)
    {
        $review = app(ReviewService::class)->findReview($request->id);
        $review->status = $request->status;
        $review->save();

        if (Config::get('module.current_module_type') === 'pharmacy') {
            app(ReviewService::class)->syncStoreRating($review);
        }

        Toastr::success(translate('messages.Review visibility updated'));

        return back();
    }

    public function reviews_export(Request $request)
    {
        $review_service = app(ReviewService::class);
        $filters = $review_service->adminFilters(array_merge($request->all(), [
            'module_id' => Config::get('module.current_module_id'),
            'is_pharmacy' => Config::get('module.current_module_type') === 'pharmacy',
        ]));
        $reviews = $review_service->adminExportQuery($filters);

        $data_count = (clone $reviews)->count();

        $data = [
            'data' => $this->streamExportRows($reviews),
            'data_count' => $data_count,
            'search' => $request['search'] ?? null,
            'is_pharmacy' => Config::get('module.current_module_type') === 'pharmacy',
        ];
        $typ = 'Item';
        if (Config::get('module.current_module_type') == 'food') {
            $typ = 'Food';
        }
        if ($request->type == 'csv') {
            return Excel::download(new ItemReviewExport($data), $typ.'Review.csv');
        }

        return Excel::download(new ItemReviewExport($data), $typ.'Review.xlsx');
    }

    public function item_wise_reviews_export(Request $request)
    {
        $reviews = app(ReviewService::class)->reviewsOfItemForExport($request);
        $Item = app(ItemService::class)->categoryIdsOf($request);
        $data = [
            'type' => 'single',
            'category' => app(CategoryService::class)->nameFromJson($Item),
            'data' => $reviews,
            'search' => $request['search'] ?? null,
            'store' => $request['store'] ?? null,
        ];
        $typ = 'ItemWise';
        if (Config::get('module.current_module_type') == 'food') {
            $typ = 'FoodWise';
        }
        if ($request->type == 'csv') {
            return Excel::download(new ItemReviewExport($data), $typ.'Review.csv');
        }

        return Excel::download(new ItemReviewExport($data), $typ.'Review.xlsx');
    }

    public function bulk_import_index()
    {
        $module_type = Config::get('module.current_module_type');

        if ($module_type === 'pharmacy') {
            return view('admin-views.product.bulk-import', ['module_type' => $module_type, 'summary' => app(PharmacyItemService::class)->bulkSummary((int) Config::get('module.current_module_id'))]);
        }
        $summary = app(BulkSummaryService::class)->forQuery(app(ItemService::class)->moduleItemQuery());

        return view('admin-views.product.bulk-import', compact('module_type', 'summary'));
    }

    public function bulk_import_data(Request $request)
    {
        $request->validate([
            'products_file' => 'required|max:'.(MAX_FILE_SIZE * 1024),
        ]);
        $module_id = Config::get('module.current_module_id');
        $module_type = Config::get('module.current_module_type');

        try {
            $collections = (new FastExcel)->import($request->file('products_file'));
        } catch (\Exception $exception) {
            Toastr::error(translate('messages.You have uploaded a wrong format file'));

            return back();
        }

        if ($module_type === 'pharmacy') {
            $result = app(PharmacyItemService::class)->bulkImport((int) $module_id, collect($collections), $request->button !== 'import');
            isset($result['error']) ? Toastr::error($result['error']) : Toastr::success($result['count'].' '.$result['message']);

            return back();
        }
        if ($request->button == 'import') {
            $data = [];
            try {
                foreach ($collections as $collection) {
                    if ($collection['Id'] === '' || $collection['Name'] === '' || $collection['CategoryId'] === '' || $collection['SubCategoryId'] === '' || $collection['Price'] === '' || $collection['StoreId'] === '' || $collection['ModuleId'] === '' || $collection['Discount'] === '' || $collection['DiscountType'] === '') {
                        Toastr::error(translate('messages.Please fill all required fields'));

                        return back();
                    }
                    if (isset($collection['Price']) && ($collection['Price'] < 0)) {
                        Toastr::error(translate('Price cannot be negative for item ID :id.', ['id' => $collection['Id']]));

                        return back();
                    }
                    if (isset($collection['Discount']) && ($collection['Discount'] < 0)) {
                        Toastr::error(translate('Discount cannot be negative for item ID :id.', ['id' => $collection['Id']]));

                        return back();
                    }
                    if (data_get($collection, 'Image') != '' && strlen(data_get($collection, 'Image')) > 30) {
                        Toastr::error(translate('Image name is too long for item ID :id. Keep it within 30 characters.', ['id' => $collection['Id']]));

                        return back();
                    }
                    try {
                        $t1 = Carbon::parse($collection['AvailableTimeStarts']);
                        $t2 = Carbon::parse($collection['AvailableTimeEnds']);
                        if ($t1->gt($t2)) {
                            Toastr::error(translate('messages.AvailableTimeEnds must be greater then AvailableTimeStarts on id').' '.$collection['Id']);

                            return back();
                        }
                    } catch (\Exception $e) {
                        info(["line___{$e->getLine()}", $e->getMessage()]);
                        Toastr::error(translate('messages.Invalid AvailableTimeEnds or AvailableTimeStarts on id').' '.$collection['Id']);

                        return back();
                    }
                    array_push($data, [
                        'name' => $collection['Name'],
                        'description' => $collection['Description'],
                        'image' => $collection['Image'],
                        'images' => $collection['Images'] ?? json_encode([]),
                        'category_id' => $collection['SubCategoryId'] ? $collection['SubCategoryId'] : $collection['CategoryId'],
                        'category_ids' => json_encode([['id' => $collection['CategoryId'], 'position' => 1], ['id' => $collection['SubCategoryId'], 'position' => 2]]),
                        'unit_id' => is_int($collection['UnitId']) ? $collection['UnitId'] : null,
                        'stock' => is_numeric($collection['Stock']) ? abs($collection['Stock']) : 0,
                        'price' => $collection['Price'],
                        'discount' => $collection['Discount'],
                        'discount_type' => $collection['DiscountType'],
                        'available_time_starts' => $collection['AvailableTimeStarts'] ?? '00:00:00',
                        'available_time_ends' => $collection['AvailableTimeEnds'] ?? '23:59:59',
                        'variations' => $module_type == 'food' ? json_encode([]) : $collection['Variations'] ?? json_encode([]),
                        'choice_options' => $module_type == 'food' ? json_encode([]) : $collection['ChoiceOptions'] ?? json_encode([]),
                        'food_variations' => $module_type == 'food' ? $collection['Variations'] ?? json_encode([]) : json_encode([]),
                        'add_ons' => $collection['AddOns'] ? ($collection['AddOns'] == '' ? json_encode([]) : $collection['AddOns']) : json_encode([]),
                        'attributes' => $collection['Attributes'] ? ($collection['Attributes'] == '' ? json_encode([]) : $collection['Attributes']) : json_encode([]),
                        'store_id' => $collection['StoreId'],
                        'module_id' => $module_id,
                        'status' => $collection['Status'] == 'active' ? 1 : 0,
                        'veg' => $collection['Veg'] == 'yes' ? 1 : 0,
                        'recommended' => ($collection['Recommended'] ?? 'no') == 'yes' ? 1 : 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } catch (\Exception $e) {
                info(["line___{$e->getLine()}", $e->getMessage()]);
                Toastr::error($e->getMessage());

                return back();
            }
            try {
                app(ItemBulkService::class)->insertImported($data, $collections, $module_type);
            } catch (\Exception $e) {
                info(["line___{$e->getLine()}", $e->getMessage()]);
                Toastr::error($e->getMessage());

                return back();
            }
            Toastr::success(translate('messages.Product imported successfully'));

            return back();
        }
        $data = [];
        try {
            foreach ($collections as $collection) {
                if ($collection['Id'] === '' || $collection['Name'] === '' || $collection['CategoryId'] === '' || $collection['SubCategoryId'] === '' || $collection['Price'] === '' || $collection['StoreId'] === '' || $collection['ModuleId'] === '' || $collection['Discount'] === '' || $collection['DiscountType'] === '') {
                    Toastr::error(translate('messages.Please fill all required fields'));

                    return back();
                }
                if (isset($collection['Price']) && ($collection['Price'] < 0)) {
                    Toastr::error(translate('Price cannot be negative for item ID :id.', ['id' => $collection['Id']]));

                    return back();
                }
                if (isset($collection['Discount']) && ($collection['Discount'] < 0)) {
                    Toastr::error(translate('Discount cannot be negative for item ID :id.', ['id' => $collection['Id']]));

                    return back();
                }
                if (isset($collection['Discount']) && ($collection['Discount'] > 100)) {
                    Toastr::error(translate('Discount cannot be more than 100% for item ID :id.', ['id' => $collection['Id']]));

                    return back();
                }
                if (data_get($collection, 'Image') != '' && strlen(data_get($collection, 'Image')) > 30) {
                    Toastr::error(translate('Image name is too long for item ID :id. Keep it within 30 characters.', ['id' => $collection['Id']]));

                    return back();
                }
                try {
                    $t1 = Carbon::parse($collection['AvailableTimeStarts']);
                    $t2 = Carbon::parse($collection['AvailableTimeEnds']);
                    if ($t1->gt($t2)) {
                        Toastr::error(translate('messages.AvailableTimeEnds must be greater then AvailableTimeStarts on id').' '.$collection['Id']);

                        return back();
                    }
                } catch (\Exception $e) {
                    info(["line___{$e->getLine()}", $e->getMessage()]);
                    Toastr::error(translate('messages.Invalid AvailableTimeEnds or AvailableTimeStarts on id').' '.$collection['Id']);

                    return back();
                }
                array_push($data, [
                    'id' => $collection['Id'],
                    'name' => $collection['Name'],
                    'description' => $collection['Description'],
                    'image' => $collection['Image'],
                    'images' => $collection['Images'] ?? json_encode([]),
                    'category_id' => $collection['SubCategoryId'] ? $collection['SubCategoryId'] : $collection['CategoryId'],
                    'category_ids' => json_encode([['id' => $collection['CategoryId'], 'position' => 1], ['id' => $collection['SubCategoryId'], 'position' => 2]]),
                    'unit_id' => is_int($collection['UnitId']) ? $collection['UnitId'] : null,
                    'stock' => is_numeric($collection['Stock']) ? abs($collection['Stock']) : 0,
                    'price' => $collection['Price'],
                    'discount' => $collection['Discount'],
                    'discount_type' => $collection['DiscountType'],
                    'available_time_starts' => $collection['AvailableTimeStarts'] ?? '00:00:00',
                    'available_time_ends' => $collection['AvailableTimeEnds'] ?? '23:59:59',
                    'variations' => $module_type == 'food' ? json_encode([]) : $collection['Variations'] ?? json_encode([]),
                    'choice_options' => $module_type == 'food' ? json_encode([]) : $collection['ChoiceOptions'] ?? json_encode([]),
                    'food_variations' => $module_type == 'food' ? $collection['Variations'] ?? json_encode([]) : json_encode([]),
                    'add_ons' => $collection['AddOns'] ? ($collection['AddOns'] == '' ? json_encode([]) : $collection['AddOns']) : json_encode([]),
                    'attributes' => $collection['Attributes'] ? ($collection['Attributes'] == '' ? json_encode([]) : $collection['Attributes']) : json_encode([]),
                    'store_id' => $collection['StoreId'],
                    'module_id' => $module_id,
                    'status' => $collection['Status'] == 'active' ? 1 : 0,
                    'veg' => $collection['Veg'] == 'yes' ? 1 : 0,
                    ...(isset($collection['Recommended']) ? ['recommended' => $collection['Recommended'] == 'yes' ? 1 : 0] : []),
                    'updated_at' => now(),
                ]);
            }
            $id = $collections->pluck('Id')->toArray();
            if (app(ItemService::class)->noneOfIdsExist($id)) {
                Toastr::error(translate('messages.Item doesnt exist at the database'));

                return back();
            }
        } catch (\Exception $e) {
            info(["line___{$e->getLine()}", $e->getMessage()]);
            Toastr::error($e->getMessage());

            return back();
        }
        try {
            app(ItemBulkService::class)->updateImported($data, $collections, $module_type);
        } catch (\Exception $e) {
            info(["line___{$e->getLine()}", $e->getMessage()]);
            Toastr::error($e->getMessage());

            return back();
        }
        Toastr::success(translate('messages.Product imported successfully'));

        return back();
    }

    public function bulk_export_index()
    {
        if (Config::get('module.current_module_type') === 'pharmacy') {
            return view('admin-views.product.bulk-export', ['summary' => app(PharmacyItemService::class)->bulkSummary((int) Config::get('module.current_module_id'))]);
        }

        return view('admin-views.product.bulk-export', [
            'summary' => app(BulkSummaryService::class)->forQuery(app(ItemService::class)->moduleItemQuery()),
        ]);
    }

    public function bulk_export_data(Request $request)
    {
        $request->validate([
            'type' => 'required',
            'start_id' => 'required_if:type,id_wise',
            'end_id' => 'required_if:type,id_wise',
            'from_date' => 'required_if:type,date_wise',
            'to_date' => 'required_if:type,date_wise',
        ]);

        if (Config::get('module.current_module_type') === 'pharmacy') {
            $rows = app(PharmacyItemService::class)->bulkExportRows((int) Config::get('module.current_module_id'), $request->all());

            if ($overflow = ExportCellLimit::firstOverflow($rows)) {
                Toastr::error(ExportCellLimit::message($overflow));

                return back();
            }

            return (new FastExcel($rows))->download('Medicines.xlsx');
        }
        $module_type = Config::get('module.current_module_type');
        $products = app(ItemService::class)->itemsForBulkExport($request);

        $rows = self::formatExportItems(ExportRows::generate($products), $module_type);

        if ($overflow = ExportCellLimit::firstOverflow($rows)) {
            Toastr::error(ExportCellLimit::message($overflow));

            return back();
        }

        return (new FastExcel($rows))->download('Items.xlsx');
    }

    public function get_variations(Request $request)
    {
        $product = app(ItemService::class)->findAnyStore($request['id']);

        if (! $product) {
            return response()->json(['errors' => [['code' => 'item', 'message' => translate('No data found')]]], 404);
        }

        return response()->json([
            'view' => view('admin-views.product.partials._get_stock_data', compact('product'))->render(),
        ]);
    }

    public function get_stock(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyStockController::class, 'edit');
        }

        $product = app(ItemService::class)->findAnyStore($request['id']);

        if (! $product) {
            return response()->json(['errors' => [['code' => 'item', 'message' => translate('No data found')]]], 404);
        }

        return response()->json([
            'view' => view('admin-views.product.partials._get_stock_data', compact('product'))->render(),
        ]);
    }

    public function stock_update(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyStockController::class, 'update');
        }

        $variations = [];
        $stock_count = $request['current_stock'];
        if ($request->has('type')) {
            foreach ($request['type'] as $key => $str) {
                $item = [];
                $item['type'] = $str;
                $item['price'] = abs($request['price_'.$key.'_'.str_replace('.', '_', $str)]);
                $item['stock'] = abs($request['stock_'.$key.'_'.str_replace('.', '_', $str)]);
                array_push($variations, $item);
            }
        }

        $product = app(ItemService::class)->findAnyStore($request['product_id']);

        $product->stock = $stock_count ?? 0;
        $product->variations = json_encode($variations);
        $product->save();
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function search_vendor(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
        if ($request->has('store_id')) {

            $foods = app(ItemService::class)->vendorItemSearch($request, $key);

            return response()->json([
                'count' => count($foods),
                'view' => view('admin-views.vendor.view.partials._product', compact('foods'))->render(),
            ]);
        }
        $foods = app(ItemService::class)->vendorItemSearchByKey($key);

        return response()->json([
            'count' => count($foods),
            'view' => view('admin-views.vendor.view.partials._product', compact('foods'))->render(),
        ]);
    }

    private function storeExportItems(Request $request)
    {
        $key = explode(' ', request()->search ?? '');
        $model = app('\\App\\Models\\Item');
        if ($request?->table && $request?->table == 'TempProduct') {
            $model = app('\\App\\Models\\TempProduct');
        }

        $foods = $model->withoutGlobalScope(StoreScope::class)->where('store_id', $request->store_id)
            ->when(request()->search, function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->where('name', 'like', "%{$value}%");
                    }
                });
            })
            ->when($request?->sub_tab == 'active-items', function ($q) {
                $q->where('status', 1);
            })
            ->when($request?->sub_tab == 'inactive-items', function ($q) {
                $q->where('status', 0);
            })
            ->when($request?->sub_tab == 'pending-items', function ($q) {
                $q->where('is_rejected', 0);
            })
            ->when($request?->sub_tab == 'rejected-items', function ($q) {
                $q->where('is_rejected', 1);
            })
            ->latest()->get();

        return $foods;
    }

    public function store_item_export(Request $request)
    {
        $foods = $this->storeExportItems($request);

        $store = app(StoreService::class)->nameAndZoneOfStore($request);

        if (!$store) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $typ = 'Item';
        if (Config::get('module.current_module_type') == 'food') {
            $typ = 'Food';
        }

        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'];
        $data = [
            'sub_tab' => $request?->sub_tab,
            'data' => $foods,
            'search' => $request['search'] ?? null,
            'zone' => app(ZoneService::class)->getNamesByIds($store->zone_id),
            'store_name' => $store->name,
            'productWiseTax' => $productWiseTax,
        ];
        if ($request->type == 'csv') {
            return Excel::download(new StoreItemExport($data), $typ.'List.csv');
        }

        return Excel::download(new StoreItemExport($data), $typ.'List.xlsx');

    }

    public function export(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyItemController::class, 'exportList');
        }

        $store_id = $request->query('store_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $sub_category_id = $request->query('sub_category_id', 'all');
        $zone_id = $request->query('zone_id', 'all');
        $filter = $request->query('filter', 'all');
        $from = $request->query('from');
        $to = $request->query('to');

        $type = $request->query('type', 'all');

        if ($request?->table && $request?->table == 'TempProduct') {
            $temp_product_service = app(TempProductService::class);
            $approval_filters = $temp_product_service->adminApprovalFilters(array_merge($request->all(), ['module_id' => Config::get('module.current_module_id')]));
            $item = $temp_product_service->adminApprovalExportQuery($approval_filters);

            $store_id = $approval_filters['store_id'] ?? 'all';
            $category_id = $approval_filters['category_id'] ?? 'all';
            $zone_id = $approval_filters['zone_id'] ?? 'all';
            $from = $approval_filters['from_date'];
            $to = $approval_filters['to_date'];
            $filter = count($approval_filters['status']) === 1 ? $approval_filters['status'][0] : ($from && $to ? 'custom' : 'all');
        } else {
            $item_service = app(ItemService::class);
            $item = $item_service->adminListExportQuery(
                $item_service->adminListFilters(array_merge($request->all(), ['module_id' => Config::get('module.current_module_id')]))
            );
        }

        $item_count = (clone $item)->count();
        $item = $this->streamExportRows($item);

        $format_type = 'Item';
        if (Config::get('module.current_module_type') == 'food') {
            $format_type = 'Food';
        }

        $taxData = app(SystemTaxSetupService::class)->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'];

        $data = [
            'table' => $request?->table,
            'data' => $item,
            'data_count' => $item_count,
            'search' => $request['search'] ?? null,
            'store' => $store_id != 'all' ? app(StoreService::class)->nameOfStoreOrFail($store_id) : null,
            'category' => $category_id != 'all' ? app(CategoryService::class)->findOrFailForFilter($category_id)?->name : null,
            'module_name' => app(ModuleService::class)->nameById(Config::get('module.current_module_id')),
            'productWiseTax' => $productWiseTax,
            'zone' => $zone_id != 'all' ? app(ZoneService::class)->nameOfZone($zone_id) : null,
            'filter' => $filter,
            'from' => $from,
            'to' => $to

        ];
        if ($request->type == 'csv') {
            return Excel::download(new ItemListExport($data), $format_type.'List.csv');
        }

        return Excel::download(new ItemListExport($data), $format_type.'List.xlsx');

    }

    public function search_store(Request $request, $store_id)
    {
        $key = explode(' ', $request['search'] ?? '');
        $isPharmacy = app(StoreService::class)->moduleTypeOfStore($store_id) === 'pharmacy';
        $foods = ($isPharmacy
            ? app(ItemService::class)->pharmacyStoreItemQuery($store_id)
            : app(ItemService::class)->storeItemQuery($store_id))
            ->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->where('name', 'like', "%{$value}%");
                }
            })->limit(50)->get();

        if ($isPharmacy) {
            app(PharmacyStoreItemService::class)->withStoreListings($foods, (int) $store_id);
        }

        return response()->json([
            'count' => count($foods),
            'view' => view('admin-views.vendor.view.partials._product', compact('foods'))->render(),
        ]);
    }

    public function food_variation_generator(Request $request)
    {
        $validator = app(ItemValidation::class)->foodVariations($request);

        $food_variations = [];
        if (isset($request->options)) {
            foreach (array_values($request->options) as $key => $option) {

                $temp_variation['name'] = $option['name'];
                $temp_variation['type'] = $option['type'];
                $temp_variation['min'] = $option['min'] ?? 0;
                $temp_variation['max'] = $option['max'] ?? 0;
                $temp_variation['required'] = $option['required'] ?? 'off';
                if ($option['min'] > 0 && $option['min'] > $option['max']) {
                    $validator->getMessageBag()->add('name', translate('messages.Minimum value can not be greater then maximum value'));

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                if (! isset($option['values'])) {
                    $validator->getMessageBag()->add('name', translate('messages.Please add options for').$option['name']);

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                if ($option['max'] > count($option['values'])) {
                    $validator->getMessageBag()->add('name', translate('messages.Please add more options or change the max value for').$option['name']);

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                $temp_value = [];

                foreach (array_values($option['values']) as $value) {
                    if (isset($value['label'])) {
                        $temp_option['label'] = $value['label'];
                    }
                    $temp_option['optionPrice'] = $value['optionPrice'];
                    array_push($temp_value, $temp_option);
                }
                $temp_variation['values'] = $temp_value;
                array_push($food_variations, $temp_variation);
            }
        }

        return response()->json([
            'variation' => json_encode($food_variations),
        ]);
    }

    public function variation_generator(Request $request)
    {
        $validator = app(ItemValidation::class)->variationChoice($request);
        $choice_options = [];
        if ($request->has('choice')) {
            foreach ($request->choice_no as $key => $no) {
                $str = 'choice_options_'.$no;
                if ($request[$str][0] == null) {
                    $validator->getMessageBag()->add('name', translate('messages.Attribute choice option value can not be null'));

                    return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
                }
                $temp['name'] = 'choice_'.$no;
                $temp['title'] = $request->choice[$key];
                $temp['options'] = explode(',', implode('|', preg_replace('/\s+/', ' ', $request[$str])));
                array_push($choice_options, $temp);
            }
        }

        $variations = [];
        $options = [];
        if ($request->has('choice_no')) {
            foreach ($request->choice_no as $key => $no) {
                $name = 'choice_options_'.$no;
                $my_str = implode('|', $request[$name]);
                array_push($options, explode(',', $my_str));
            }
        }
        $combinations = app(VariationService::class)->combinations($options);
        if (count($combinations[0]) > 0) {
            foreach ($combinations as $key => $combination) {
                $str = '';
                foreach ($combination as $k => $temp) {
                    if ($k > 0) {
                        $str .= '-'.str_replace(' ', '', $temp);
                    } else {
                        $str .= str_replace(' ', '', $temp);
                    }
                }
                $temp = [];
                $temp['type'] = $str;
                $temp['price'] = abs($request['price_'.str_replace('.', '_', $str)]);
                $temp['stock'] = abs($request['stock_'.str_replace('.', '_', $str)]);
                array_push($variations, $temp);
            }
        }

        return response()->json([
            'choice_options' => json_encode($choice_options),
            'variation' => json_encode($variations),
            'attributes' => $request->has('attribute_id') ? json_encode($request->attribute_id) : json_encode([]),
        ]);
    }

    public function approval_list(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyItemController::class, 'requestList');
        }

        abort_if(app(BusinessSettingService::class)->value('product_approval') != 1, 404);

        $temp_product_service = app(TempProductService::class);
        $filters = $temp_product_service->adminApprovalFilters(array_merge($request->all(), ['module_id' => Config::get('module.current_module_id')]));

        $items = $temp_product_service->adminApprovalList($filters, ['page' => $request['page']]);
        $summary = $temp_product_service->adminApprovalSummary($filters);
        $filter_count = $temp_product_service->adminApprovalFilterCount($filters);

        $store = $filters['store_id'] ? app(StoreService::class)->findWithConfigOrFail($filters['store_id']) : null;
        $category = $filters['category_id'] ? app(CategoryService::class)->findOrFailForFilter($filters['category_id']) : null;
        $sub_category = $filters['sub_category_id'] ? app(CategoryService::class)->findOrFailForFilter($filters['sub_category_id']) : null;

        return view('admin-views.product.approv_list', compact('items', 'summary', 'filters', 'filter_count', 'store', 'category', 'sub_category'));
    }

    public function requested_item_view($id)
    {
        // Pharmacy approves items in place rather than through a TempProduct, so it answers from
        // its own record -- but with the request layout the other modules use, not the item page.
        if ($this->isPharmacyAdmin($id)) {
            return $this->pharmacy(PharmacyItemController::class, 'requestView');
        }

        $product = app(TempProductService::class)->findForRequestViewOrFail($id);

        $temp_product_service = app(TempProductService::class);
        $is_update = $temp_product_service->replacesLiveItem($product);
        $live_item = $temp_product_service->liveItemFor($product);
        $changes = $temp_product_service->approvalChanges($product, $live_item);

        return view('admin-views.product.requested_product_view', compact('product', 'live_item', 'changes', 'is_update'));
    }

    public function deny(Request $request)
    {
        if ($this->isPharmacyAdmin($request->input('id'))) {
            return $this->pharmacy(PharmacyItemController::class, 'deny');
        }

        $data = app(TempProductService::class)->findAnyOrFail($request->id);
        $data->is_rejected = 1;
        $data->note = $request->note;
        $data->save();
        Toastr::success(translate('messages.Product denied'));

        try {
            if ($data->store) {
                ProductRequestReviewed::dispatch($data->store, approved: false, itemId: $data->id);
            }
        } catch (\Exception $e) {
            Log::error('admin.item_controller.deny_failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);
        }

        return to_route('admin.item.approval_list');
    }

    public function approved(Request $request)
    {
        if ($this->isPharmacyAdmin($request->input('id'))) {
            return $this->pharmacy(PharmacyItemController::class, 'approve');
        }

        $data = app(TempProductService::class)->findAnyOrFail($request->id);

        $item = app(ItemService::class)->findForApprovalOrNull($data);

        $item->name = $data->name;
        $item->description = $data->description;

        $oldItemVideo = $item->video;

        if ($item->image && $data->image != null && $item->image !== $data->image) {
            FileStorage::delete('product/', $item['image']);
        }

        foreach ($item->images as $value) {
            $value = is_array($value) ? $value : ['img' => $value, 'storage' => 'public'];
            FileStorage::delete('product/', $value['img']);
        }

        $item->image = $data->image;
        $item->video = $data->video;
        $item->video_link = $data->video_link;
        $item->images = $data->images;
        $item->store_id = $data->store_id;
        $item->module_id = $data->module_id;
        $item->unit_id = $data->unit_id;

        $item->category_id = $data->category_id;
        $item->category_ids = $data->category_ids;
        $item->store_category_id = $data->store_category_id;

        $item->choice_options = $data->choice_options;
        $item->food_variations = $data->food_variations;
        $item->variations = $data->variations;
        $item->add_ons = $data->add_ons;
        $item->attributes = $data->attributes;

        $item->price = $data->price;
        $item->discount = $data->discount;
        $item->discount_type = $data->discount_type;

        $item->available_time_starts = $data->available_time_starts;
        $item->available_time_ends = $data->available_time_ends;
        $item->maximum_cart_quantity = $data->maximum_cart_quantity;
        $item->veg = $data->veg;

        $item->organic = $data->organic;
        $item->is_halal = $data->is_halal;
        $item->stock = $data->stock;
        $item->is_approved = 1;

        $item->save();
        if ($oldItemVideo && $oldItemVideo !== $item->video) {
            FileStorage::delete('product/', $oldItemVideo);
        }
        $item->tags()->sync(json_decode($data->tag_ids));
        $item->nutritions()->sync(json_decode($data->nutrition_ids));
        $item->allergies()->sync(json_decode($data->allergy_ids));
        $item->generic()->sync(json_decode($data->generic_ids));

        $item?->pharmacy_item_details()?->delete();
        $item?->seoData()?->delete();

        if ($item->module->module_type == 'pharmacy') {
            app(ItemService::class)->adoptTempPharmacyDetails($data->id, $item->id);
        }
        if (in_array($item->module->module_type, ['ecommerce', 'grocery'])) {
            app(ItemService::class)->adoptTempEcommerceDetails($data->id, $item->id);
        }
        if ($item->module->module_type == 'ecommerce') {
            app(ItemService::class)->adoptTempSeoData($data->id, $item->id);

        }

        $item?->translations()?->delete();
        $item?->taxVats()?->delete();
        if (addon_published_status('TaxModule')) {
            $SystemTaxVat = app(SystemTaxSetupService::class)->defaultSetup();
            if ($SystemTaxVat?->tax_type == 'product_wise') {
                app(SystemTaxSetupService::class)->repointTaxables($data->id, $item->id);
            }
        }

        app(TranslationService::class)->deleteTranslationsOf($data, $item);

        $data->delete();

        try {
            if ($item->store) {
                ProductRequestReviewed::dispatch($item->store, approved: true, itemId: $item->id);
            }
        } catch (\Exception $e) {
            Log::error('admin.item_controller.approved_failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);
        }
        Toastr::success(translate('messages.Product approved'));

        return to_route('admin.item.approval_list');
    }

    public function product_gallery(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyItemController::class, 'index');
        }

        $store_id = $request->query('store_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $type = $request->query('type', 'all');

        $items = app(ItemService::class)->galleryItemsQuery($request, $store_id, $category_id, $type);

        $store = $store_id != 'all' ? app(StoreService::class)->findWithConfigOrFail($store_id) : null;
        $category = $category_id != 'all' ? app(CategoryService::class)->findOrFailForFilter($category_id) : null;

        return view('admin-views.product.product_gallery', compact('items', 'store', 'category', 'type'));
    }

    private function getRequestedVideoType(Request $request, ?string $video = null, ?string $videoLink = null): string
    {
        if ($request->video_upload_type) {
            return $request->video_upload_type;
        }

        return $videoLink ? 'link' : 'file';
    }

    private function normalizeVideoLink(?string $videoLink): ?string
    {
        $videoLink = trim((string) $videoLink);

        return $videoLink !== '' ? $videoLink : null;
    }

    private function resolvePersistedVideoData(Request $request, ?string $currentVideo = null, ?string $currentVideoLink = null): array
    {
        $type = $this->getRequestedVideoType($request, $currentVideo, $currentVideoLink);

        if ($type === 'link') {
            return [
                'video' => null,
                'video_link' => $this->normalizeVideoLink($request->video_link),
            ];
        }

        if ($request->hasFile('video')) {
            return [
                'video' => $currentVideo
                    ? FileStorage::update('product/', $currentVideo, $request->file('video'), app(ProductVideoService::class)->maxUploadSizeMb(), VIDEO_EXTENSION)
                    : FileStorage::upload('product/', $request->file('video'), app(ProductVideoService::class)->maxUploadSizeMb(), VIDEO_EXTENSION),
                'video_link' => null,
            ];
        }

        if ((int) $request->input('remove_video', 0) === 1) {
            return [
                'video' => null,
                'video_link' => null,
            ];
        }

        return [
            'video' => $currentVideo,
            'video_link' => null,
        ];
    }

    private function resolveCreateVideoData(Request $request, ?Item $gallerySourceItem = null): array
    {
        if (! $gallerySourceItem || ! $request->item_id || $request?->product_gellary != 1) {
            return $this->resolvePersistedVideoData($request);
        }

        if ($request->hasFile('video') || (int) $request->input('remove_video', 0) === 1) {
            return $this->resolvePersistedVideoData($request);
        }

        if ($request->video_upload_type === 'link' && $this->normalizeVideoLink($request->video_link)) {
            return $this->resolvePersistedVideoData($request);
        }

        $galleryVideoData = app(ProductVideoService::class)->duplicateData($gallerySourceItem);

        return $this->resolvePersistedVideoData($request, $galleryVideoData['video'], $galleryVideoData['video_link']);
    }

    private function resolvePromotedVideoData(Request $request, ?TempProduct $tempProduct): array
    {
        if (! $tempProduct) {
            return $this->resolvePersistedVideoData($request);
        }

        return $this->resolvePersistedVideoData($request, $tempProduct->video, $tempProduct->video_link);
    }

    private function addOrUpdateMetaData(Request $request, $item_id)
    {
        $itemMetaData = app(ItemSeoDataService::class)->saveForItem($item_id);

        $imageFile = $request->hasFile('meta_image') ? $request->file('meta_image') : $itemMetaData->image;
        $originalExtension = $request->hasFile('meta_image') ? $imageFile->getClientOriginalExtension() : 'png';
        if ($request->has('meta_image_deleted') && $request->meta_image_deleted == 1) {
            FileStorage::delete('item_meta_data/', $itemMetaData->image);
            $itemMetaData->image = null;
        }

        $itemMetaData->title = $request->meta_title;
        $itemMetaData->description = $request->meta_description;
        $itemMetaData->image = $request->file('meta_image') ? FileStorage::upload('item_meta_data/', $imageFile) : $itemMetaData->image;
        $itemMetaData->meta_data = SeoMeta::format($request->all(), $itemMetaData->meta_data);

        $itemMetaData->save();

        return true;
    }

    public function gallery_item_view(Request $request, $id)
    {
        $item = app(ItemService::class)->findForGalleryViewOrFail($id);

        return response()->json([
            'view' => view('admin-views.product.partials._view_gallery_item', compact('item'))->render(),
        ]);
    }

}
