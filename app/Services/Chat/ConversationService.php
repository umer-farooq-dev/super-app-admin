<?php

namespace App\Services\Chat;

use App\Models\Store;

use App\Models\Conversation;
use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\Customer\UserService;
use App\Services\Order\OrderService;
use App\Services\Vendor\VendorService;
use Modules\Rental\Services\Trip\TripsService;
use Modules\RideShare\Services\Ride\RideCountService;
use Modules\Service\Services\ServiceBookingService;
use App\Support\Notification\Chat\ChatListBroadcaster;
use App\Models\Message;
use App\Models\UserInfo;
use App\Models\DeliveryMan;
use App\Models\User;
use App\Models\Order;

class ConversationService extends BaseService
{
    public const ADMIN_RECEIVER_ID = 0;
    public const USER_INFO_RELATIONS = ['user', 'vendor.stores', 'delivery_man'];
    private const ACTIVE_ORDER_STATUSES = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'];
    private const ACTIVE_TRIP_STATUSES = ['pending', 'confirmed', 'ongoing', 'completed'];
    private const ACTIVE_RIDE_STATUSES = ['pending', 'accepted', 'ongoing'];
    private const PARTY_RELATIONS = [
        'sender.user.storage',
        'sender.vendor.storage',
        'sender.vendor.stores.storage',
        'sender.delivery_man.storage',
        'receiver.user.storage',
        'receiver.vendor.storage',
        'receiver.vendor.stores.storage',
        'receiver.delivery_man.storage',
        'last_message',
    ];
    public function getList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->listQuery($filters)
            ->orderBy('last_message_time', 'DESC')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }
    public function getSearchList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        $keywords = explode(' ', (string) ($filters['name'] ?? ''));

        return $this->listQuery($filters)
            ->where(fn ($query) => $query
                ->whereHas('sender', fn ($sender) => $this->matchName($sender, $keywords))
                ->orWhereHas('receiver', fn ($receiver) => $this->matchName($receiver, $keywords)))
            ->orderBy('last_message_time', 'DESC')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }
    /**
     * The vendor panel's inbox.
     *
     * Not `getList()`: that one filters by counterparty type for the API and loads the thread query's
     * standard relations. This screen hides the viewer's own side of each thread behind
     * `whereKeyNot`, so the list can show who the vendor is talking to, and offers a name/phone
     * search plus an unread-only filter.
     */
    public function getVendorPanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $viewerInfoId = $filters['viewer_info_id'] ?? null;

        return $this->vendorPanelQuery($filters)
            ->orderBy('last_message_time', 'DESC')
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function countVendorPanelThreads(mixed $viewerInfoId): int
    {
        return Conversation::whereUser($viewerInfoId)->count();
    }

    public function countVendorPanelUnread(mixed $viewerInfoId): int
    {
        return $this->unreadScope(Conversation::whereUser($viewerInfoId), $viewerInfoId)->count();
    }

    private function vendorPanelQuery(array $filters = []): mixed
    {
        $viewerInfoId = $filters['viewer_info_id'] ?? null;
        $terms = $filters['search'] ? explode(' ', (string) $filters['search']) : [];

        $query = Conversation::with([
            'sender' => fn ($sender) => $sender->whereKeyNot($viewerInfoId),
            'receiver' => fn ($receiver) => $receiver->whereKeyNot($viewerInfoId),
            'sender.user',
            'receiver.user',
            'last_message',
        ])->whereUser($viewerInfoId);

        if ($terms !== []) {
            $byName = function ($party) use ($terms) {
                foreach ($terms as $term) {
                    $party->where('f_name', 'like', "%{$term}%")
                        ->orWhere('l_name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%");
                }
            };

            $query->where(fn ($group) => $group
                ->whereHas('sender', $byName)
                ->orWhereHas('receiver', $byName));
        }

        if ($filters['unread_only'] ?? false) {
            $this->unreadScope($query, $viewerInfoId);
        }

        return $query;
    }

    /**
     * Threads with something the viewer has not read.
     *
     * The badge counts a thread only when the **last** message came from the other party, which is
     * what the CASE expression decides — `conversations.sender_id` is not reliably the counterparty.
     */
    private function unreadScope(mixed $query, mixed $viewerInfoId): mixed
    {
        $viewerInfoId = (int) $viewerInfoId;

        return $query->where('unread_message_count', '>', 0)
            ->whereHas('last_message', fn ($builder) => $builder->whereColumn('messages.sender_id', DB::raw(
                "CASE WHEN conversations.sender_id = {$viewerInfoId} THEN conversations.receiver_id ELSE conversations.sender_id END"
            )));
    }

    public function findThread(mixed $conversationId, mixed $viewerInfoId = null): ?Conversation
    {
        return $this->threadQuery()
            ->when($viewerInfoId, fn ($query) => $query->whereUser($viewerInfoId))
            ->find($conversationId);
    }
    public function findThreadBetween(mixed $senderInfoId, mixed $receiverInfoId): ?Conversation
    {
        return $this->betweenQuery($senderInfoId, $receiverInfoId)
            ->with(self::PARTY_RELATIONS)
            ->first();
    }
    public function openThread(mixed $senderInfoId, string $senderType, mixed $receiverInfoId, ?string $receiverType): Conversation
    {
        $conversation = $this->betweenQuery($senderInfoId, $receiverInfoId)->first();

        if ($conversation) {
            return $conversation;
        }

        $conversation = new Conversation();
        $conversation->sender_id = $senderInfoId;
        $conversation->sender_type = $senderType;
        $conversation->receiver_id = $receiverInfoId;
        $conversation->receiver_type = $receiverType;
        $conversation->unread_message_count = 0;
        $conversation->last_message_time = Carbon::now()->toDateTimeString();
        $conversation->save();

        return Conversation::find($conversation->id);
    }
    public function counterpartyInfoId(mixed $conversationId, mixed $viewerInfoId): mixed
    {
        // Held to conversations the viewer is part of. The id comes from the request, and for a
        // thread the viewer is not in, "the other side" fell back to its sender -- so walking ids
        // revealed who talks to whom across stores and let the viewer message them. Callers
        // already treat null as "no data found".
        $conversation = Conversation::withoutGlobalScopes()
            ->whereUser($viewerInfoId)
            ->find($conversationId, ['id', 'sender_id', 'receiver_id']);

        if (! $conversation) {
            return null;
        }

        $otherId = $conversation->sender_id == $viewerInfoId
            ? $conversation->receiver_id
            : $conversation->sender_id;

        $other = app(UserInfoService::class)->find($otherId);

        return $other?->admin_id ? self::ADMIN_RECEIVER_ID : $otherId;
    }
    public function registerMessage(Conversation $conversation, mixed $messageId, mixed $sentAt = null): void
    {
        $conversation->unread_message_count = $conversation->unread_message_count
            ? $conversation->unread_message_count + 1
            : 1;
        $conversation->last_message_id = $messageId;
        $conversation->last_message_time = $sentAt ?? Carbon::now()->toDateTimeString();
        $conversation->save();
    }
    public function clearUnread(Conversation $conversation, mixed $viewerInfoId): void
    {
        $lastMessage = $conversation->last_message;

        if ($lastMessage && $lastMessage->sender_id != $viewerInfoId) {
            $conversation->unread_message_count = 0;
            $conversation->save();

            // The badge just cleared on this device; tell the party's other open
            // sessions so their list drops the count too. Only when it actually
            // reset, so an already-read thread does not broadcast on every open.
            ChatListBroadcaster::seen($conversation->id);
        }
    }
    public function customerEngagementCount(?Conversation $conversation, mixed $customerId): int
    {
        [$type, $party] = $this->counterparty($conversation, [
            UserInfoService::TYPE_VENDOR,
            UserInfoService::TYPE_DELIVERY_MAN,
        ]);

        if ($type === UserInfoService::TYPE_VENDOR) {
            // The store this chat identity speaks for (multi-store plan, decision #27).
            $store = $this->partyStore($party);

            if ($store?->module_type === 'rental' && addon_published_status('Rental')) {
                return app(TripsService::class)->countUnpaidActive($customerId, $store->id, self::ACTIVE_TRIP_STATUSES);
            }

            if ($store?->module_type === 'service' && addon_published_status('Service')) {
                return app(ServiceBookingService::class)->countActive(['user_id' => $customerId, 'provider_id' => $store->id]);
            }

            return app(OrderService::class)->countByStatuses(['user_id' => $customerId, 'store_id' => $store?->id], self::ACTIVE_ORDER_STATUSES);
        }

        if ($type === UserInfoService::TYPE_DELIVERY_MAN) {
            $deliveryMan = app(DeliveryManService::class)->findWithoutReviews($party->deliveryman_id);

            $count = app(OrderService::class)->countByStatuses(['user_id' => $customerId, 'delivery_man_id' => $deliveryMan->id], self::ACTIVE_ORDER_STATUSES);

            if ($count <= 0 && addon_published_status('RideShare')) {
                $count = app(RideCountService::class)->countByStatuses(['customer_id' => $customerId, 'driver_id' => $deliveryMan->id], self::ACTIVE_RIDE_STATUSES);
            }

            return $count;
        }

        return 1;
    }
    /** The store a vendor-side chat identity speaks for; an identity from before Phase 6, the vendor's first. */
    private function partyStore(mixed $party): ?Store
    {
        $storeId = $party->store_id ?: app(UserInfoService::class)->defaultStoreId($party->vendor_id);

        return $storeId ? Store::withoutGlobalScopes()->with('module:id,module_type')->find($storeId) : null;
    }

    public function vendorEngagementCount(?Conversation $conversation, mixed $storeId, ?string $storeModuleType = null): int
    {
        [$type, $party] = $this->counterparty($conversation, [
            UserInfoService::TYPE_CUSTOMER,
            UserInfoService::TYPE_DELIVERY_MAN,
        ]);

        if ($type === UserInfoService::TYPE_CUSTOMER) {
            $user = app(UserService::class)->find($party->user_id);

            if ($storeModuleType === 'service' && addon_published_status('Service')) {
                return app(ServiceBookingService::class)->countActive(['provider_id' => $storeId, 'user_id' => $user->id]);
            }

            return app(OrderService::class)->countByStatuses(['store_id' => $storeId, 'user_id' => $user->id], self::ACTIVE_ORDER_STATUSES);
        }

        if ($type === UserInfoService::TYPE_DELIVERY_MAN) {
            $deliveryMan = app(DeliveryManService::class)->findWithoutReviews($party->deliveryman_id);

            return app(OrderService::class)->countByStatuses(['store_id' => $storeId, 'delivery_man_id' => $deliveryMan->id], self::ACTIVE_ORDER_STATUSES);
        }

        return 0;
    }
    public function deliveryManEngagementCount(?Conversation $conversation, mixed $deliveryManId): int
    {
        [$type, $party] = $this->counterparty($conversation, [
            UserInfoService::TYPE_VENDOR,
            UserInfoService::TYPE_CUSTOMER,
        ]);

        if ($type === UserInfoService::TYPE_VENDOR) {
            return app(OrderService::class)->countByStatuses(['delivery_man_id' => $deliveryManId, 'store_id' => $this->partyStore($party)?->id], self::ACTIVE_ORDER_STATUSES);
        }

        if ($type === UserInfoService::TYPE_CUSTOMER) {
            $user = app(UserService::class)->find($party->user_id);

            $count = app(OrderService::class)->countByStatuses(['delivery_man_id' => $deliveryManId, 'user_id' => $user->id], self::ACTIVE_ORDER_STATUSES);

            if ($count <= 0 && addon_published_status('RideShare')) {
                $count = app(RideCountService::class)->countByStatuses(['driver_id' => $deliveryManId, 'customer_id' => $user->id], self::ACTIVE_RIDE_STATUSES);
            }

            return $count;
        }

        return 1;
    }
    public function unreadCountForUser(mixed $userId): int
    {
        // Only threads whose last message came from the other party: the sender has nothing to read.
        return $this->unreadScope(Conversation::whereUser($userId), $userId)->count();
    }
    private function threadQuery(): mixed
    {
        return Conversation::with(self::PARTY_RELATIONS);
    }
    private function betweenQuery(mixed $senderInfoId, mixed $receiverInfoId): mixed
    {
        return Conversation::whereConversation($senderInfoId, $receiverInfoId);
    }
    private function counterparty(?Conversation $conversation, array $typePrecedence): array
    {
        if (! $conversation) {
            return [null, null];
        }

        foreach ($typePrecedence as $type) {
            if ($conversation->sender_type === $type && $conversation->sender) {
                return [$type, $conversation->sender];
            }

            if ($conversation->receiver_type === $type && $conversation->receiver) {
                return [$type, $conversation->receiver];
            }
        }

        return [null, null];
    }
    private function listQuery(array $filters): mixed
    {
        $viewerInfoId = $filters['viewer_info_id'] ?? null;
        $viewerType = $filters['viewer_type'] ?? null;
        $type = $filters['type'] ?? null;

        return $this->threadQuery()
            ->whereUser($viewerInfoId)
            ->when($type, fn ($query) => $query->where(fn ($scoped) => $scoped
                ->where(fn ($q) => $q->where('receiver_type', $type)->where('sender_type', $viewerType))
                ->orWhere(fn ($q) => $q->where('sender_type', $type)->where('receiver_type', $viewerType))));
    }
    private function matchName(mixed $query, array $keywords): void
    {
        foreach ($keywords as $keyword) {
            $query->where('f_name', 'like', "%{$keyword}%")
                ->orWhere('l_name', 'like', "%{$keyword}%");
        }
    }

    /**
     * The admin store-detail conversation list.
     *
     * Its own query rather than `getVendorPanelList()`: that one hides the viewer's side of each
     * thread and offers an unread filter, while this screen shows both parties and searches names
     * **and phone numbers**, which `matchName()` does not cover.
     */
    public function adminStoreThreadQuery(mixed $viewerInfoId, array $key)
    {
        return Conversation::with(['sender', 'receiver', 'last_message'])
            ->whereUser($viewerInfoId)
            ->when($key !== [], function ($qu) use ($key) {
                $qu->where(function ($qu) use ($key) {
                    $qu->whereHas('sender', function ($query) use ($key) {
                        foreach ($key as $value) {
                            $query->where('f_name', 'like', "%{$value}%")->orWhere('l_name', 'like', "%{$value}%")->orWhere('phone', 'like', "%{$value}%");
                        }
                    })->orWhereHas('receiver', function ($query1) use ($key) {
                        foreach ($key as $value) {
                            $query1->where('f_name', 'like', "%{$value}%")->orWhere('l_name', 'like', "%{$value}%")->orWhere('phone', 'like', "%{$value}%");
                        }
                    });
                });
            });
    }

    /**
     * One thread by id, with nothing loaded.
     *
     * **Not** `findThread()`, which eager-loads both parties and all their sub-relations; the admin
     * view reads only the thread's `receiver_id` off this row.
     */
    public function adminFind(mixed $conversationId): ?Conversation
    {
        return Conversation::find($conversationId);
    }

    /** A page of the conversations of one chat user, with what the list renders. */
    public function pageForUserInfo($userInfoId)
    {
        return Conversation::with([
                    'sender.user', 'sender.delivery_man',
                    'receiver.user', 'receiver.delivery_man',
                    'last_message',
                ])->WhereUser($userInfoId)->paginate(8);
    }

    /** The admin's conversation list query, with each party's relations and the last message. */
    public function adminListQuery()
    {
        return Conversation::with([
            'sender' => fn ($query) => $query->with(self::USER_INFO_RELATIONS),
            'receiver' => fn ($query) => $query->with(self::USER_INFO_RELATIONS),
            'last_message',
        ])->WhereUserType('admin');
    }

    /** How many conversations the admin has. */
    public function adminConversationCount()
    {
        return Conversation::whereUserType('admin')->count();
    }

    /** The admin's conversations as a query. */
    public function adminConversationsQuery()
    {
        return Conversation::whereUserType('admin');
    }

    /** One conversation with its last message and both parties, or null. */
    public function findWithPartiesById($conversation_id)
    {
        return Conversation::with(['last_message', 'receiver', 'sender'])->find($conversation_id);
    }

    /** A conversation's messages with the order each refers to. */
    public function messagesWithOrder($conversation_id)
    {
        return Message::with('order')->where(['conversation_id' => $conversation_id])->get();
    }

    /** One chat user with the relations the panel shows, or null. */
    public function findUserInfoWithRelations($id)
    {
        return UserInfo::with(self::USER_INFO_RELATIONS)->find($id);
    }

    /** The chat user record of an admin, or null. */
    public function findAdminUserInfo($admin)
    {
        return UserInfo::where('admin_id',$admin->id)->first();
    }

    /** A delivery man of any kind (the delivery-only scope is lifted), or null. */
    public function findDeliveryManAnyKind($user_id)
    {
        return DeliveryMan::withoutGlobalScope('delivery_only')->find($user_id);
    }

    /** The chat user record of a delivery man, or null. */
    public function findDeliveryManUserInfo($user)
    {
        return UserInfo::where('deliveryman_id', $user->id)->first();
    }

    /** One customer or null. */
    public function findCustomer($user_id)
    {
        return User::find($user_id);
    }

    /** The chat user record of a customer, or null. */
    public function findCustomerUserInfo($user)
    {
        return UserInfo::where('user_id', $user->id)->first();
    }

    /** The conversation between the admin and a chat user, or null. */
    public function findWithAdmin($receiver)
    {
        return Conversation::whereConversation($receiver->id,0)->first();
    }

    /** One conversation or null. */
    public function findConversation($conversation)
    {
        return Conversation::find($conversation->id);
    }

    /** Marks the other side's unseen messages in a conversation as seen. */
    public function markSeenForAdmin($conversation, $mine)
    {
        return Message::where('conversation_id', $conversation->id)
            ->whereNotIn('sender_id', $mine)
            ->where('is_seen', '!=', 1)
            ->update(['is_seen' => 1]);
    }

    /** Whether the customer has placed an order with the store. */
    public function storeHasOrderFrom($storeId, $receiverId)
    {
        return \App\Models\Order::where(['store_id' => $storeId, 'user_id' => $receiverId])->exists();
    }

    /** Whether the customer has booked the service provider (Service module). */
    public function providerHasBookingFrom($storeId, $receiverId)
    {
        return \Modules\Service\Entities\ServiceBooking::where(['provider_id' => $storeId, 'user_id' => $receiverId])->exists();
    }

    /** Whether the delivery man is the store's own or has carried its orders. */
    public function storeMayMessageDeliveryMan($receiverId, $storeId)
    {
        return \App\Models\DeliveryMan::whereKey($receiverId)
                ->where(fn ($query) => $query->where('store_id', $storeId)
                    ->orWhereHas('orders', fn ($orders) => $orders->where('store_id', $storeId)))
                ->exists();
    }
}
