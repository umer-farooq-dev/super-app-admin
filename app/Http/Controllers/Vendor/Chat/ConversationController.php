<?php

namespace App\Http\Controllers\Vendor\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Chat\SendMessageRequest;
use App\Services\Chat\ConversationService;
use App\Services\Chat\MessageService;
use App\Services\Chat\UserInfoService;
use App\Services\Customer\UserService;
use App\Services\DeliveryMan\DeliveryManService;
use App\Support\Notification\Chat\ChatBroadcaster;
use App\Support\Notification\Chat\ChatListBroadcaster;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\Reverb\ReverbChannels;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * The store's inbox: threads with customers and with delivery men.
 *
 * Every model touch moved to the chat services the API controllers already use —
 * `ConversationService`, `MessageService`, `UserInfoService`. The two find-or-create blocks for
 * `UserInfo` are `UserInfoService::findByOwner()`, whose `buildProfile()` fills exactly the same
 * columns the controller filled by hand.
 *
 * Stays on `Controller`: `index()` answers the inbox's infinite scroll with JSON, and
 * `ControllerInterface` types `index()` as `View|Collection|LengthAwarePaginator|RedirectResponse|null`,
 * which cannot express that (§5 D1).
 */
class ConversationController extends Controller
{
    public function __construct(
        protected ConversationService $conversationService,
        protected MessageService $messageService,
        protected UserInfoService $userInfoService,
        protected UserService $userService,
        protected DeliveryManService $deliveryManService,
    ) {
    }

    public function index(Request $request): View|JsonResponse
    {
        $viewerInfoId = $this->viewerInfoId();

        if (! $viewerInfoId) {
            return $this->emptyInbox($request);
        }

        $conversations = $this->conversationService->getVendorPanelList([
            'viewer_info_id' => $viewerInfoId,
            'search' => $request->query('key'),
            'unread_only' => $request->boolean('unread'),
        ], ['per_page' => 8, 'page' => $request->input('page', 1)]);

        $this->attachOwnSide($conversations->getCollection(), $viewerInfoId);

        if ($request->ajax()) {
            return $this->listFragment($conversations);
        }

        $filtered = $request->query('key') || $request->boolean('unread');

        return view('vendor-views.messages.index', [
            'conversations' => $conversations,
            'chatListChannel' => $this->chatListChannel(),
            'total_conversations' => $filtered
                ? $this->conversationService->countVendorPanelThreads($viewerInfoId)
                : $conversations->total(),
            'unread_conversations' => $this->conversationService->countVendorPanelUnread($viewerInfoId),
        ]);
    }

    public function view(mixed $conversation_id, mixed $user_id): JsonResponse
    {
        $viewerInfoId = $this->viewerInfoId();

        abort_if(! $viewerInfoId, 404);

        $conversation = $this->conversationService->findThread($conversation_id, $viewerInfoId);

        abort_if($conversation === null, 404);

        // Seen is about who is *not* reading, so it is keyed on the viewer — this vendor — rather
        // than on the {user_id} in the URL. That parameter comes from the list, which picks the
        // conversation's sender unless the sender is an admin; in a thread the vendor started, that
        // is the vendor itself, so the panel used to mark its own messages read and never the
        // customer's.
        $this->messageService->markSeenForViewer($conversation->id, $viewerInfoId);
        $this->conversationService->clearUnread($conversation, $viewerInfoId);

        $receiver = $conversation->receiver;
        $sender = $conversation->sender;
        [$user, $userType] = $this->counterparty($receiver, $sender);
        $vendor = $this->userInfoService->find($viewerInfoId);

        abort_if(! $user || ! $vendor, 404);

        return response()->json([
            'view' => view('vendor-views.messages.partials._conversations', [
                'convs' => $this->messageService->getThreadWithOrders($conversation->id),
                'user' => $user,
                'receiver' => $receiver,
                'sender' => $sender,
                'user_type' => $userType,
                'vendor' => $vendor,
            ])->render(),
        ]);
    }

    public function store(SendMessageRequest $request, mixed $user_id, string $user_type): JsonResponse
    {
        // The selected store speaks, as itself: each store has its own chat identity (multi-store
        // plan, decision #27).
        $sender = $this->userInfoService->findByOwner(UserInfoService::TYPE_STORE, StoreContext::id());

        [$user, $receiver, $fcmToken] = $user_type === 'delivery_man'
            ? $this->deliveryManParty($user_id)
            : $this->customerParty($user_id);

        $conversation = $this->conversationService->openThread(
            $sender->id,
            'vendor',
            $receiver->id,
            $user_type
        );

        $message = $this->messageService->send([
            'conversation_id' => $conversation->id,
            'sender_id' => $sender->id,
            'message' => $request->reply,
            'files' => $this->uploadAttachments($request),
        ]);

        try {
            $this->conversationService->registerMessage($conversation, $message->id);
            $this->announce($conversation, $message, $sender, $user, $user_type, $fcmToken);
        } catch (\Exception $e) {
            Log::error('vendor.conversation_controller.store_failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);
        }

        return response()->json([
            'view' => view('vendor-views.messages.partials._conversations', [
                'convs' => $this->messageService->getThreadWithOrders($conversation->id),
                'user' => $user,
                'receiver' => $receiver,
                'user_type' => $user_type,
                'vendor' => $sender,
            ])->render(),
        ]);
    }

    /**
     * The inbox feed this page listens on.
     *
     * Every store of a vendor broadcasts to the one vendor feed (ChatListBroadcaster reads
     * `vendor_id` off the party), so the employer's id is the right one -- and the only one that
     * works for an employee, for whom `auth('vendor')->id()` is null. The page used to build the
     * name itself from that null and listened to `chat-list.vendor.` (Part 1 D6).
     */
    private function chatListChannel(): ?string
    {
        return ReverbChannels::chatList(ReverbChannels::VENDOR, StoreContext::vendor()?->id);
    }

    private function viewerInfoId(): ?int
    {
        // The selected store's inbox (multi-store plan, decision #27).
        return $this->userInfoService->idForOwner(
            UserInfoService::TYPE_STORE,
            StoreContext::id()
        );
    }

    /** @return array{0: mixed, 1: mixed, 2: mixed} user, its UserInfo, its push token */
    private function customerParty(mixed $userId): array
    {
        $user = $this->userService->find($userId);

        return [
            $user,
            $this->userInfoService->findByOwner(UserInfoService::TYPE_CUSTOMER, $userId),
            $user?->cm_firebase_token,
        ];
    }

    /** @return array{0: mixed, 1: mixed, 2: mixed} */
    private function deliveryManParty(mixed $deliveryManId): array
    {
        $deliveryMan = $this->deliveryManService->findReachableByStore($deliveryManId, StoreContext::id());
        abort_unless($deliveryMan, 404);

        return [
            $deliveryMan,
            $this->userInfoService->findByOwner(UserInfoService::TYPE_DELIVERY_MAN, $deliveryManId),
            $deliveryMan?->fcm_token,
        ];
    }

    private function uploadAttachments(Request $request): ?array
    {
        if (! $request->has('images')) {
            return null;
        }

        return $this->messageService->storeAttachments($request->images);
    }

    /** Push to the other party's devices, then light up anyone with the thread or list open. */
    private function announce(mixed $conversation, mixed $message, mixed $sender, mixed $user, string $userType, mixed $fcmToken): void
    {
        NotificationRouter::toActor(
            $userType === 'user' ? ReverbChannels::CUSTOMER : ReverbChannels::DELIVERY_MAN,
            $fcmToken,
            $user->id,
            NotificationMessages::chatMessage(
                translate('messages.Message from').' '.$sender->f_name,
                $message,
                ['conversation_id' => $conversation->id, 'sender_type' => 'vendor']
            ),
        );

        ChatBroadcaster::toConversation($conversation->id, $message);
        ChatListBroadcaster::messageSent($conversation->id);
    }

    /**
     * Who the vendor is talking to, and which kind of account it is.
     *
     * Checked receiver-first then sender, because either side can be the vendor depending on who
     * opened the thread.
     */
    private function counterparty(mixed $receiver, mixed $sender): array
    {
        if ($receiver?->user_id) {
            return [$this->userService->findWithStorage($receiver->user_id), 'user'];
        }

        if ($receiver?->deliveryman_id) {
            return [$this->deliveryManService->findWithStorage($receiver->deliveryman_id), 'delivery_man'];
        }

        if ($sender?->user_id) {
            return [$this->userService->findWithStorage($sender->user_id), 'user'];
        }

        return [
            $sender?->deliveryman_id ? $this->deliveryManService->findWithStorage($sender->deliveryman_id) : null,
            'delivery_man',
        ];
    }

    /**
     * The vendor's own row on whichever side of the thread it sits.
     *
     * The list query hides the viewer behind `whereKeyNot` so the counterparty is easy to read, but
     * the Blade still needs the vendor's own record on its side; this puts it back without a query
     * per row.
     */
    private function attachOwnSide(mixed $conversations, mixed $viewerInfoId): void
    {
        $self = null;

        foreach ($conversations as $conversation) {
            foreach (['sender', 'receiver'] as $side) {
                if ((int) $conversation->{$side.'_id'} !== (int) $viewerInfoId) {
                    continue;
                }

                $self ??= $this->userInfoService->findWithoutEagerLoads($viewerInfoId);
                $conversation->setRelation($side, $self);
            }
        }
    }

    private function listFragment(mixed $conversations): JsonResponse
    {
        return response()->json([
            'html' => view('vendor-views.messages.data', compact('conversations'))->render(),
            'has_more' => $conversations->hasMorePages(),
            'total' => $conversations->total(),
        ]);
    }

    /** A vendor who has never chatted has no `user_infos` row, so there is nothing to query. */
    private function emptyInbox(Request $request): View|JsonResponse
    {
        $conversations = new LengthAwarePaginator([], 0, 8);

        if ($request->ajax()) {
            return $this->listFragment($conversations);
        }

        return view('vendor-views.messages.index', [
            'conversations' => $conversations,
            'chatListChannel' => $this->chatListChannel(),
            'total_conversations' => 0,
            'unread_conversations' => 0,
        ]);
    }
}
