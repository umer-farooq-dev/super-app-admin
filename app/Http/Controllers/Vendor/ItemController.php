<?php

namespace App\Http\Controllers\Vendor;

use App\Services\Vendor\PanelStoreService;
use App\Support\JsonArray;
use App\Support\Vendor\StoreContext;
use App\Services\Item\AddonService;
use App\Services\Item\TempProductService;
use App\Services\Item\ItemSeoDataService;
use App\Services\Promotion\BundleService;
use App\Rules\VideoFile;
use App\Traits\Report\ExportRowFormatTrait;
use App\Models\Item;
use App\Models\ItemCampaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\FlashSaleItem;
use App\Http\Controllers\Controller;
use App\Services\Item\ItemService;
use App\Observers\ItemObserver;
use Brian2694\Toastr\Facades\Toastr;
use Rap2hpoutre\FastExcel\FastExcel;
use App\Http\Controllers\Vendor\Item\PharmacyItemController;
use App\Http\Controllers\Vendor\Item\PharmacyStoreItemController;
use App\Traits\Item\PharmacyBranchTrait;
use App\Services\Item\BrandService;
use App\Services\Item\CategoryService;
use App\Services\Item\AttributeService;
use Illuminate\Http\RedirectResponse;
use App\Services\Item\ReviewService;
use App\Services\Store\StoreCategoryService;
use App\Services\System\BusinessSettingService;
use Modules\TaxModule\Services\SystemTaxSetupService;
use Illuminate\View\View;

class ItemController extends Controller
{
    use PharmacyBranchTrait;


    public function __construct(
        protected ItemSeoDataService $itemSeoDataService,
        protected TempProductService $tempProductService,
    ) {
    }

    use ExportRowFormatTrait;

    public function index()
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'create');
        }

        if (!app(PanelStoreService::class)->storeData()->item_section && app(PanelStoreService::class)->storeData()->store_business_model == 'commission') {
            Toastr::warning(translate('messages.Permission denied'));
            return back();
        } elseif (!app(PanelStoreService::class)->storeData()->item_section &&  in_array(app(PanelStoreService::class)->storeData()->store_business_model, ['subscription', 'unsubscribed'])) {
            Toastr::warning(translate('You have reached the maximum limit of item uploads allowed in your subscription package'));
            return back();
        }
        $chrome = app(ItemService::class)->vendorItemFormChrome('position');

        // The blade used to do this Config::set() itself and then re-read it via Config::get().
        \Illuminate\Support\Facades\Config::set('module.current_module_type', $chrome['module_type']);

        return view('vendor-views.product.index', $chrome);
    }


    public function  getBrandList(Request $request){

        $data = app(BrandService::class)->searchForItemForm(StoreContext::store()?->module_id, $request->q);

            $formattedData = $data->map(function ($brand) {
                return [
                    'id' => $brand->id,
                    'text' => $brand->name,
                ];
            });

        if(isset($request->all))
        {
            $formattedData[]=(object)['id'=>'all', 'text'=>translate('All')];
        }
        return response()->json($formattedData);


    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'store');
        }

        return response()->json(app(ItemService::class)->storeFromVendorPanel($request));
    }

    public function view(mixed $id): View
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'view');
        }

        $items = app(ItemService::class);
        $store = StoreContext::store();
        $productWiseTax = app(SystemTaxSetupService::class)->getTaxSystemType()['productWiseTax'];

        $product = $items->findForVendorViewScreen($id, $store?->id, $productWiseTax);

        // The acting store is already hydrated by the guard; setting it as the relation saves
        // re-querying it and keeps the blade's `$product->module` reads off a lazy load.
        if ($store) {
            $store->loadMissing('module');
            $product->setRelation('module', $store->module);
        }

        $reviews = app(ReviewService::class)->getVendorItemReviews($id, [
            'per_page' => config('default_pagination'),
            'page' => request('page', 1),
        ]);

        // Each review renders the item beside it; setting the relation avoids one query per row.
        $reviews->getCollection()->each(fn ($review) => $review->setRelation('item', $product));

        $addonIds = json_decode($product['add_ons'], true);

        return view('vendor-views.product.view', [
            'product' => $product,
            'reviews' => $reviews,
            'productWiseTax' => $productWiseTax,
            'addons' => (is_array($addonIds) && count($addonIds) > 0 && $addonIds[0] !== null)
                ? app(AddonService::class)->getByIds($addonIds)
                : collect(),
            'rating_data' => JsonArray::decode($product->rating),
        ]);
    }


    private function editRelations(): array
    {
        return ['translations', 'category', 'module', 'tags', 'nutritions', 'allergies', 'generic', 'unit', 'pharmacy_item_details', 'ecommerce_item_details.brand', 'seoData'];
    }

    public function edit(Request $request, $id)
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'editRequest');
        }


        if (!app(PanelStoreService::class)->storeData()->item_section && app(PanelStoreService::class)->storeData()->product_uploaad_check == 'commission') {
            Toastr::warning(translate('messages.Permission denied'));
            return back();
        }


        $temp_product = false;

        if ($request->temp_product) {
            $product = app(TempProductService::class)->findForVendorEditForm($id);
            $temp_product = true;
        } else {
            $product = app(ItemService::class)->findForVendorEditForm(
                $id,
                (int) $request->product_gellary === 1
            );
        }

        $chrome = app(ItemService::class)->vendorItemFormChrome('parent_id');

        // The blade used to do this Config::set() itself and then re-read it via Config::get().
        \Illuminate\Support\Facades\Config::set('module.current_module_type', $chrome['module_type']);

        return view('vendor-views.product.edit', $chrome + [
            'product' => $product,
            'product_category' => json_decode($product->category_ids),
            'temp_product' => $temp_product,
            'taxVatIds' => $chrome['productWiseTax'] ? $product->taxVats()->pluck('tax_id')->toArray() : [],
            'attributes' => app(AttributeService::class)->getOrderedByName(),
        ]);
    }

    public function status(Request $request): RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyStoreItemController::class, 'updateStatus');
        }

        $items = app(ItemService::class);
        $store = StoreContext::store();

        if (! $items->storeMayUploadItems($store)) {
            Toastr::warning(translate('messages.Permission denied'));

            return back();
        }

        if ($items->storePackageBlocksActivation($store, $request->status)) {
            Toastr::warning(translate('Your current package does not allow to activate more than allocated items in your package'));

            return back();
        }

        $items->setFlagForPanel($items->findOrFailForPanel($request->id), 'status', $request->status);

        // Untranslated, as it has always been on this screen.
        Toastr::success('Item status updated!');

        return back();
    }

    public function recommended(Request $request): RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyStoreItemController::class, 'updateRecommended');
        }

        $items = app(ItemService::class);

        if (! $items->storeMayEditItems(StoreContext::store())) {
            Toastr::warning(translate('messages.Permission denied'));

            return back();
        }

        $items->setFlagForPanel($items->findOrFailForPanel($request->id), 'recommended', $request->status);

        Toastr::success(translate('Item recommendation updated!'));

        return back();
    }

    public function update(Request $request, $id): JsonResponse|RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'updateRequest');
        }

        return response()->json(app(ItemService::class)->updateFromVendorPanel($request, $id));
    }

    public function delete(Request $request): RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'delete');
        }

        $items = app(ItemService::class);

        if (! $items->storeMayEditItems(StoreContext::store())) {
            Toastr::warning(translate('messages.Permission denied'));

            return back();
        }

        $product = $request?->temp_product
            ? app(TempProductService::class)->findOrFailForPanel($request->id)
            : $items->findOrFailForPanel($request->id);

        $items->deleteForPanel($product);

        // Untranslated, as it has always been on this screen.
        Toastr::success('Item removed!');

        return back();
    }

    public function get_categories(Request $request)
    {
        $cat = app(CategoryService::class)->getItemFormChildren($request->parent_id);

        $options = ['<option value="0" disabled selected>'.translate('Select').'</option>'];
        foreach ($cat as $row) {
            $options[] = '<option value="'.$row->id.'"'
                .($row->id == $request->sub_category ? ' selected ' : '').'>'
                .e($row->name).'</option>';
        }

        return response()->json([
            'options' => implode('', $options),
        ]);
    }

    public function list(Request $request): View|RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'index');
        }

        $items = app(ItemService::class);
        $categories = app(CategoryService::class);
        $storeId = StoreContext::id();

        $filters = $items->vendorListFilters($request->all());
        $productWiseTax = app(SystemTaxSetupService::class)->getTaxSystemType()['productWiseTax'];

        return view('vendor-views.product.list', [
            'items' => $items->vendorList($filters, ['page' => $request['page']], $productWiseTax),
            'summary' => $items->vendorListSummary($filters),
            'filters' => $filters,
            'filter_count' => $items->vendorListFilterCount($filters),
            // 404 for a filter id that does not exist, as before — not silently ignored.
            'category' => $filters['category_id'] ? $categories->findOrFailForFilter($filters['category_id']) : null,
            'sub_category' => $filters['sub_category_id'] ? $categories->findOrFailForFilter($filters['sub_category_id']) : null,
            'sub_categories' => $filters['category_id'] ? $categories->getChildrenIdName($filters['category_id']) : collect(),
            'productWiseTax' => $productWiseTax,
            'store_categories' => app(StoreCategoryService::class)->featureEnabled()
                ? app(StoreCategoryService::class)->getForItemForm($storeId)
                : collect(),
            'pending_requests' => app(BusinessSettingService::class)->value('product_approval')
                ? $items->pendingEditCountForStore($storeId)
                : 0,
        ]);
    }

    public function remove_image(Request $request): RedirectResponse
    {
        $items = app(ItemService::class);

        $item = $request?->temp_product
            ? app(TempProductService::class)->findOrFailForPanel($request['id'])
            : $items->findOrFailForPanel($request['id']);

        if (count($item['images'] ?? []) < 2) {
            // Untranslated, as it has always been on this screen.
            Toastr::warning('You cannot delete all images!');

            return back();
        }

        // The file name comes from the query string, so only a name that is one of this item's own
        // images may be deleted -- otherwise any file under product/ could be removed.
        abort_unless(in_array($request['name'], $items->galleryImageNames($item), true), 404);

        $items->removeGalleryImageForPanel($item, $request['name'], (bool) $request?->temp_product);

        Toastr::success('Item image removed successfully!');

        return back();
    }
}
