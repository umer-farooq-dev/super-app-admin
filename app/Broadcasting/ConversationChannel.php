<?php

namespace App\Broadcasting;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\DeliveryMan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\Chat\ConversationService;
use App\Services\Chat\UserInfoService;
use App\Support\Vendor\StoreContext;

/**
 * May this party listen to this thread?
 *
 * A conversation participant is a `user_infos` row, not a User/Vendor/DeliveryMan
 * directly, so the authenticated model is first mapped to its `user_infos` id and
 * then checked against the thread's sender and receiver.
 *
 * Every actor arrives through a different guard, so the model class is what says
 * which column to look the party up by.
 */
class ConversationChannel
{
    public function join(mixed $user, mixed $conversationId): bool
    {
        $partyIds = $this->partyIds($user);

        if ($partyIds === [] || blank($conversationId)) {
            return false;
        }

        return Conversation::where('id', $conversationId)
            ->where(fn ($q) => $q->whereIn('sender_id', $partyIds)->orWhereIn('receiver_id', $partyIds))
            ->exists();
    }

    /**
     * The `user_infos` ids this authenticated party may appear as.
     *
     * Admin is a list rather than one value: conversations started from the admin
     * panel store the sentinel 0 as the party, while other paths resolve a real
     * `user_infos` row for the super admin. Both have to be accepted or an admin
     * can be locked out of threads they are genuinely in.
     */
    private function partyIds(mixed $user): array
    {
        $service = app(UserInfoService::class);

        $ids = match (true) {
            $user instanceof Admin => [
                ConversationService::ADMIN_RECEIVER_ID,
                $service->findOrCreateForAdmin()?->id,
            ],
            // Any of the vendor's chat identities: each store's and their own (decision #27).
            $user instanceof Vendor => $service->vendorIdentityIds($user->id),
            // An employee speaks as the stores they are assigned to -- not as the vendor, and
            // not as a store they cannot reach. They had no branch at all, so every thread was
            // refused and the panel showed no live message (Part 1 D6).
            $user instanceof VendorEmployee => array_map(
                fn ($storeId) => $service->idForOwner(UserInfoService::TYPE_STORE, $storeId),
                StoreContext::accessibleStoreIds()
            ),
            $user instanceof DeliveryMan => [$service->findByOwner(UserInfoService::TYPE_DELIVERY_MAN, $user->id)?->id],
            $user instanceof User => [$service->findByOwner(UserInfoService::TYPE_CUSTOMER, $user->id)?->id],
            default => [],
        };

        return array_values(array_filter($ids, static fn ($id) => $id !== null));
    }
}
