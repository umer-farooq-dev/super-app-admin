<?php

namespace App\Services\Marketing;

use App\Models\FlashSaleItem;
use App\Services\BaseService;
use App\Traits\Item\ItemRelationsTrait;
use Illuminate\Pagination\LengthAwarePaginator;
use App\CentralLogics\Helpers;

class FlashSaleItemService extends BaseService
{
    use ItemRelationsTrait;

    private const LIST_COLUMNS = ['id', 'item_id', 'stock', 'sold'];

    /** The members of one sale, with an item-name search, for the admin's product screen. */
    public function getAdminMemberList(mixed $saleId, ?string $search, array $paginate = []): LengthAwarePaginator
    {
        $terms = explode(' ', (string) $search);

        return FlashSaleItem::with(['item.storage', 'item.store.storage'])
            ->where('flash_sale_id', $saleId)
            ->when($search, fn ($query) => $query->whereHas('item', fn ($inner) => $inner->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere('name', 'like', "%{$term}%");
                }
            })))
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function findInSale(mixed $saleId, mixed $itemId): ?FlashSaleItem
    {
        return FlashSaleItem::where('flash_sale_id', $saleId)->where('item_id', $itemId)->first();
    }

    public function findOrFail(mixed $id): FlashSaleItem
    {
        return FlashSaleItem::findOrFail($id);
    }

    public function find(mixed $id): ?FlashSaleItem
    {
        return FlashSaleItem::find($id);
    }

    public function delete(FlashSaleItem $member): bool
    {
        return (bool) $member->delete();
    }

    public function updateStatus(FlashSaleItem $member, mixed $status): bool
    {
        $member->status = $status;

        return $member->save();
    }

    /**
     * What a member row costs once its discount is taken off the item's price.
     *
     * `current_active_discount` asks the item's own standing discount; the other two types compute
     * from the posted figure. Returns `[$discountAmount, $price]`.
     */
    public function priceWithDiscount(mixed $item, array $data): array
    {
        if (($data['discount_type'] ?? null) === 'current_active_discount') {
            $amount = Helpers::product_discount_calculate($item, $item->price, $item->store)['discount_amount'];
        } elseif (($data['discount_type'] ?? null) === 'percent') {
            $amount = ($item->price / 100) * ($data['discount'] ?? 0);
        } else {
            $amount = $data['discount'] ?? 0;
        }

        return [$amount, $item->price - $amount];
    }

    /**
     * Write the member row. The caller does the four refusals in the original's order, because
     * one of them (`discount_amount >= price`) can only be judged after this calculation and the
     * original checked it between assigning `discount_amount` and assigning `price`.
     */
    public function createForSale(array $data, mixed $discountAmount, mixed $price): FlashSaleItem
    {
        $member = new FlashSaleItem;
        $member->flash_sale_id = $data['flash_sale_id'] ?? null;
        $member->item_id = $data['item_id'] ?? null;
        $member->stock = $data['stock'] ?? null;
        $member->available_stock = $data['stock'] ?? null;
        $member->discount_type = $data['discount_type'] ?? null;
        // `?? 0` and not `?? null`: `discount` is NOT NULL with a default of 0.000, and the
        // `current_active_discount` type posts no figure at all -- its rule is
        // `required_if:discount_type,percent,amount`. Writing an explicit null overrode the column
        // default and the insert failed, so that discount type had **never** been able to save
        // (doc section 49, family B). The computed figure lives in `discount_amount` either way.
        $member->discount = $data['discount'] ?? 0;
        $member->discount_amount = $discountAmount;
        $member->price = $price;
        $member->save();

        return $member;
    }

    public function getList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        $zoneIds = $filters['zone_ids'] ?? [];

        return FlashSaleItem::where('flash_sale_id', $filters['flash_sale_id'] ?? null)
            ->where('available_stock', '>', 0)
            ->active()
            ->with(['item' => fn ($query) => $query->with($this->itemRelationSet())])
            ->whereHas('item.store', fn ($query) => $query->whereIn('zone_id', $zoneIds))
            ->whereHas('item', fn ($query) => $query->active())
            ->select(self::LIST_COLUMNS)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The store's own items that are enrolled in a flash sale, for the vendor panel.
     *
     * Deliberately not getList(): that one answers the customer side -- one sale, in stock, active,
     * and inside the request's zones. This one asks the opposite question, "which of my items are in
     * any sale", so it filters on the item's store and nothing else.
     */
    public function getStoreList(mixed $storeId, ?string $search, array $paginate = []): LengthAwarePaginator
    {
        $keywords = array_filter(explode(' ', (string) $search));

        return FlashSaleItem::with(['flashSale', 'item.storage', 'item.unit', 'item.category'])
            ->whereHas('item', fn ($query) => $query->where('store_id', $storeId))
            ->when($search, fn ($query) => $query->whereHas(
                'item',
                fn ($item) => $item->where(function ($inner) use ($keywords) {
                    foreach ($keywords as $keyword) {
                        $inner->orWhere('name', 'like', "%{$keyword}%");
                    }
                })
            ))
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function findActiveRunningForItem(mixed $itemId): ?FlashSaleItem
    {
        return FlashSaleItem::active()
            ->whereHas('flashSale', fn ($query) => $query->active()->running())
            ->where(['item_id' => $itemId])
            ->first();
    }


    public function runningQuery(): mixed
    {
        return FlashSaleItem::Active()->with('flashSale')->whereHas('flashSale', function ($query) {
            $query->Active()->Running();
        });
    }
}
