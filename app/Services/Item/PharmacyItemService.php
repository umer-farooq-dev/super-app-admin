<?php

namespace App\Services\Item;

use App\CentralLogics\Helpers;
use App\Events\Store\ProductRequestReviewed;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\CommonCondition;
use App\Models\GenericName;
use App\Models\Item;
use App\Models\Module;
use App\Models\ItemSeoData;
use App\Models\MedicineForm;
use App\Models\PharmacyItemDetails;
use App\Models\PharmacyStoreItem;
use App\Models\Unit;
use App\Services\Admin\AdminSidebarCountService;
use App\Services\BaseService;
use App\Services\System\TranslationService;
use App\Traits\Customer\PersonalizationTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Modules\TaxModule\Entities\SystemTaxSetup;

class PharmacyItemService extends BaseService
{
    use PersonalizationTrait;

    private const TRANSLATED_FIELDS = ['name', 'short_description', 'description'];

    private const BULK_COLUMNS = ['Id', 'Name', 'ShortDescription', 'Description', 'Image', 'CategoryId', 'SubCategoryId', 'UnitId', 'Price', 'Strength', 'GenericName', 'MedicineFormId', 'ConditionId', 'Manufacturer', 'UnitValue', 'IsBasic', 'IsPrescriptionRequired', 'Attributes', 'ChoiceOptions', 'Variations', 'Status'];

    // Keys the list headers may sort by. `category` is resolved by sortColumn() to the name of the
    // top-level category the row shows, not this id column.
    public const SORTABLE = [
        'id' => 'items.id',
        'name' => 'items.name',
        'category' => 'items.top_category_id',
        'price' => 'items.price',
        'stores' => 'pharmacy_store_items_count',
        'orders' => 'items.order_count',
        'status' => 'items.status',
    ];

    public function getList(int $moduleId, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->listQuery($moduleId, $filters)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getExportRows(int $moduleId, array $filters = []): SupportCollection
    {
        return $this->listQuery($moduleId, $filters)->get()->values()->map(fn (Item $item, int $index) => [
            translate('messages.SL') => $index + 1,
            translate('messages.Item') => $item->name,
            translate('messages.Category') => $item->category?->name,
            translate('Strength') => $item->pharmacy_item_details?->strength,
            translate('Generic Name') => $item->generic->first()?->generic_name,
            translate('messages.Manufacturer') => $item->pharmacy_item_details?->manufacturer,
            translate('Base Price') => $item->price,
            translate('Store Added') => $item->pharmacy_store_items_count,
            translate('messages.Order') => $item->order_count,
            translate('messages.Status') => $item->status ? translate('messages.Active') : translate('messages.Inactive'),
        ]);
    }

    public function bulkSummary(int $moduleId): array
    {
        return Helpers::bulkDataSummary(Item::storelessQuery()->where('module_id', $moduleId)->where('is_approved', 1));
    }

    public function bulkExportRows(int $moduleId, array $filters): SupportCollection
    {
        return Item::storelessQuery()
            ->with(['pharmacy_item_details', 'generic'])
            ->where('module_id', $moduleId)
            ->where('is_approved', 1)
            ->when(($filters['type'] ?? null) === 'date_wise', fn ($query) => $query->whereBetween('created_at', [$filters['from_date'].' 00:00:00', $filters['to_date'].' 23:59:59']))
            ->when(($filters['type'] ?? null) === 'id_wise', fn ($query) => $query->whereBetween('id', [$filters['start_id'], $filters['end_id']]))
            ->orderBy('id')
            ->get()
            ->map(function (Item $item) {
                $categoryIds = collect(json_decode($item->category_ids ?? '[]', true));
                $details = $item->pharmacy_item_details;

                return [
                    'Id' => $item->id,
                    'Name' => $item->getRawOriginal('name'),
                    'ShortDescription' => $item->getRawOriginal('short_description'),
                    'Description' => $item->getRawOriginal('description'),
                    'Image' => $item->image,
                    'CategoryId' => $categoryIds->firstWhere('position', 1)['id'] ?? $item->category_id,
                    'SubCategoryId' => $categoryIds->firstWhere('position', 2)['id'] ?? '',
                    'UnitId' => $item->unit_id,
                    'Price' => $item->price,
                    'Strength' => $details?->strength,
                    'GenericName' => $item->generic->first()?->generic_name,
                    'MedicineFormId' => $details?->medicine_form_id,
                    'ConditionId' => $details?->common_condition_id,
                    'Manufacturer' => $details?->manufacturer,
                    'UnitValue' => $details?->unit_value,
                    'IsBasic' => (int) $details?->is_basic,
                    'IsPrescriptionRequired' => (int) $details?->is_prescription_required,
                    'Attributes' => $item->attributes,
                    'ChoiceOptions' => $item->choice_options,
                    'Variations' => $item->variations,
                    'Status' => $item->status,
                ];
            });
    }

    public function bulkImport(int $moduleId, SupportCollection $rows, bool $update): array
    {
        if ($rows->isEmpty() || array_diff(self::BULK_COLUMNS, array_keys($rows->first()))) {
            return ['error' => translate('messages.You have uploaded a wrong format file').': '.implode(', ', self::BULK_COLUMNS)];
        }

        $names = $rows->pluck('Name')->map(fn ($name) => trim((string) $name))->filter();
        $repeatedKey = $names->map(fn ($name) => mb_strtolower($name))->duplicates()->first();
        $repeated = $repeatedKey === null ? null : $names->first(fn ($name) => mb_strtolower($name) === $repeatedKey);

        if ($repeated !== null) {
            return ['error' => translate('messages.The same medicine name is used more than once in this file').': '.$repeated];
        }

        foreach ($rows->values() as $index => $row) {
            if ($error = $this->bulkRowError($moduleId, $row, $update)) {
                return ['error' => translate('messages.Row').' '.($index + 2).': '.$error];
            }
        }

        DB::transaction(function () use ($moduleId, $rows, $update) {
            foreach ($rows as $row) {
                $item = $update ? Item::storelessQuery()->where('module_id', $moduleId)->find($row['Id']) : new Item;

                if (! $update) {
                    $item->module_id = $moduleId;
                    $item->store_id = null;
                    $item->is_approved = 1;
                    $item->images = [];
                    $item->food_variations = json_encode([]);
                    $item->add_ons = json_encode([]);
                    $item->discount = 0;
                    $item->discount_type = 'percent';
                    $item->stock = 0;
                }

                $item->name = $row['Name'];
                $item->short_description = $row['ShortDescription'] ?: null;
                $item->description = $row['Description'] ?: null;
                $item->image = $row['Image'] ?: $item->image;
                $item->category_id = $row['SubCategoryId'] ?: $row['CategoryId'];
                $item->category_ids = json_encode(array_values(array_filter([
                    ['id' => (int) $row['CategoryId'], 'position' => 1],
                    $row['SubCategoryId'] ? ['id' => (int) $row['SubCategoryId'], 'position' => 2] : null,
                ])));
                $item->unit_id = $row['UnitId'];
                $item->price = $row['Price'];
                $item->attributes = $row['Attributes'] ?: '[]';
                $item->choice_options = $row['ChoiceOptions'] ?: '[]';
                $item->variations = $row['Variations'] ?: '[]';
                $item->status = $row['Status'] === '' ? 1 : (int) (bool) $row['Status'];
                $item->save();

                PharmacyItemDetails::updateOrCreate(['item_id' => $item->id], [
                    'strength' => $row['Strength'] ?: null,
                    'common_condition_id' => $row['ConditionId'] ?: null,
                    'medicine_form_id' => $row['MedicineFormId'] ?: null,
                    'manufacturer' => $row['Manufacturer'] ?: null,
                    'unit_value' => $row['UnitValue'] ?: null,
                    'is_basic' => (int) (bool) $row['IsBasic'],
                    'is_prescription_required' => (int) (bool) $row['IsPrescriptionRequired'],
                ]);

                $item->generic()->sync($row['GenericName'] !== '' ? [GenericName::firstOrCreate(['generic_name' => $row['GenericName']])->id] : []);

                if ($update) {
                    app(PharmacyStoreItemService::class)->syncItemVariations($item);
                }
            }
        });

        return ['count' => $rows->count(), 'message' => $update ? translate('messages.Items updated successfully') : translate('messages.Items imported successfully')];
    }

    private function bulkRowError(int $moduleId, array $row, bool $update): ?string
    {
        $missing = collect(['Name', 'CategoryId', 'UnitId', 'Price'])->first(fn ($column) => ($row[$column] ?? '') === '');

        return match (true) {
            $update && ! Item::storelessQuery()->where('module_id', $moduleId)->whereKey($row['Id'] ?? null)->exists() => translate('messages.No medicine with this Id').': '.($row['Id'] ?? ''),
            $missing !== null => translate('messages.Please fill all required fields').': '.$missing,
            Item::withoutGlobalScopes()->where('module_id', $moduleId)->whereRaw('LOWER(items.name) = ?', [mb_strtolower(trim((string) $row['Name']))])->when($update, fn ($query) => $query->whereKeyNot($row['Id'] ?? 0))->exists() => translate('messages.A medicine with this name already exists').': '.$row['Name'],
            ! is_numeric($row['Price']) || $row['Price'] < 0 => translate('messages.Price cannot be negative.'),
            // Same limit and count as the form (PharmacyItemRequest), so an import can't bypass it.
            \App\Http\Requests\Pharmacy\PharmacyItemRequest::visibleLength($row['Description'] ?? '') > \App\Http\Requests\Pharmacy\PharmacyItemRequest::DESCRIPTION_MAX_CHARS
                => translate('messages.Long description may not be longer than').' '.\App\Http\Requests\Pharmacy\PharmacyItemRequest::DESCRIPTION_MAX_CHARS.' '.translate('messages.characters').': '.$row['Name'],
            ! Category::where('module_id', $moduleId)->whereKey($row['CategoryId'])->exists() => translate('messages.Category not found').': '.$row['CategoryId'],
            $row['SubCategoryId'] !== '' && ! Category::where('module_id', $moduleId)->where('parent_id', $row['CategoryId'])->whereKey($row['SubCategoryId'])->exists() => translate('messages.Sub category not found').': '.$row['SubCategoryId'],
            ! Unit::whereKey($row['UnitId'])->exists() => translate('messages.Unit not found').': '.$row['UnitId'],
            $row['MedicineFormId'] !== '' && ! MedicineForm::whereKey($row['MedicineFormId'])->exists() => translate('messages.Medicine form not found').': '.$row['MedicineFormId'],
            $row['ConditionId'] !== '' && ! CommonCondition::whereKey($row['ConditionId'])->exists() => translate('messages.Common condition not found').': '.$row['ConditionId'],
            collect(['Attributes', 'ChoiceOptions', 'Variations'])->contains(fn ($column) => $row[$column] !== '' && ! is_array(json_decode($row[$column], true))) => translate('messages.Attributes, ChoiceOptions and Variations must be JSON arrays'),
            default => null,
        };
    }

    public function getRequestList(int $moduleId, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->listQuery($moduleId, $filters)
            ->with(['requesterPharmacyStoreItem.store:id,name'])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getGalleryList(int $moduleId, int $storeId, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return Item::storelessQuery()
            ->with(['category.parent', 'pharmacy_item_details', 'generic'])
            ->where('module_id', $moduleId)
            ->where('is_approved', 1)
            ->where('status', 1)
            ->whereDoesntHave('pharmacyStoreItems', fn ($query) => $query->where('store_id', $storeId))
            ->when(is_numeric($filters['category_id'] ?? null), fn ($query) => $query->where('items.top_category_id', $filters['category_id']))
            ->search($filters['search'] ?? null, ['translations' => 'value'])
            ->latest('items.id')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getStoreRequestList(int $moduleId, int $storeId, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->listQuery($moduleId, $filters)
            ->whereHas('pharmacyStoreItems', fn ($query) => $query->where('store_id', $storeId))
            ->with(['module', 'unit', 'pharmacyStoreItems' => fn ($query) => $query->where('store_id', $storeId)->with(['store', 'storeCategory'])])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getCustomerList(array $filters, array $paginate = []): LengthAwarePaginator
    {
        return $this->customerListQuery($filters, personalise: true)
            ->with(['pharmacy_item_details', 'generic'])
            ->paginate($this->pageSize($paginate), ['items.*'], 'page', $this->pageNumber($paginate));
    }

    public function getCustomerRecentOrdered(array $zoneIds, int $moduleId, mixed $userId, array $paginate = []): LengthAwarePaginator
    {
        $itemService = app(ItemService::class);

        return $this->customerQuery($zoneIds, $moduleId)
            ->select('items.*')
            ->whereHas('orders.order', fn ($order) => $itemService->constrainCustomerOrders($order, $userId, $moduleId))
            ->selectSub(function ($latest) use ($itemService, $userId, $moduleId) {
                $latest->from('order_details')
                    ->join('orders', 'orders.id', '=', 'order_details.order_id')
                    ->selectRaw('MAX(orders.created_at)')
                    ->whereColumn('order_details.item_id', 'items.id');

                $itemService->constrainCustomerOrders($latest, $userId, $moduleId, 'orders.');
            }, 'latest_ordered_at')
            ->orderByDesc('latest_ordered_at')
            ->with(['pharmacy_item_details', 'generic'])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getCustomerCategoryIds(array $filters): array
    {
        return $this->customerListQuery($filters)
            ->reorder()
            ->limit(2000)
            ->get(['items.category_id', 'items.top_category_id'])
            ->flatMap(fn (Item $item) => [$item->top_category_id, $item->category_id])
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function getCustomerGroupCounts(array $filters, bool $byStoreCategory): array
    {
        $query = $this->customerListQuery($filters)->reorder();
        $column = 'items.top_category_id';

        if ($byStoreCategory) {
            $query->join('pharmacy_store_items as grouped_listing', fn ($join) => $join->on('grouped_listing.item_id', '=', 'items.id')
                ->where('grouped_listing.store_id', $filters['store_id']));
            $column = 'grouped_listing.store_category_id';
        }

        return $query->select(DB::raw($column.' AS category_group'), DB::raw('COUNT(*) AS total'))
            ->groupBy(DB::raw($column))
            ->pluck('total', 'category_group')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    private function customerListQuery(array $filters, bool $personalise = false): Builder
    {
        $zoneIds = $filters['zone_ids'];
        $moduleId = $filters['module_id'];
        $categoryIds = array_values(array_filter((array) ($filters['category_ids'] ?? []), 'is_numeric'));
        $search = $filters['search'] ?? null;
        $options = (array) ($filters['filter'] ?? []);
        $priceSort = in_array('high', $options, true) ? 'desc' : (in_array('low', $options, true) ? 'asc' : null);
        $chosenSort = collect(['top_rated', 'popular', 'a_to_z', 'z_to_a', 'new_arrivals'])->first(fn ($option) => in_array($option, $options, true));
        $sort = match ($chosenSort) {
            null => $filters['sort'] ?? 'latest',
            'new_arrivals' => 'latest',
            default => $chosenSort,
        };
        // A sort the customer picked wins over search relevance, as in every other module's search.
        $explicitSort = $priceSort || $chosenSort;
        $min = is_numeric($filters['min_price'] ?? null) ? (float) $filters['min_price'] : null;
        $max = is_numeric($filters['max_price'] ?? null) ? (float) $filters['max_price'] : null;
        $storeId = $filters['store_id'] ?? null;
        $listing = fn ($query) => $query->sellableIn($zoneIds, $moduleId)
            ->when($storeId, fn ($store) => $store->where('pharmacy_store_items.store_id', $storeId))
            ->when($filters['store_category_id'] ?? null, fn ($category, $storeCategoryId) => $category->where('pharmacy_store_items.store_category_id', $storeCategoryId))
            ->when($filters['recommended'] ?? false, fn ($recommended) => $recommended->where('pharmacy_store_items.recommended', 1));
        // The price the list shows (PharmacyStoreItemService::applyZonePrices): the cheapest final
        // price among listings in stock, else among all. Sorting and the price range use it too,
        // so an out-of-stock listing elsewhere can not pull a medicine into a range it is not shown at.
        $finalPrice = "GREATEST(pharmacy_store_items.price - IF(pharmacy_store_items.discount_type = 'percent', pharmacy_store_items.price * pharmacy_store_items.discount / 100, pharmacy_store_items.discount), 0)";
        $shownPrice = fn () => $listing(PharmacyStoreItem::query()->withoutGlobalScopes())
            ->whereColumn('pharmacy_store_items.item_id', 'items.id')
            ->selectRaw("COALESCE(MIN(CASE WHEN pharmacy_store_items.stock > 0 THEN {$finalPrice} END), MIN({$finalPrice}))");

        return $this->customerQuery($zoneIds, $moduleId)
            ->select('items.*')
            ->when($storeId || ($filters['store_category_id'] ?? null) || ($filters['recommended'] ?? false), fn ($query) => $query->whereHas('pharmacyStoreItems', $listing))
            ->when($filters['has_condition'] ?? false, fn ($query) => $query->whereHas('pharmacy_item_details', fn ($details) => $details->whereNotNull('common_condition_id')))
            ->when($categoryIds, fn ($query) => $query->whereHas('category', fn ($category) => $category->whereIn('id', $categoryIds)->orWhereIn('parent_id', $categoryIds)))
            ->when($filters['condition_id'] ?? null, fn ($query, $conditionId) => $query->whereHas('pharmacy_item_details', fn ($details) => $details->where('common_condition_id', $conditionId)))
            ->when($filters['basic'] ?? false, fn ($query) => $query->whereHas('pharmacy_item_details', fn ($details) => $details->where('is_basic', 1)))
            ->when(($filters['discounted'] ?? false) || in_array('discounted', $options, true), fn ($query) => $query->whereHas('pharmacyStoreItems', fn ($query) => $listing($query)->where('discount', '>', 0)))
            ->when($min !== null, fn ($query) => $query->where($shownPrice(), '>=', $min))
            ->when($max !== null, fn ($query) => $query->where($shownPrice(), '<=', $max))
            ->when(is_numeric($filters['rating'] ?? null), fn ($query) => $query->where('items.avg_rating', '>=', (float) $filters['rating']))
            ->when($filters['reviewed'] ?? false, fn ($query) => $query->where('items.rating_count', '>', 0))
            ->when($sort === 'top_rated', fn ($query) => $query->where('items.avg_rating', '>', 0))
            ->when($filters['except_id'] ?? null, fn ($query, $itemId) => $query->whereKeyNot($itemId))
            ->when($filters['featured'] ?? false, fn ($query) => $query->whereIn('items.category_id', Category::select('categories.id')
                ->where(fn ($category) => $category->where(['featured' => 1, 'status' => 1, 'module_id' => $moduleId])
                    ->orWhereHas('parent', fn ($parent) => $parent->where(['featured' => 1, 'status' => 1, 'module_id' => $moduleId])))))
            ->when($sort === 'viewed', fn ($query) => $query->joinSub(
                DB::table('visitor_logs')->selectRaw('visitor_log_id, SUM(visit_count) as total_view_count')->where('visitor_log_type', Item::class)->groupBy('visitor_log_id'),
                'visitor_log_summary', 'visitor_log_summary.visitor_log_id', '=', 'items.id',
            ))
            ->search($search, ['translations' => 'value', 'generic' => 'generic_name'], 'name', ! $explicitSort)
            ->when($priceSort, fn ($query) => $query
                ->addSelect(['zone_min_price' => $shownPrice()])
                ->orderBy('zone_min_price', $priceSort))
            ->when($filters['prefer_category_id'] ?? null, fn ($query, $categoryId) => $query->orderByRaw('items.category_id = ? desc', [$categoryId]))
            // The customer's own picks first, on the default "latest" list only -- an explicit
            // sort, a search or a preferred category keeps its order. Placed before the items.id
            // ordering below: that one is unique, so nothing after it could change the order.
            // Only for the list itself: the category and count queries reorder() it away, so
            // reading the summary for them would be a wasted query.
            ->when($personalise && ($filters['user_id'] ?? null) && ! $search && ! $explicitSort && $sort === 'latest' && ! ($filters['prefer_category_id'] ?? null), fn ($query) => $this->applyItemPersonalization($query, (int) $filters['user_id']))
            ->when(in_array($sort, ['a_to_z', 'z_to_a'], true), fn ($query) => $query->orderBy('items.name', $sort === 'a_to_z' ? 'asc' : 'desc'))
            ->when((! $search || $explicitSort) && ! $priceSort, fn ($query) => $query->orderByDesc(match ($sort) {
                'popular' => 'items.order_count',
                'most_reviewed' => 'items.rating_count',
                'top_rated' => 'items.avg_rating',
                'viewed' => 'visitor_log_summary.total_view_count',
                default => 'items.id',
            }));
    }

    public function searchSuggestRows(array $zoneIds, ?int $moduleId, ?string $name, int $limit): SupportCollection
    {
        $moduleIds = $moduleId ? collect([$moduleId]) : Module::where('module_type', 'pharmacy')->where('status', 1)->pluck('id');

        return $moduleIds->flatMap(fn ($pharmacyModuleId) => $this->customerQuery($zoneIds, (int) $pharmacyModuleId)
            ->withStorage()
            ->with('module.storage')
            ->search($name, ['translations' => 'value', 'generic' => 'generic_name', 'category' => 'name', 'pharmacy_item_details.common_condition' => 'name'], ['name', 'description'])
            ->limit($limit)
            ->get(['items.id', 'items.name', 'items.image', 'items.module_id']))
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'image' => $item->image,
                'image_full_url' => $item->image_full_url,
                'module_id' => $item->module_id,
                'module' => $item->module ? [
                    'id' => $item->module->id,
                    'name' => $item->module->module_name,
                    'image' => $item->module->icon_full_url,
                    'type' => $item->module->module_type,
                ] : null,
            ])
            ->values();
    }

    public function getCustomerSuggestions(array $zoneIds, int $moduleId, ?string $search, array $paginate = []): LengthAwarePaginator
    {
        $items = $this->customerQuery($zoneIds, $moduleId)
            ->search($search, ['translations' => 'value', 'generic' => 'generic_name'])
            ->withStorage()
            ->with('unit')
            ->select(['items.id', 'items.name', 'items.image', 'items.unit_id'])
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        $items->getCollection()->each->makeHidden(['id', 'unit_id']);

        return $items;
    }

    public function findCustomerItem(array $zoneIds, int $moduleId, mixed $identifier, ?int $storeId = null): ?Item
    {
        return $this->customerQuery($zoneIds, $moduleId)
            ->withCount('whislists')
            ->with(['tags', 'reviews' => fn ($reviews) => $reviews->when($storeId, fn ($query) => $query->where('store_id', $storeId))->with('customer.storage')])
            ->when(is_numeric($identifier), fn ($query) => $query->whereKey($identifier), fn ($query) => $query->where('items.slug', $identifier))
            ->first();
    }

    public function customerQuery(array $zoneIds, int $moduleId): Builder
    {
        return Item::storelessQuery()->sellableMedicine($zoneIds, $moduleId);
    }

    public function soldOutsideAdminZone(mixed $id): bool
    {
        $admin = auth('admin')->user();

        if (! $admin || $admin->role_id == 1 || ! $admin->zone_id) {
            return false;
        }

        return PharmacyStoreItem::withoutGlobalScopes()
            ->where('item_id', $id)
            ->whereHas('store', fn ($store) => $store->withoutGlobalScopes()->where('zone_id', '!=', $admin->zone_id))
            ->exists();
    }

    public function findStoreRequest(int $moduleId, int $storeId, mixed $id): ?Item
    {
        $item = $this->find($moduleId, $id);

        return $item && ! $item->is_approved && (int) $item->requesterPharmacyStoreItem()->value('store_id') === $storeId ? $item : null;
    }

    public function createRequest(int $moduleId, int $storeId, array $itemData, array $storeData): Item
    {
        return DB::transaction(function () use ($moduleId, $storeId, $itemData, $storeData) {
            $item = $this->create($moduleId, $itemData, false);

            app(PharmacyStoreItemService::class)->create($item->id, array_merge($storeData, ['store_id' => $storeId]));

            AdminSidebarCountService::flush($moduleId);

            return $item;
        });
    }

    public function updateRequest(Item $item, int $storeId, array $itemData, array $storeData): Item
    {
        return DB::transaction(function () use ($item, $storeId, $itemData, $storeData) {
            $this->update($item, $itemData);

            PharmacyItemDetails::where('item_id', $item->id)->update(['is_rejected' => 0, 'note' => null]);

            $storeItem = $item->requesterPharmacyStoreItem()->where('store_id', $storeId)->first();
            app(PharmacyStoreItemService::class)->update($storeItem, $storeData);

            AdminSidebarCountService::flush($item->module_id);

            return $item;
        });
    }

    public function formData(?Item $item): array
    {
        return [
            'item' => $item,
            'languages' => $this->languages(),
            'translated' => collect($item?->translations ?? [])->groupBy('locale')->map(fn ($rows) => $rows->pluck('value', 'key')->all())->all(),
            'categories' => $this->selectedCategories($item),
            'units' => Helpers::cached_list(Unit::class),
            'genericNames' => Helpers::cached_list(GenericName::class),
            'existingImages' => collect($item?->images ?? [])->map(function ($image) {
                $image = is_array($image) ? $image : ['img' => $image, 'storage' => 'public'];

                return ['img' => $image['img'], 'url' => Helpers::get_full_url('product', $image['img'], $image['storage'])];
            })->all(),
            'medicineForms' => app(MedicineFormService::class)->getActiveOptions(),
            'videoData' => $this->videoData($item),
            'attributes' => Helpers::cached_list(Attribute::class, orderBy: 'name'),
            'selectedAttributeIds' => json_decode($item?->attributes ?? '[]', true) ?: [],
            'choiceOptions' => json_decode($item?->choice_options ?? '[]', true) ?: [],
            'variations' => json_decode($item?->variations ?? '[]', true) ?: [],
            'taxSetup' => Helpers::getTaxSystemType(),
            'taxVatIds' => $item ? $item->taxVats()->pluck('tax_id')->all() : [],
            'openaiEnabled' => (int) data_get(Helpers::get_business_settings('openai_config'), 'status') === 1,
            'defaultLanguage' => Helpers::system_default_language(),
        ];
    }

    public function detailData(Item $item): array
    {
        $translated = collect($item->translations)->groupBy('locale')->map(fn ($rows) => $rows->pluck('value', 'key')->all())->all();
        $languages = $this->languages();
        $categories = $this->selectedCategories($item);

        return [
            'item' => $item->load(['unit', 'pharmacy_item_details.medicine_form', 'alternatives' => fn ($query) => $query->where('items.status', 1), 'alternatives.unit']),
            'languages' => $languages,
            'translated' => $translated,
            'galleryImages' => collect([$item->image_full_url])->merge($item->images_full_url)->filter()->unique()->values()->all(),
            'descriptions' => collect(array_merge(['default'], array_column($languages, 'code')))->mapWithKeys(fn ($code) => [
                $code => $this->safeDescription($code === 'default' ? $item->getRawOriginal('description') : ($translated[$code]['description'] ?? $item->getRawOriginal('description'))),
            ])->all(),
            'mainCategory' => $categories['main'],
            'subCategory' => $categories['sub'],
        ];
    }

    public function languages(): array
    {
        return collect(getWebConfig('language') ?: [])->map(fn ($locale) => [
            'code' => $locale,
            'label' => Helpers::get_language_name($locale).'('.strtoupper($locale).')',
        ])->all();
    }

    public function selectedCategories(?Item $item): array
    {
        $ids = collect(json_decode($item?->category_ids ?? '[]', true))->pluck('id', 'position');
        $categories = Category::whereIn('id', $ids->filter()->values())->get(['id', 'name'])->keyBy('id');

        return [
            'main' => $categories->get($ids->get(1)),
            'sub' => $categories->get($ids->get(2)),
        ];
    }

    private function videoData(?Item $item): array
    {
        $name = $item?->video ? basename($item->video) : '';
        $size = (int) ($item?->video_size ?? 0);

        return [
            'mode' => $item?->video_link ? 'link' : 'file',
            'url' => $item?->video_full_url,
            'name' => $name,
            'size' => $size,
            'size_label' => $size ? strtoupper(pathinfo($name, PATHINFO_EXTENSION) ?: 'video').' '.number_format($size / 1048576, 2).' MB' : '',
            'link' => $item?->video_link,
            'limit_mb' => Helpers::productVideoMaxUploadSizeMb(),
        ];
    }

    public function categoryOptions(int $moduleId, int $parentId, ?string $search, bool $subOnly = false): array
    {
        return Category::translateOnly('name')
            ->where('module_id', $moduleId)
            ->where('parent_id', $parentId)
            ->when($subOnly, fn ($query) => $query->where('position', '>', 0))
            ->search($search, ['translations' => 'value'], 'name', false)
            ->get(['id', 'name'])
            ->map(fn ($category) => ['id' => $category->id, 'text' => $category->name])
            ->all();
    }

    public function conditionOptions(?string $search): array
    {
        return CommonCondition::where('status', 1)
            ->search($search, ['translations' => 'value'], 'name', false)
            ->limit(20)
            ->get(['id', 'name'])
            ->map(fn ($condition) => ['id' => $condition->id, 'text' => $condition->name])
            ->all();
    }

    public function countPending(int $moduleId): int
    {
        return Item::storelessQuery()
            ->where('module_id', $moduleId)
            ->where('is_approved', 0)
            ->whereHas('pharmacy_item_details', fn ($query) => $query->where('is_rejected', 0))
            ->count();
    }

    public function approve(int $moduleId, mixed $id): bool
    {
        return $this->review($moduleId, $id, true);
    }

    public function deny(int $moduleId, mixed $id, ?string $note): bool
    {
        return $this->review($moduleId, $id, false, $note);
    }

    public function safeDescription(?string $html): string
    {
        $allowed = '<p><br><b><strong><i><em><u><ul><ol><li><h1><h2><h3><h4><h5><h6><span>';

        return preg_replace('/<([a-z0-9]+)\b[^>]*>/i', '<$1>', strip_tags((string) $html, $allowed));
    }

    public function find(int $moduleId, mixed $id): ?Item
    {
        return Item::storelessQuery()
            ->withoutGlobalScope('translate')
            ->with(['translations', 'pharmacy_item_details.common_condition', 'generic', 'category.parent', 'alternatives.unit', 'seoData'])
            ->where('module_id', $moduleId)
            ->find($id);
    }

    public function searchAlternatives(int $moduleId, ?string $search, mixed $exceptId = null, ?int $storeId = null): Collection
    {
        return Item::storelessQuery()
            ->where('module_id', $moduleId)
            ->where('is_approved', 1)
            ->where('status', 1)
            ->when($storeId, fn ($query) => $query->whereHas('pharmacyStoreItems', fn ($listing) => $listing->where('store_id', $storeId)->where('status', 1)))
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->search($search, ['translations' => 'value'])
            ->latest('items.id')
            ->limit(10)
            ->get(['items.id', 'items.name', 'items.short_description', 'items.image', 'items.price']);
    }

    public function create(int $moduleId, array $data, bool $isApproved = true): Item
    {
        return DB::transaction(function () use ($moduleId, $data, $isApproved) {
            $item = new Item;
            $item->module_id = $moduleId;
            $item->store_id = null;
            $item->is_approved = $isApproved ? 1 : 0;
            $item->status = 1;
            $item->images = [];
            $item->food_variations = json_encode([]);
            $item->add_ons = json_encode([]);
            $item->discount = 0;
            $item->discount_type = 'percent';

            $this->fill($item, $data);
            $item->save();

            $this->saveRelations($item, $data);

            return $item;
        });
    }

    public function update(Item $item, array $data): Item
    {
        return DB::transaction(function () use ($item, $data) {
            $this->fill($item, $data);
            $item->save();

            $this->saveRelations($item, $data);

            app(PharmacyStoreItemService::class)->syncItemVariations($item);

            return $item;
        });
    }

    public function updateStatus(int $moduleId, mixed $id, mixed $status): bool
    {
        $item = Item::storelessQuery()->where('module_id', $moduleId)->find($id);

        if (! $item) {
            return false;
        }

        $item->status = (int) (bool) $status;

        return $item->save();
    }

    public function delete(int $moduleId, mixed $id): bool
    {
        $item = Item::storelessQuery()->withoutGlobalScope('translate')->where('module_id', $moduleId)->find($id);

        if (! $item) {
            return false;
        }

        DB::transaction(function () use ($item) {
            $item->carts()->delete();
            $item->taxVats()->delete();
            $item->translations()->delete();
            $item->generic()->detach();
            $item->alternatives()->detach();
            DB::table('item_alternatives')->where('alternative_item_id', $item->id)->delete();
            PharmacyStoreItem::withoutGlobalScopes()->where('item_id', $item->id)->delete();
            PharmacyItemDetails::where('item_id', $item->id)->delete();
            $seoImage = ItemSeoData::where('item_id', $item->id)->value('image');
            ItemSeoData::where('item_id', $item->id)->delete();
            $item->delete();

            $this->deleteAfterCommit('item_meta_data/', $seoImage);
        });

        $this->deleteFiles($item->image, $item->images ?? [], $item->video);

        return true;
    }

    private function review(int $moduleId, mixed $id, bool $approved, ?string $note = null): bool
    {
        $item = Item::storelessQuery()->with('requesterPharmacyStoreItem.store')->where('module_id', $moduleId)->where('is_approved', 0)->find($id);

        if (! $item) {
            return false;
        }

        DB::transaction(function () use ($item, $approved, $note) {
            $item->update(['is_approved' => $approved ? 1 : 0]);

            PharmacyItemDetails::where('item_id', $item->id)->update([
                'is_rejected' => $approved ? 0 : 1,
                'note' => $approved ? null : $note,
            ]);
        });

        AdminSidebarCountService::flush($moduleId);

        $store = $item->requesterPharmacyStoreItem?->store;

        if ($store) {
            rescue(fn () => ProductRequestReviewed::dispatch($store, approved: $approved, itemId: $item->id), report: false);
        }

        return true;
    }

    private function listQuery(int $moduleId, array $filters): Builder
    {
        $approval = $filters['approval'] ?? 'approved';

        return Item::storelessQuery()
            ->with(['category.parent', 'pharmacy_item_details', 'generic'])
            ->withCount('pharmacyStoreItems')
            ->where('module_id', $moduleId)
            ->where('is_approved', $approval === 'approved' ? 1 : 0)
            ->when(in_array($approval, ['pending', 'rejected'], true), fn ($query) => $query->whereHas('pharmacy_item_details', fn ($details) => $details->where('is_rejected', $approval === 'rejected' ? 1 : 0)))
            ->when(is_numeric($filters['category_id'] ?? null), fn ($query) => $query->where('items.top_category_id', $filters['category_id']))
            ->when(in_array($filters['status'] ?? null, ['0', '1'], true), fn ($query) => $query->where('items.status', $filters['status']))
            ->when(is_numeric($filters['store_id'] ?? null), fn ($query) => $query->whereHas('pharmacyStoreItems', fn ($listing) => $listing->where('store_id', $filters['store_id'])))
            ->when(
                ItemService::searchedItemId($filters['search'] ?? null),
                // A search that is only a number also finds the medicine with that id, listed
                // first; a nested where keeps no ORDER BY, so the name ranking is skipped here.
                fn ($query, $searchId) => $query
                    ->where(fn ($match) => $match->where('items.id', $searchId)
                        ->orWhere(fn ($byName) => $byName->search($filters['search'], ['translations' => 'value'], 'name', false)))
                    ->when(! isset(self::SORTABLE[$filters['sort'] ?? '']), fn ($ranked) => $ranked->orderByRaw('items.id = ? DESC', [$searchId])),
                fn ($query) => $query->search($filters['search'] ?? null, ['translations' => 'value'], 'name', ! isset(self::SORTABLE[$filters['sort'] ?? ''])),
            )
            ->when(isset(self::SORTABLE[$filters['sort'] ?? '']),
                // items.id breaks ties, so rows sharing a value (a status, a category) keep one order
                // across pages instead of repeating or going missing between them.
                fn ($query) => $query->orderBy($this->sortColumn($filters['sort']), $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc')
                    ->orderBy('items.id', $direction),
                fn ($query) => $query->latest('items.id'));
    }

    /**
     * The column a list header sorts by. The Category column shows the top-level category's name,
     * so it sorts by that name rather than by its id, which reads as no order at all.
     */
    private function sortColumn(string $sort): string|Builder
    {
        return $sort === 'category'
            ? Category::withoutGlobalScopes()->select('categories.name')->whereColumn('categories.id', 'items.top_category_id')->limit(1)
            : self::SORTABLE[$sort];
    }

    private function fill(Item $item, array $data): void
    {
        $item->name = $data['name'][0];
        $item->short_description = $data['short_description'][0];
        $item->description = $data['description'][0] ?? null;
        $item->category_id = $data['sub_category_id'] ?? $data['category_id'];
        $item->category_ids = json_encode(array_values(array_filter([
            ['id' => $data['category_id'], 'position' => 1],
            $data['sub_category_id'] ? ['id' => $data['sub_category_id'], 'position' => 2] : null,
        ])));
        $item->unit_id = $data['unit_id'];
        $item->price = $data['price'];
        $item->attributes = json_encode($data['attribute_ids']);
        $item->choice_options = json_encode($data['choice_options']);
        $item->variations = json_encode($data['variations']);
        $item->stock = 0;

        if ($data['image']) {
            $this->deleteAfterCommit('product/', $item->image);
            $item->image = Helpers::upload('product/', 'png', $data['image']);
        }

        $item->images = $this->resolveImages($item->images ?? [], $data['removed_images'], $data['item_images']);

        [$item->video, $item->video_link] = $this->resolveVideo($item->video, $data);
    }

    private function saveRelations(Item $item, array $data): void
    {
        PharmacyItemDetails::updateOrCreate(['item_id' => $item->id], [
            'strength' => $data['strength'],
            'common_condition_id' => $data['condition_id'],
            'medicine_form_id' => $data['medicine_form_id'],
            'manufacturer' => $data['manufacturer'],
            'unit_value' => $data['unit_value'],
            'is_basic' => $data['is_basic'],
            'is_prescription_required' => $data['is_prescription_required'],
        ]);

        $item->generic()->sync($data['generic_name'] !== ''
            ? [GenericName::firstOrCreate(['generic_name' => $data['generic_name']])->id]
            : []);

        $item->alternatives()->sync($data['alternative_ids']);

        $this->saveSeoData($item, $data);

        $this->saveTaxes($item, $data['tax_ids']);

        foreach (self::TRANSLATED_FIELDS as $field) {
            app(TranslationService::class)->addOrUpdate(
                request: ['lang' => $data['lang'], $field => $data[$field]],
                keyData: $field,
                nameField: $field,
                modelName: Item::class,
                dataId: $item->id,
                dataValue: $item->getRawOriginal($field),
                modelClass: true,
            );
        }
    }

    private function saveTaxes(Item $item, array $taxIds): void
    {
        if (! addon_published_status('TaxModule')) {
            return;
        }

        $item->taxVats()->delete();

        $setup = SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first();

        if ($setup?->tax_type !== 'product_wise') {
            return;
        }

        foreach ($taxIds as $taxId) {
            $item->taxVats()->create(['system_tax_setup_id' => $setup->id, 'tax_id' => $taxId]);
        }
    }

    private function saveSeoData(Item $item, array $data): void
    {
        $seoData = ItemSeoData::firstOrNew(['item_id' => $item->id]);

        if (($data['meta_image_deleted'] || $data['meta_image']) && $seoData->image) {
            $this->deleteAfterCommit('item_meta_data/', $seoData->image);
            $seoData->image = null;
        }

        if ($data['meta_image']) {
            $seoData->image = Helpers::upload('item_meta_data/', $data['meta_image']->getClientOriginalExtension(), $data['meta_image']);
        }

        $seoData->title = $data['meta_title'];
        $seoData->description = $data['meta_description'];
        $seoData->meta_data = Helpers::formatMetaData($data['meta_options'], $seoData->meta_data);
        $seoData->save();
    }

    private function resolveImages(array $images, array $removed, array $uploads): array
    {
        $kept = [];

        foreach ($images as $image) {
            $image = is_array($image) ? $image : ['img' => $image, 'storage' => 'public'];

            if (in_array($image['img'], $removed, true)) {
                $this->deleteAfterCommit('product/', $image['img']);

                continue;
            }

            $kept[] = $image;
        }

        foreach ($uploads as $upload) {
            $kept[] = ['img' => Helpers::upload('product/', 'png', $upload), 'storage' => Helpers::getDisk()];
        }

        return $kept;
    }

    private function resolveVideo(?string $currentVideo, array $data): array
    {
        if ($data['video_upload_type'] === 'link') {
            $this->deleteAfterCommit('product/', $currentVideo);

            return [null, $data['video_link'] ?: null];
        }

        if ($data['video']) {
            $limit = Helpers::productVideoMaxUploadSizeMb();
            $this->deleteAfterCommit('product/', $currentVideo);

            return [Helpers::upload('product/', 'mp4', $data['video'], $limit, VIDEO_EXTENSION), null];
        }

        if ($data['remove_video'] && $currentVideo) {
            $this->deleteAfterCommit('product/', $currentVideo);

            return [null, null];
        }

        return [$currentVideo, null];
    }

    private function deleteAfterCommit(string $dir, ?string $file): void
    {
        if ($file) {
            DB::afterCommit(fn () => Helpers::check_and_delete($dir, $file));
        }
    }

    private function deleteFiles(?string $image, array $images, ?string $video): void
    {
        foreach (array_filter([$image, $video]) as $file) {
            Helpers::check_and_delete('product/', $file);
        }

        foreach ($images as $extra) {
            Helpers::check_and_delete('product/', is_array($extra) ? $extra['img'] : $extra);
        }
    }

    /** A pharmacy store's listing of one item, or null. */
    public function storeListingFor($storeId, $itemId)
    {
        return PharmacyStoreItem::where('store_id', $storeId)->where('item_id', $itemId)->first();
    }
}
