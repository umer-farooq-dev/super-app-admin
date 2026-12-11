<?php

namespace Modules\Rental\Services\Cart;

use Modules\Rental\Entities\RentalCartUserData;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Modules\Rental\Support\CheckoutKey;

class RentalCartUserDataService extends BaseService
{
    public function find(array $context): ?RentalCartUserData
    {
        return $this->ownerScopedQuery($context['user_id'], $context['is_guest'], $context['checkout_key'] ?? null)->first();
    }

    public function findOrNew(array $context): RentalCartUserData
    {
        return $this->ownerScopedQuery($context['user_id'], $context['is_guest'], $context['checkout_key'] ?? null)->firstOrNew();
    }

    public function delete(array $context): void
    {
        $this->ownerScopedQuery($context['user_id'], $context['is_guest'], $context['checkout_key'] ?? null)->delete();
    }

    public function deleteForCustomer(mixed $userId, ?string $checkoutKey): void
    {
        $this->ownerScopedQuery($userId, 0, $checkoutKey)->delete();
    }

    public function ownerScopedQuery(mixed $userId, mixed $isGuest, ?string $checkoutKey): Builder
    {
        return CheckoutKey::scope(RentalCartUserData::where('user_id', $userId)->where('is_guest', $isGuest), $checkoutKey);
    }

}
