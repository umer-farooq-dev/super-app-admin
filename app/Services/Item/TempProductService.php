<?php

namespace App\Services\Item;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\PharmacyItemDetails;
use App\Models\EcommerceItemDetails;
use App\Models\TempProduct;
use App\Models\Translation;
use App\Scopes\StoreScope;
use App\Services\BaseService;
use App\Support\Vendor\StoreContext;
use App\Traits\Item\HandlesProductVideo;
use App\Traits\Item\ProductPayloadTrait;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Config;

class TempProductService extends BaseService
{
    use HandlesProductVideo;
    use ProductPayloadTrait;

    private const LIST_COLUMNS = ['id', 'name', 'image', 'price', 'is_rejected', 'item_id', 'category_ids', 'video', 'video_link'];

    private const LIVE_ITEM_EXISTS = 'EXISTS (SELECT 1 FROM items WHERE items.id = temp_products.item_id AND items.is_approved = 1)';

    private const TAXONOMIES = [
        'resolved_tags' => [TagService::class, 'tag_ids', ['tag', 'id']],
        'resolved_nutritions' => [NutritionService::class, 'nutrition_ids', ['nutrition', 'id']],
        'resolved_allergies' => [AllergyService::class, 'allergy_ids', ['allergy', 'id']],
        'resolved_generics' => [GenericNameService::class, 'generic_ids', ['generic_name', 'id']],
    ];

    /** The panel's lookup: 404 rather than null, with StoreScope doing the ownership filter. */
    public function findOrFailForPanel(mixed $id): TempProduct
    {
        return TempProduct::findOrFail($id);
    }

    /** The pending-edit row behind the vendor edit form, with its raw translation rows. */
    public function findForVendorEditForm(mixed $id): TempProduct
    {
        return TempProduct::withStorage()
            ->withoutGlobalScope('translate')
            ->with('translations')
            ->findOrFail($id);
    }

    public function findForStore(mixed $id, mixed $storeId): ?TempProduct
    {
        return TempProduct::where('id', $id)->where('store_id', $storeId)->first();
    }

    public function getListForStore(array $filters = [], array $paginate = [], array $keywords = []): LengthAwarePaginator
    {
        $items = $this->storeListQuery($filters, $keywords)
            ->select(self::LIST_COLUMNS)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        $this->attachCategoryNames($items->getCollection());

        return $items;
    }

    /**
     * The same list for the vendor panel's own screen, which needs more than the API does.
     *
     * The API list is narrowed to LIST_COLUMNS and resolves category names from `category_ids`;
     * the panel's blade reads `created_at`, `note` and the `category` relation, none of which
     * survive that select. So the filters are shared and only the projection differs -- widening
     * LIST_COLUMNS instead would change what the API's resource is handed.
     */
    public function getPanelListForStore(array $filters = [], array $paginate = [], array $keywords = []): LengthAwarePaginator
    {
        return $this->storeListQuery($filters, $keywords)
            ->with(['category', 'unit'])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** Every filter the pending list accepts, shared by the API and the panel projections. */
    private function storeListQuery(array $filters, array $keywords)
    {
        $categoryId = $filters['category_id'] ?? 'all';
        $subCategoryId = $filters['sub_category_id'] ?? 'all';
        $status = $filters['status'] ?? 'all';

        return TempProduct::withStorage()
            ->when(is_numeric($categoryId), fn ($query) => $query->whereHas(
                'category',
                fn ($category) => $category->whereId($categoryId)->orWhere('parent_id', $categoryId)
            ))
            ->where('store_id', $filters['store_id'] ?? null)
            ->when($filters['name'] ?? null, fn ($query) => $query->where(function ($inner) use ($keywords) {
                foreach ($keywords as $keyword) {
                    $inner->where('name', 'like', "%{$keyword}%");
                }
            }))
            ->when(is_numeric($subCategoryId), fn ($query) => $query->where('category_id', $subCategoryId))
            ->when($filters['store_category_id'] ?? null, fn ($query, $storeCategoryId) => $query->where('store_category_id', $storeCategoryId))
            ->when($status === 'pending', fn ($query) => $query->where('is_rejected', 0))
            ->when($status === 'rejected', fn ($query) => $query->where('is_rejected', 1))
            ->type($filters['type'] ?? 'all')
            ->latest();
    }

    /**
     * One pending product for the panel's review screen.
     *
     * Drops the `translate` scope so the form can show every locale, and keeps the relation loaded
     * so doing so costs one query rather than one per row. StoreScope stays on -- TempProduct
     * carries it, so a vendor cannot reach another store's submission.
     */
    public function findForPanelDetail(mixed $tempProductId): ?TempProduct
    {
        return TempProduct::withoutGlobalScope('translate')
            ->with(['translations', 'store', 'unit'])
            ->find($tempProductId);
    }

    public function findDetailForStore(mixed $tempProductId, mixed $storeId): ?TempProduct
    {
        $product = TempProduct::with([
            'module.storage', 'store.storage', 'store.discount', 'store.storeConfig', 'storeCategory.storage',
            'pharmacy_item_details', 'ecommerce_item_details.brand', 'taxVats', 'seoData', 'translations',
            'unit', 'storage',
        ])
            ->where('id', $tempProductId)
            ->where('store_id', $storeId)
            ->first();

        if (! $product) {
            return null;
        }

        $models = new EloquentCollection([$product]);
        $this->attachCategoryNames($models);
        $this->attachTaxes($models);

        foreach (self::TAXONOMIES as $attribute => [$service, $column, $columns]) {
            $product->{$attribute} = app($service)->getByIds($this->decodedInput($product->{$column}), $columns);
        }

        return $product;
    }

    public function findItemId(mixed $tempProductId): mixed
    {
        return TempProduct::where('id', $tempProductId)->value('item_id');
    }

    public function countUnscopedForModule(mixed $moduleId): int
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->module($moduleId)->count();
    }

    public function findOrNewForItem(mixed $itemId): TempProduct
    {
        return TempProduct::firstOrNew(['item_id' => $itemId]);
    }

    public function adminApprovalFilters(array $input): array
    {
        return [
            'module_id' => $input['module_id'] ?? null,
            'search' => trim((string) ($input['search'] ?? '')),
            'store_id' => $this->adminApprovalId($input['store_id'] ?? null),
            'zone_id' => $this->adminApprovalId($input['zone_id'] ?? null),
            'category_id' => $this->adminApprovalId($input['category_id'] ?? null),
            'sub_category_id' => $this->adminApprovalId($input['sub_category_id'] ?? null),
            'status' => array_values(array_intersect(['pending', 'rejected'], (array) ($input['status'] ?? []))),
            'kind' => array_values(array_intersect(['new', 'update'], (array) ($input['kind'] ?? []))),
            'type' => array_values(array_intersect(['veg', 'non_veg'], (array) ($input['type'] ?? []))),
            'from_date' => $this->adminApprovalDate($input['from_date'] ?? null),
            'to_date' => $this->adminApprovalDate($input['to_date'] ?? null),
        ];
    }

    public function adminApprovalFilterCount(array $filters): int
    {
        return count(array_filter([
            $filters['store_id'],
            $filters['zone_id'],
            $filters['category_id'],
            $filters['sub_category_id'],
            $filters['status'],
            $filters['kind'],
            $filters['type'],
            $filters['from_date'],
            $filters['to_date'],
        ]));
    }

    public function adminApprovalList(array $filters, array $paginate = []): LengthAwarePaginator
    {
        return $this->adminApprovalQuery($filters)
            ->withStorage()
            ->with([
                'store' => fn ($query) => $query->select(['id', 'name', 'zone_id'])
                    ->with(['zone' => fn ($zone) => $zone->select(['id', 'name'])]),
            ])
            ->select('temp_products.*')
            ->selectRaw(self::LIVE_ITEM_EXISTS.' as is_live_update')
            ->orderBy('is_rejected')
            ->orderByDesc('updated_at')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate))
            ->withQueryString();
    }

    public function adminApprovalExportQuery(array $filters): mixed
    {
        return $this->adminApprovalQuery($filters)
            ->with(['unit', 'store', 'taxVats.tax'])
            ->orderBy('is_rejected')
            ->orderByDesc('updated_at');
    }

    public function adminApprovalSummary(array $filters): array
    {
        $row = $this->adminApprovalQuery(array_merge($filters, ['status' => [], 'kind' => []]))
            ->without('storeCategory')
            ->selectRaw('COUNT(*) as total_requests')
            ->selectRaw('SUM(CASE WHEN is_rejected = 1 THEN 1 ELSE 0 END) as rejected_requests')
            ->selectRaw('SUM(CASE WHEN '.self::LIVE_ITEM_EXISTS.' THEN 0 ELSE 1 END) as new_requests')
            ->selectRaw('MIN(CASE WHEN is_rejected = 0 THEN updated_at END) as oldest_pending')
            ->first();

        $total = (int) ($row->total_requests ?? 0);
        $rejected = (int) ($row->rejected_requests ?? 0);
        $new = (int) ($row->new_requests ?? 0);
        $oldest = $row?->oldest_pending;

        return [
            'total' => $total,
            'pending' => $total - $rejected,
            'rejected' => $rejected,
            'new' => $new,
            'update' => $total - $new,
            'oldest_pending_days' => $oldest ? (int) Carbon::parse($oldest)->startOfDay()->diffInDays(Carbon::now()->startOfDay()) : null,
        ];
    }

    private function adminApprovalQuery(array $filters): mixed
    {
        $keywords = array_values(array_filter(explode(' ', $filters['search'] ?? ''), fn ($word) => $word !== ''));
        $status = $filters['status'] ?? [];
        $kind = $filters['kind'] ?? [];
        $type = $filters['type'] ?? [];

        return TempProduct::withoutGlobalScope(StoreScope::class)
            ->when($filters['module_id'] ?? null, fn ($query, $moduleId) => $query->module($moduleId))
            ->when($filters['store_id'] ?? null, fn ($query, $id) => $query->where('store_id', $id))
            ->when($filters['sub_category_id'] ?? null, fn ($query, $id) => $query->where('category_id', $id))
            ->when($filters['category_id'] ?? null, fn ($query, $id) => $query->whereHas('category',
                fn ($category) => $category->whereId($id)->orWhere('parent_id', $id)))
            ->when($filters['zone_id'] ?? null, fn ($query, $id) => $query->whereHas('store',
                fn ($store) => $store->where('zone_id', $id)))
            ->when($keywords, fn ($query) => $query->where(function ($outer) use ($keywords) {
                foreach ($keywords as $keyword) {
                    $outer->where('name', 'like', "%{$keyword}%")
                        ->orWhereHas('store', fn ($store) => $store->where('name', 'like', "%{$keyword}%"));
                }
            }))
            ->when(count($status) === 1, fn ($query) => $query->where('is_rejected', $status[0] === 'rejected' ? 1 : 0))
            ->when(count($kind) === 1, fn ($query) => $query->whereRaw(
                ($kind[0] === 'new' ? 'NOT ' : '').self::LIVE_ITEM_EXISTS
            ))
            ->when(count($type) === 1, fn ($query) => $query->type($type[0]))
            ->when($filters['from_date'] ?? null, fn ($query, $date) => $query->whereDate('updated_at', '>=', $date))
            ->when($filters['to_date'] ?? null, fn ($query, $date) => $query->whereDate('updated_at', '<=', $date));
    }

    public function replacesLiveItem(TempProduct $temp): bool
    {
        return $temp->item_id
            && DB::table('items')->where('id', $temp->item_id)->where('is_approved', 1)->exists();
    }

    public function liveItemFor(TempProduct $temp): ?Item
    {
        return $temp->item_id
            ? Item::withStorage()->with(['unit', 'tags'])->where('is_approved', 1)->find($temp->item_id)
            : null;
    }

    public function pendingRequestIdFor(mixed $itemId): mixed
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->where('item_id', $itemId)->value('id');
    }

    public function approvalChanges(TempProduct $temp, ?Item $live): array
    {
        if (! $live) {
            return [];
        }

        $moduleType = $temp->module?->module_type;

        $rows = [
            $this->changeRow(translate('messages.Name'), $live->getRawOriginal('name'), $temp->getRawOriginal('name')),
            $this->changeRow(translate('messages.Description'),
                trim(strip_tags((string) $live->getRawOriginal('description'))),
                trim(strip_tags((string) $temp->getRawOriginal('description')))),
            $this->changeRow(translate('messages.Category'),
                $this->categoryPath($live->category_ids), $this->categoryPath($temp->category_ids)),
            $this->changeRow(translate('Unit price'),
                Helpers::format_currency($live->price), Helpers::format_currency($temp->price)),
            $this->changeRow(translate('Discount'),
                $this->discountLabel($live->discount, $live->discount_type),
                $this->discountLabel($temp->discount, $temp->discount_type)),
            $this->changeRow(translate('messages.Maximum cart quantity'),
                $live->maximum_cart_quantity, $temp->maximum_cart_quantity),
            $this->changeRow(translate('messages.Tags'),
                $live->tags->pluck('tag')->sort()->implode(', '),
                Helpers::tags_by_ids(Helpers::decodeJsonToArray($temp->tag_ids))->pluck('tag')->sort()->implode(', ')),
        ];

        if (config('module.'.$moduleType.'.stock')) {
            $rows[] = $this->changeRow(translate('messages.Total stock'),
                max((int) $live->stock, 0), max((int) $temp->stock, 0));
            $rows[] = $this->changeRow(translate('Unit'), $live->unit?->unit, $temp->unit?->unit);
        }

        if (config('module.'.$moduleType.'.veg_non_veg')) {
            $rows[] = $this->changeRow(translate('messages.Item type'),
                $this->vegLabel($live->veg), $this->vegLabel($temp->veg));
        }

        if (config('module.'.$moduleType.'.organic')) {
            $rows[] = $this->changeRow(translate('Is organic'),
                $this->yesNoLabel($live->organic), $this->yesNoLabel($temp->organic));
        }

        if (config('module.'.$moduleType.'.item_available_time')) {
            $rows[] = $this->changeRow(translate('messages.Available time'),
                $this->timeRangeLabel($live->available_time_starts, $live->available_time_ends),
                $this->timeRangeLabel($temp->available_time_starts, $temp->available_time_ends));
        }

        if ((string) $live->image !== (string) $temp->image) {
            $rows[] = [
                'label' => translate('Item image'),
                'from' => $live->image_full_url,
                'to' => $temp->image_full_url,
                'kind' => 'image',
            ];
        }

        $rows[] = $this->changeRow(translate('messages.Gallery images'),
            count($live->images ?? []), count($temp->images ?? []));

        $variationColumn = $moduleType === 'food' ? 'food_variations' : 'variations';
        $rows[] = $this->editedRow(translate('messages.Variations'),
            $live->{$variationColumn}, $temp->{$variationColumn});

        if (config('module.'.$moduleType.'.add_on')) {
            $rows[] = $this->editedRow(translate('Addons'), $live->add_ons, $temp->add_ons);
        }

        return array_values(array_filter($rows));
    }

    private function changeRow(string $label, mixed $from, mixed $to): ?array
    {
        $from = trim((string) $from);
        $to = trim((string) $to);

        if ($from === $to) {
            return null;
        }

        return ['label' => $label, 'from' => $from, 'to' => $to, 'kind' => 'text'];
    }

    private function editedRow(string $label, mixed $from, mixed $to): ?array
    {
        if ($this->normalisedJson($from) === $this->normalisedJson($to)) {
            return null;
        }

        return ['label' => $label, 'from' => null, 'to' => null, 'kind' => 'edited'];
    }

    private function normalisedJson(mixed $value): string
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        return json_encode($decoded ?: []);
    }

    private function categoryPath(mixed $categoryIds): string
    {
        $parent = Helpers::get_category_name($categoryIds);
        $child = Helpers::get_sub_category_name($categoryIds);

        return $child && $child !== 'NA' ? $parent.' › '.$child : (string) $parent;
    }

    private function discountLabel(mixed $discount, ?string $type): string
    {
        return $type === 'percent'
            ? rtrim(rtrim(number_format((float) $discount, 2, '.', ''), '0'), '.').'%'
            : Helpers::format_currency($discount);
    }

    private function vegLabel(mixed $veg): string
    {
        return $veg ? translate('Veg') : translate('Non veg');
    }

    private function yesNoLabel(mixed $value): string
    {
        return $value ? translate('messages.Yes') : translate('messages.No');
    }

    private function timeRangeLabel(?string $starts, ?string $ends): string
    {
        if (! $starts || ! $ends) {
            return '';
        }

        $format = config('timeformat');

        return date($format, strtotime($starts)).' - '.date($format, strtotime($ends));
    }

    private function adminApprovalId(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function adminApprovalDate(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    private function decodedInput(mixed $value): array
    {
        return is_array($value) ? $value : Helpers::decodeJsonToArray($value);
    }

    /**
     * Mirror a saved item into `temp_products` as a pending edit for the admin to approve.
     *
     * Ported verbatim out of Vendor/ItemController (Phase 3, doc section 33), parameter order and
     * all, so the two call sites could not be mis-ordered. `Admin/ItemController` has no
     * equivalent: only a vendor's save is ever queued.
     *
     * The image handling copies files rather than moving them, because the live item keeps using
     * its own until the edit is approved. The two copy blocks below -- one for `image`, one per
     * entry of `images` -- are near-duplicates in the original and are left that way: they differ
     * in whether they unset the source key and in their error handling, and collapsing them is a
     * behaviour risk for no reader's benefit.
     */
    public function saveFromItem($data, $request, $tag_ids, $nutrition_ids, $allergy_ids, $generic_ids, $update = null, $taxIds = null): bool
    {
        $temp_item = TempProduct::firstOrNew(
            ['item_id' => $data->id]
        );

        $old_img = $temp_item->image ?? null;




        $temp_item->name = $request->name[array_search('default', $request->lang)];
        $temp_item->description =   $request->description[array_search('default', $request->lang)];

        $temp_item->store_id = $data->store_id;
        $temp_item->module_id = $data->module_id;
        $temp_item->unit_id = $data->unit_id;
        $temp_item->item_id = $data->id;

        $temp_item->category_id = $data->category_id;
        $temp_item->category_ids = $data->category_ids;
        $temp_item->store_category_id = $data->store_category_id;
        $temp_item->slug = $data->slug;

        $temp_item->choice_options = $data->choice_options;
        $temp_item->food_variations = $data->food_variations;
        $temp_item->variations = $data->variations;
        $temp_item->add_ons = $data->add_ons;
        $temp_item->attributes = $data->attributes;

        $temp_item->price = $data->price;
        $temp_item->discount = $data->discount;
        $temp_item->discount_type = $data->discount_type;
        $temp_item->tag_ids = json_encode($tag_ids);
        $temp_item->nutrition_ids = json_encode($nutrition_ids);
        $temp_item->allergy_ids = json_encode($allergy_ids);
        $temp_item->generic_ids = json_encode($generic_ids);


        $temp_item->available_time_starts = $data->available_time_starts;
        $temp_item->available_time_ends = $data->available_time_ends;
        $temp_item->maximum_cart_quantity = $data->maximum_cart_quantity;
        $temp_item->veg = $data->veg ?? 0;
        $temp_item->organic = $data->organic ?? 0;
        $temp_item->is_halal = $request->is_halal ?? 0;
        $temp_item->basic =  $data->basic ?? 0;
        $temp_item->common_condition_id =  $data->common_condition_id;
        $temp_item->brand_id =  $request->brand_id ?? 0;
        $temp_item->stock =  $data->stock ?? 0;
        $module_type = StoreContext::requireStore()->module->module_type;
        if ($module_type == 'pharmacy') {
            $temp_item->common_condition_id =  $request->condition_id ?? 0;
            $temp_item->basic =  $request->basic ?? 0;
        }
        if (in_array($module_type, ['ecommerce', 'grocery'])) {
            $temp_item->brand_id =  $request->brand_id ?? 0;
        }


        if ($request->has('image')) {

            if ($old_img) {
                $temp_image_name =   Helpers::update('product/', $old_img, 'png', $request->file('image'));
            } else {
                $temp_image_name =   Helpers::upload('product/', 'png', $request->file('image'));
            }
            $temp_item->image = $temp_image_name;
        } else {
            $oldDisk = 'public';
            if ($data->storage && count($data->storage) > 0) {
                foreach ($data->storage as $value) {
                    if ($value['key'] == 'image') {
                        $oldDisk = $value['value'];
                    }
                }
            }
            $oldPath = "product/{$data->image}";
            $newFileName = Carbon::now()->toDateString() . "-" . uniqid() . ".png";
            $newPath = "product/{$newFileName}";
            $dir = 'product/';
            $newDisk = Helpers::getDisk();

            if (Storage::disk($oldDisk)->exists($oldPath)) {
                if (!Storage::disk($newDisk)->exists($dir)) {
                    Storage::disk($newDisk)->makeDirectory($dir);
                }
                $fileContents = Storage::disk($oldDisk)->get($oldPath);
                Storage::disk($newDisk)->put($newPath, $fileContents);
            }
            $temp_item->image = $newFileName;
        }

        $videoData = $this->resolveTempProductVideoData($request, $temp_item, $data);
        $temp_item->video = $videoData['video'];
        $temp_item->video_link = $videoData['video_link'];

        $images = $request?->temp_product == 1 ?   $temp_item->images ?? [] : $data->images ?? [];
        if ($request->removedImageKeys) {
            foreach ($images as $key => $value) {
                if (in_array(is_array($value) ?   $value['img'] : $value, explode(",", $request->removedImageKeys))) {
                    unset($images[$key]);
                }
            }
            $images = array_values($images);
        }

        foreach ($images as $k => $value) {
            $value = is_array($value) ? $value : ['img' => $value, 'storage' => 'public'];
            $oldDisk = $value['storage'];
            $oldPath = "product/{$value['img']}";
            $newFileName = Carbon::now()->toDateString() . "-" . uniqid() . ".png";
            $newPath = "product/{$newFileName}";
            $dir = 'product/';
            $newDisk = Helpers::getDisk();
            try {
                if (Storage::disk($oldDisk)->exists($oldPath)) {
                    if (!Storage::disk($newDisk)->exists($dir)) {
                        Storage::disk($newDisk)->makeDirectory($dir);
                    }
                    $fileContents = Storage::disk($oldDisk)->get($oldPath);
                    Storage::disk($newDisk)->put($newPath, $fileContents);
                    unset($images[$k]);
                }
            } catch (\Exception $e) {
            }
            $images[] = ['img' => $newFileName, 'storage' => Helpers::getDisk()];
        }

        $images = array_values($images);

        if ($update) {
            if ($request->has('item_images')) {
                foreach ($request->item_images as $img) {
                    $image = Helpers::upload('product/', 'png', $img);
                    array_push($images, ['img' => $image, 'storage' => Helpers::getDisk()]);
                }
            }
        }

        $temp_item->images = $images;
        if ($update) {
            $temp_item->is_rejected = 0;
        }

        $temp_item->save();
        if ($module_type == 'pharmacy') {
            DB::table('pharmacy_item_details')
                ->updateOrInsert(
                    ['temp_product_id' => $temp_item->id],
                    [
                        'common_condition_id' => $request->condition_id,
                        'is_basic' => $request->basic ?? 0,
                        'is_prescription_required' => $request->is_prescription_required ?? 0,
                        'unit_value' => $request->unit_value,
                        'manufacturer' => $request->manufacturer,
                        'item_id' => null
                    ]
                );
        }
        if (in_array($module_type, ['ecommerce', 'grocery'])) {
            DB::table('ecommerce_item_details')
                ->updateOrInsert(
                    ['temp_product_id' => $temp_item->id],
                    [
                        'brand_id' => $request->brand_id,
                        'item_id' => null
                    ]
                );
        }
        if ($module_type == 'ecommerce') {
            app(ItemSeoDataService::class)->saveFor($request, $temp_item->id, temp: true);
        }

        if (addon_published_status('TaxModule')) {
            $SystemTaxVat = \Modules\TaxModule\Entities\SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();
            if ($SystemTaxVat?->tax_type == 'product_wise') {
                foreach ($taxIds ?? [] as $tax_id) {
                    \Modules\TaxModule\Entities\Taxable::create(
                        [
                            'taxable_type' => TempProduct::class,
                            'taxable_id' => $temp_item->id,
                            'system_tax_setup_id' => $SystemTaxVat->id,
                            'tax_id' => $tax_id
                        ],
                    );
                }
            }
        }

        Helpers::add_or_update_translations(request: $request, key_data: 'name', name_field: 'name', model_name: 'TempProduct', data_id: $temp_item->id, data_value: $temp_item->name);
        Helpers::add_or_update_translations(request: $request, key_data: 'description', name_field: 'description', model_name: 'TempProduct', data_id: $temp_item->id, data_value: $temp_item->description);
        return true;
    }

    /**
     * Promote every pending temp product into its live item.
     *
     * Moved verbatim from Admin/BusinessSettingsController::product_approval_all(), which is now
     * a one-line delegate. The order matters and is preserved: the item's own columns, then tags,
     * then the module-specific detail row, then the translations and tax rows are *re-pointed*
     * from the temp product to the item (not copied), and only then is the temp row deleted.
     */
    public function approveAllPending(): bool
    {
    $temp_data = TempProduct::where('is_rejected', 0)->get();

    foreach ($temp_data as $data) {
        $item = Item::withoutGlobalScope('translate')->with('translations')->findOrfail($data->item_id);

        $item->name = $data->name;
        $item->description = $data->description;
        $item->image = $data->image;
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
        $item->stock = $data->stock;
        $item->is_approved = 1;

        $item->save();
        $item->tags()->sync(json_decode($data->tag_ids));
        if ($item->module->module_type == 'pharmacy') {
            PharmacyItemDetails::updateOrInsert(
                ['item_id' => $item->id],
                [
                    'common_condition_id' => $data->condition_id,
                    'is_basic' => $data->basic ?? 0,
                    'is_prescription_required' => $data->is_prescription_required ?? 0,
                ]
            );
        }
        if ($item->module->module_type == 'ecommerce') {
            EcommerceItemDetails::updateOrInsert(
                ['item_id' => $item->id],
                [
                    'brand_id' => $data->brand_id,
                ]
            );
        }
        $item?->translations()?->delete();
        Translation::where('translationable_type', 'App\Models\TempProduct')->where('translationable_id', $data->id)->update([
            'translationable_type' => 'App\Models\Item',
            'translationable_id' => $item->id,
        ]);
        $item?->taxVats()?->delete();
        if (addon_published_status('TaxModule')) {
            $SystemTaxVat = \Modules\TaxModule\Entities\SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();
            if ($SystemTaxVat?->tax_type == 'product_wise') {
                \Modules\TaxModule\Entities\Taxable::where('taxable_type', 'App\Models\TempProduct')->where('taxable_id', $data->id)
                    ->update(['taxable_type' => 'App\Models\Item', 'taxable_id' => $item->id]);
            }
        }
        $data->delete();
    }

    return true;
    
    }

    /** A store's pending items for its item tab. */
    public function pendingFoodsForStoreTab($productWiseTax, $store, $key, $sub_tab)
    {
        return TempProduct::withoutGlobalScope(\App\Scopes\StoreScope::class)->withStorage()
                    ->when($productWiseTax, function ($q) {
                        $q->with('taxVats.tax');
                    })
                    ->where('store_id', $store->id)
                    ->when(request()->search, function ($q) use ($key) {
                        $q->where(function ($q) use ($key) {
                            foreach ($key as $value) {
                                $q->where('name', 'like', "%{$value}%");
                            }
                        });
                    })
                    ->when($sub_tab == 'pending-items', function ($q) {
                        $q->where('is_rejected', 0);
                    })
                    ->when($sub_tab == 'rejected-items', function ($q) {
                        $q->where('is_rejected', 1);
                    })
                    ->latest()->paginate(25);
    }

    /** One pending item for the edit form, or a 404. */
    public function findForEditOrFail($id)
    {
        // No tags / nutritions / allergies / generic: a pending item keeps those as *_ids columns,
        // which the edit form reads directly, and has no such relations to load.
        return TempProduct::withoutGlobalScope(StoreScope::class)->withoutGlobalScope('translate')->with('store.storage', 'category', 'module', 'storage', 'translations', 'unit', 'pharmacy_item_details', 'ecommerce_item_details.brand', 'seoData')->findOrFail($id);
    }

    /** One pending item, or null. */
    public function findAnyOrNull($id)
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->find($id);
    }

    /** How many pending items the module being worked in has. */
    public function countInCurrentModule()
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->module(Config::get('module.current_module_id'))->count();
    }

    /** Writes the images list of a pending item. */
    public function updateImagesById($request, $array)
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->where('id', $request['id'])->update([
                'images' => json_encode($array),
            ]);
    }

    /** One pending item for the request view, or a 404. */
    public function findForRequestViewOrFail($id)
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->withoutGlobalScope('translate')
            ->with(['translations', 'store.zone', 'store.storage', 'unit', 'module.translations', 'category.parent', 'storage'])
            ->findOrFail($id);
    }

    /** One pending item, or a 404. */
    public function findAnyOrFail($id)
    {
        return TempProduct::withoutGlobalScope(StoreScope::class)->findOrfail($id);
    }
}
