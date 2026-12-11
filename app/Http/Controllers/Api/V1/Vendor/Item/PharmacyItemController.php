<?php

namespace App\Http\Controllers\Api\V1\Vendor\Item;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Pharmacy\VendorPharmacyItemRequest;
use App\Http\Requests\Pharmacy\VendorPharmacyStoreItemApiRequest;
use App\Http\Requests\Vendor\Item\AssignItemsRequest;
use App\Http\Requests\Vendor\Item\ItemIdRequest;
use App\Http\Requests\Vendor\Item\ItemSearchRequest;
use App\Http\Requests\Vendor\Item\ItemStatusRequest;
use App\Http\Requests\Vendor\Item\ItemStockUpdateRequest;
use App\Http\Resources\Common\Item\ItemResource;
use App\Http\Resources\Common\Item\ProductDetailResource;
use App\Http\Resources\Common\Item\ProductListResource;
use App\Http\Resources\Vendor\Item\AssignableItemResource;
use App\Http\Resources\Vendor\Item\StoreCategoryResource;
use App\Models\Item;
use App\Models\PharmacyStoreItem;
use App\Services\Item\ItemService;
use App\Services\Item\PharmacyItemService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Store\StoreCategoryService;
use App\Traits\Api\ApiRequestContextTrait;
use App\Traits\Store\VendorStoreCategoryTrait;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PharmacyItemController extends BaseApiController
{
    use ApiRequestContextTrait;
    use VendorStoreCategoryTrait;

    private const DETAIL_RELATIONS = ['taxVats', 'pharmacy_item_details.medicine_form', 'alternatives.unit', 'alternatives.storage'];

    public function __construct(
        private readonly PharmacyItemService $pharmacyItemService,
        private readonly PharmacyStoreItemService $pharmacyStoreItemService,
        private readonly StoreCategoryService $storeCategoryService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        return $this->listingPage($request, ['search' => $request->input('search'), 'category_id' => $request->input('category_id'), 'status' => $request->input('status')]);
    }

    public function search(ItemSearchRequest $request): JsonResponse
    {
        return $this->listingPage($request, ['search' => $request->input('name'), 'category_id' => $request->input('category_id'), 'store_category_id' => $request->input('store_category_id'), 'status' => $request->input('status')]);
    }

    public function show(Request $request, mixed $id): JsonResponse
    {
        $item = $this->pharmacyItemService->find($this->moduleId($request), $id);
        $storeItem = $item ? $this->pharmacyStoreItemService->findByItem($this->vendorStoreId($request), $item->id) : null;

        if (! $item || (! $item->is_approved && ! $storeItem)) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'product-001');
        }

        $item->load(self::DETAIL_RELATIONS);

        if ($storeItem) {
            $item = $this->pharmacyStoreItemService->itemForStore($storeItem->setRelation('item', $item));
        }

        return $this->responseFormatter(config('response.default_200'), new ProductDetailResource($this->forResource(collect([$item]))->first()));
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->limitDenied($request, adding: true)) {
            return $denied;
        }

        if ($request->filled('item_id')) {
            $listing = app(VendorPharmacyStoreItemApiRequest::class);
            $item = $this->pharmacyItemService->find($this->moduleId($request), $request->input('item_id'));

            if (! $item || ! $item->is_approved) {
                return $this->errorResponse(config('response.default_404'), translate('No data found'), 'product-001');
            }

            if (! $item->status) {
                return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.This medicine is disabled by the admin and cannot be added'), 'item_id');
            }

            $this->pharmacyStoreItemService->create($item->id, $listing->payload());

            return $this->responseFormatter(config('response.default_store_201'));
        }

        $form = app(VendorPharmacyItemRequest::class);
        $this->pharmacyItemService->createRequest($this->moduleId($request), $this->vendorStoreId($request), $form->payload(), $form->storePayload());

        return $this->responseFormatter(array_merge(config('response.default_store_201'), [
            'message' => translate('messages.Item request sent. It will go live once the admin approves it.'),
        ]));
    }

    public function update(ItemIdRequest $request): JsonResponse
    {
        if ($denied = $this->limitDenied($request, adding: false)) {
            return $denied;
        }

        $storeId = $this->vendorStoreId($request);

        if ($item = $this->pharmacyItemService->findStoreRequest($this->moduleId($request), $storeId, $request->input('id'))) {
            $form = app(VendorPharmacyItemRequest::class);
            $this->pharmacyItemService->updateRequest($item, $storeId, $form->payload(), $form->storePayload());

            return $this->responseFormatter(array_merge(config('response.default_update_200'), ['message' => translate('messages.Item request updated and sent for approval')]));
        }

        if (! $storeItem = $this->pharmacyStoreItemService->findByItem($storeId, $request->input('id'))) {
            return $this->notFound();
        }

        $this->pharmacyStoreItemService->update($storeItem, app(VendorPharmacyStoreItemApiRequest::class)->payload());

        return $this->responseFormatter(config('response.default_update_200'));
    }

    public function destroy(ItemIdRequest $request): JsonResponse
    {
        if ($denied = $this->limitDenied($request, adding: false)) {
            return $denied;
        }

        $storeId = $this->vendorStoreId($request);

        if ($this->pharmacyItemService->findStoreRequest($this->moduleId($request), $storeId, $request->input('id'))) {
            $this->pharmacyItemService->delete($this->moduleId($request), $request->input('id'));

            return $this->responseFormatter(config('response.default_delete_200'));
        }

        if (! $storeItem = $this->pharmacyStoreItemService->findByItem($storeId, $request->input('id'))) {
            return $this->notFound();
        }

        $storeItem->delete();

        return $this->responseFormatter(config('response.default_delete_200'));
    }

    public function updateStatus(ItemStatusRequest $request): JsonResponse
    {
        if (! $storeItem = $this->pharmacyStoreItemService->findByItem($this->vendorStoreId($request), $request->input('id'))) {
            return $this->notFound();
        }

        if ($denied = $this->limitDenied($request, adding: $request->boolean('status'))) {
            return $denied;
        }

        $this->pharmacyStoreItemService->updateStatus($storeItem, $request->boolean('status'));

        return $this->responseFormatter(config('response.default_update_200'));
    }

    public function updateRecommended(ItemStatusRequest $request): JsonResponse
    {
        if (! $storeItem = $this->pharmacyStoreItemService->findByItem($this->vendorStoreId($request), $request->input('id'))) {
            return $this->notFound();
        }

        if ($denied = $this->limitDenied($request, adding: false)) {
            return $denied;
        }

        $this->pharmacyStoreItemService->updateRecommended($storeItem, $request->boolean('status'));

        return $this->responseFormatter(array_merge(config('response.default_update_200'), ['message' => translate('messages.Product recommended status updated')]));
    }

    public function updateStock(ItemStockUpdateRequest $request): JsonResponse
    {
        if (! $storeItem = $this->pharmacyStoreItemService->findByItem($this->vendorStoreId($request), $request->input('product_id'))) {
            return $this->notFound();
        }

        $types = is_array($request->input('type')) ? $request->input('type') : json_decode((string) $request->input('type'), true);
        $variantStocks = [];

        foreach (is_array($types) ? $types : [] as $index => $type) {
            if (! is_scalar($type)) {
                continue;
            }

            $variantStocks[$type] = (int) abs((int) $request->input('stock_'.$index.'_'.str_replace('.', '_', $type), 0));
        }

        $this->pharmacyStoreItemService->updateStock($storeItem, (int) abs((int) $request->input('current_stock', 0)), $variantStocks);

        return $this->responseFormatter(array_merge(config('response.default_update_200'), ['message' => translate('Updated successfully')]));
    }

    public function lowStock(Request $request): JsonResponse
    {
        $storeItems = $this->pharmacyStoreItemService->getLowStockList(
            $this->moduleId($request), ['store_id' => $this->vendorStoreId($request)], $this->pageParams($request),
        );

        return $this->pagedResponse($this->asItems($storeItems), ProductListResource::class);
    }

    public function requestList(Request $request): JsonResponse
    {
        $status = in_array($request->input('status'), ['pending', 'rejected'], true) ? $request->input('status') : 'all';

        $items = $this->pharmacyItemService->getStoreRequestList(
            $this->moduleId($request), $this->vendorStoreId($request), ['search' => $request->input('name'), 'approval' => $status], $this->pageParams($request),
        );

        $items->setCollection($this->forResource($items->getCollection()->map(
            fn (Item $item) => $this->pharmacyStoreItemService->itemForStore($item->pharmacyStoreItems->first()->setRelation('item', $item))
        )));

        return $this->pagedResponse($items, ProductListResource::class);
    }

    public function gallery(Request $request): JsonResponse
    {
        if ($this->vendorStore($request)?->module_type !== 'pharmacy') {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.The product gallery is only for pharmacy stores'), 'pharmacy-only');
        }

        if (! $this->vendorStore($request)?->item_section) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Permission denied'), 'item_section');
        }

        $items = $this->pharmacyItemService->getGalleryList(
            $this->moduleId($request), $this->vendorStoreId($request), ['search' => $request->input('name'), 'category_id' => $request->input('category_id')], $this->pageParams($request),
        );

        $items->setCollection($this->forResource($items->getCollection()));

        return $this->pagedResponse($items, ProductListResource::class);
    }

    public function storeCategoryList(Request $request): JsonResponse
    {
        if ($blocked = $this->guardStoreCategory($request)) {
            return $blocked;
        }

        $storeId = $this->vendorStoreId($request);
        $categories = $this->storeCategoryService->getList(
            filters: ['store_id' => $storeId, 'search' => $request->query('search'), 'priority' => $request->query('priority')],
            paginate: $this->pageParams($request),
        );

        $counts = $this->pharmacyStoreItemService->storeCategoryCounts($storeId, $categories->getCollection()->pluck('id')->all());
        $categories->getCollection()->each(fn ($category) => $category->setAttribute('items_count', $counts[$category->id] ?? 0));

        return $this->pagedResponse($categories, StoreCategoryResource::class);
    }

    public function storeCategoryItems(Request $request, mixed $id): JsonResponse
    {
        if ($blocked = $this->guardStoreCategory($request)) {
            return $blocked;
        }

        return $this->pagedResponse(
            $this->pharmacyStoreItemService->getStoreCategoryItems($this->vendorStoreId($request), $id, $this->pageParams($request)),
            ItemResource::class,
        );
    }

    public function assignableItems(Request $request, mixed $id): JsonResponse
    {
        if ($blocked = $this->guardStoreCategory($request)) {
            return $blocked;
        }

        $storeId = $this->vendorStoreId($request);

        if (! $category = $this->storeCategoryService->findOwned($id, $storeId)) {
            return $this->storeCategoryNotFound();
        }

        $items = $this->pharmacyStoreItemService->getAssignableList(
            storeId: $storeId,
            storeCategoryId: (int) $category->id,
            search: $request->query('search'),
            paginate: $this->pageParams($request),
        );

        $moduleType = $this->vendorModuleType($request);

        return $this->responseFormatter(config('response.default_200'), [
            'category' => ['id' => (int) $category->id, 'name' => $category->name],
            'unassigned_count' => $this->pharmacyStoreItemService->unassignedCount($storeId),
            'data' => collect($items->items())
                ->map(fn (Item $item) => (new AssignableItemResource($item, (int) $category->id, $moduleType))->resolve())
                ->values()
                ->all(),
            'pagination' => $this->paginateFormatter($items),
        ]);
    }

    public function assignItems(AssignItemsRequest $request): JsonResponse
    {
        if ($blocked = $this->guardStoreCategory($request)) {
            return $blocked;
        }

        $storeId = $this->vendorStoreId($request);

        if (! $category = $this->storeCategoryService->findOwned($request->input('category_id'), $storeId)) {
            return $this->storeCategoryNotFound();
        }

        if (! $category->status) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.This store category is inactive'), 'category_id');
        }

        if ($unlisted = $this->pharmacyStoreItemService->unlistedItemIds($storeId, $request->itemIds())) {
            return $this->errorResponse(
                config('response.unprocessable_entity_422'),
                translate('messages.These items are not listed in your store').': '.implode(', ', $unlisted),
                'item_ids',
            );
        }

        $assigned = $this->pharmacyStoreItemService->syncStoreCategoryAssignment(
            storeId: $storeId,
            storeCategoryId: (int) $category->id,
            itemIds: $request->itemIds(),
        );

        return $this->responseFormatter(config('response.default_update_200'), [
            'message' => translate('messages.Items assigned successfully'),
            'assigned_count' => $assigned,
        ]);
    }

    public function categoryItems(Request $request, mixed $id): JsonResponse
    {
        return $this->pagedResponse(
            $this->pharmacyStoreItemService->getCategoryItems(
                storeId: $this->vendorStoreId($request),
                categoryId: $id,
                subCategory: $request->input('sub_category') == 1,
                paginate: $this->pageParams($request),
            ),
            ItemResource::class,
        );
    }

    private function listingPage(Request $request, array $filters): JsonResponse
    {
        return $this->pagedResponse(
            $this->asItems($this->pharmacyStoreItemService->getStoreList($this->vendorStoreId($request), $filters, $this->pageParams($request))),
            ProductListResource::class,
        );
    }

    private function asItems(LengthAwarePaginator $storeItems): LengthAwarePaginator
    {
        return $storeItems->setCollection($this->forResource($storeItems->getCollection()->map(
            fn (PharmacyStoreItem $storeItem) => $this->pharmacyStoreItemService->itemForStore($storeItem)
        )));
    }

    private function forResource(Collection $items): EloquentCollection
    {
        $items = EloquentCollection::make($items->all());

        app(ItemService::class)->loadProductRelations($items);

        return $items->each(fn (Item $item) => $this->withPharmacyFields($item));
    }

    private function withPharmacyFields(Item $item): Item
    {
        $details = $item->pharmacy_item_details;

        return $item->forceFill([
            'strength' => $details?->strength,
            'medicine_form_id' => $details?->medicine_form_id,
            'is_rejected' => (int) ($details?->is_rejected ?? 0),
            'note' => $details?->is_rejected ? $details->note : null,
        ]);
    }

    private function limitDenied(Request $request, bool $adding): ?JsonResponse
    {
        $error = $this->pharmacyStoreItemService->storeLimitError($this->vendorStore($request), $adding);

        return $error ? $this->errorResponse(config('response.forbidden_403'), $error, 'permission-denied') : null;
    }

    private function notFound(): JsonResponse
    {
        return $this->errorResponse(config('response.default_404'), translate('No data found'), 'product-001');
    }

    private function moduleId(Request $request): int
    {
        return (int) $this->vendorStore($request)?->module_id;
    }
}
