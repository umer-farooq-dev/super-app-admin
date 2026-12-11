<?php

namespace App\Services\Item;

use App\Models\PharmacyRestockRequest;
use App\Models\PharmacyStoreItem;
use Illuminate\Support\Collection;

class PharmacyRestockRequestService
{
    public function listFor(int $userId): Collection
    {
        return PharmacyRestockRequest::where('user_id', $userId)->latest()->get(['id', 'store_id', 'item_id', 'created_at']);
    }

    public function exists(int $userId, int $storeId, int $itemId): bool
    {
        return PharmacyRestockRequest::where('user_id', $userId)->where('store_id', $storeId)->where('item_id', $itemId)->exists();
    }

    public function create(int $userId, int $storeId, int $itemId): PharmacyRestockRequest
    {
        return PharmacyRestockRequest::firstOrCreate(['user_id' => $userId, 'store_id' => $storeId, 'item_id' => $itemId]);
    }

    public function findListing(int $storeId, int $itemId, int $moduleId): ?PharmacyStoreItem
    {
        return PharmacyStoreItem::withoutGlobalScopes()
            ->where('store_id', $storeId)
            ->where('item_id', $itemId)
            ->where('status', 1)
            ->whereHas('store', fn ($store) => $store->where('module_id', $moduleId))
            ->first();
    }

    public function pendingFor(int $storeId, int $itemId): Collection
    {
        return PharmacyRestockRequest::with('customer:id,cm_firebase_token')
            ->where('store_id', $storeId)
            ->where('item_id', $itemId)
            ->get();
    }

    public function deleteMany(array $ids): void
    {
        PharmacyRestockRequest::whereIn('id', $ids)->delete();
    }
}
