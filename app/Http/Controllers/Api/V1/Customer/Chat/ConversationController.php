<?php

namespace App\Http\Controllers\Api\V1\Customer\Chat;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Common\Chat\ConversationSearchRequest;
use App\Http\Resources\Common\Chat\ConversationResource;
use App\Http\Resources\Common\Chat\MessageResource;
use App\Services\Chat\ConversationService;
use App\Services\Chat\MessageService;
use App\Services\Chat\UserInfoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Jobs\Notification\SendPushNotification;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\Chat\ChatBroadcaster;
use App\Support\Notification\Chat\ChatListBroadcaster;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class ConversationController extends BaseApiController
{
    private const VIEWER_TYPE = UserInfoService::TYPE_CUSTOMER;

    public function __construct(
        private readonly ConversationService $conversationService,
        private readonly MessageService $messageService,
        private readonly UserInfoService $userInfoService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listFilters($request, $request->query('type'));
        $conversations = $this->conversationService->getList(
            filters: $filters,
            paginate: ['per_page' => $this->perPage($request), 'page' => $this->page($request)],
        );

        return $this->responseFormatter(config('response.default_200'), [
            'type' => $request->query('type'),
            'data' => ConversationResource::collectionForViewer($conversations, $filters['viewer_info_id']),
            'pagination' => $this->paginateFormatter($conversations),
        ]);
    }

    public function search(ConversationSearchRequest $request): JsonResponse
    {
        $filters = $this->listFilters($request, null);
        $filters['name'] = $request->filters()['name'];

        $conversations = $this->conversationService->getSearchList(
            filters: $filters,
            paginate: ['per_page' => $this->perPage($request), 'page' => $this->page($request)],
        );

        return $this->responseFormatter(config('response.default_200'), [
            'data' => ConversationResource::collectionForViewer($conversations, $filters['viewer_info_id']),
            'pagination' => $this->paginateFormatter($conversations),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $viewer = $this->viewer($request);
        $conversation = $this->resolveThread($request, $viewer->id);

        if (! $conversation) {
            return $this->emptyThread($request);
        }

        $status = $this->conversationService->customerEngagementCount($conversation, $request->user()->id) > 0;

        $this->conversationService->clearUnread($conversation, $viewer->id);
        $this->messageService->markSeenForViewer($conversation->id, $viewer->id);

        $messages = $this->messageService->getList(
            filters: ['conversation_id' => $conversation->id, 'with_order' => true],
            paginate: ['per_page' => $this->perPage($request), 'page' => $this->page($request)],
        );

        return $this->responseFormatter(config('response.default_200'), [
            'status' => $status,
            'conversation' => ConversationResource::forViewer($conversation, $viewer->id),
            'data' => MessageResource::collection($messages),
            'pagination' => $this->paginateFormatter($messages),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $sender = $this->viewer($request);
        [$receiverId, $receiverType] = $this->resolveReceiver($request, $sender->id);

        if ($receiverId === null) {
            return $this->errorResponse(
                config('response.unprocessable_entity_422'),
                translate('messages.Invalid receiver'),
                'receiver_id'
            );
        }

        $conversation = $this->conversationService->openThread(
            $sender->id,
            self::VIEWER_TYPE,
            $receiverId,
            $receiverType
        );

        $message = $this->messageService->send([
            'conversation_id' => $conversation->id,
            'sender_id' => $sender->id,
            'message' => $request->input('message'),
            'order_id' => $request->input('order_id'),
            'files' => $this->uploadedFiles($request),
        ]);

        $this->conversationService->registerMessage($conversation, $message->id);
        // Live update for whoever has this thread open. The push above is unchanged.
        ChatBroadcaster::toConversation($conversation->id, $message);
        ChatListBroadcaster::messageSent($conversation->id);
        $this->notify($request, $conversation, $message, $receiverId, $receiverType);

        $status = $this->conversationService->customerEngagementCount(
            $this->conversationService->findThread($conversation->id),
            $request->user()->id
        ) > 0;

        $messages = $this->messageService->getList(
            filters: ['conversation_id' => $conversation->id, 'with_order' => true],
            paginate: ['per_page' => $this->perPage($request), 'page' => $this->page($request)],
        );

        return $this->responseFormatter(config('response.default_store_201'), [
            'status' => $status,
            'conversation' => ConversationResource::forViewer($this->conversationService->findThread($conversation->id), $sender->id),
            'data' => MessageResource::collection($messages),
            'pagination' => $this->paginateFormatter($messages),
        ]);
    }

    private function viewer(Request $request): mixed
    {
        return $this->userInfoService->findByOwner(self::VIEWER_TYPE, $request->user()->id);
    }

    private function listFilters(Request $request, ?string $type): array
    {
        return [
            'viewer_info_id' => $this->viewer($request)->id,
            'viewer_type' => self::VIEWER_TYPE,
            'type' => $type,
        ];
    }

    private function resolveThread(Request $request, mixed $viewerInfoId): mixed
    {
        if ($request->query('conversation_id')) {
            return $this->conversationService->findThread($request->query('conversation_id'), $viewerInfoId);
        }

        if ($request->has('admin_id')) {
            return $this->conversationService->findThreadBetween($viewerInfoId, ConversationService::ADMIN_RECEIVER_ID);
        }

        // A store is addressed by store_id (multi-store plan, decision #27); vendor_id, from apps that
        // predate it, means the vendor's first approved store.
        foreach ([UserInfoService::TYPE_STORE => 'store_id', UserInfoService::TYPE_VENDOR => 'vendor_id', UserInfoService::TYPE_DELIVERY_MAN => 'delivery_man_id'] as $type => $param) {
            if ($request->query($param)) {
                $party = $this->userInfoService->findByOwner($type, $request->query($param));

                return $party ? $this->conversationService->findThreadBetween($viewerInfoId, $party->id) : null;
            }
        }

        return null;
    }

    private function resolveReceiver(Request $request, mixed $senderInfoId): array
    {
        if ($request->input('conversation_id')) {
            return [
                $this->conversationService->counterpartyInfoId($request->input('conversation_id'), $senderInfoId),
                $request->input('receiver_type'),
            ];
        }

        $receiverType = $request->input('receiver_type');

        if ($receiverType === UserInfoService::TYPE_ADMIN) {
            return [ConversationService::ADMIN_RECEIVER_ID, $receiverType];
        }

        if ($request->filled('store_id')) {
            return [$this->userInfoService->findForStore($request->input('store_id'))?->id, UserInfoService::TYPE_VENDOR];
        }

        $party = $this->userInfoService->findByOwner($receiverType, $request->input('receiver_id'));

        return [$party?->id, $receiverType];
    }

    private function uploadedFiles(Request $request): array
    {
        if (! $request->hasFile('image')) {
            return [];
        }

        return $this->messageService->storeAttachments((array) $request->file('image'));
    }

    private function notify(Request $request, mixed $conversation, mixed $message, mixed $receiverId, ?string $receiverType): void
    {
        $payload = NotificationMessages::chatMessage(translate('messages.message'), $message);

        if ($receiverType === UserInfoService::TYPE_ADMIN || $receiverId == ConversationService::ADMIN_RECEIVER_ID) {
            SendPushNotification::toTopic($payload, 'admin_message', 'message');

            return;
        }

        if (! in_array($receiverType, [UserInfoService::TYPE_VENDOR, UserInfoService::TYPE_DELIVERY_MAN], true)) {
            return;
        }

        $payload['conversation_id'] = $conversation->id;
        $payload['sender_type'] = 'user';

        $target = $this->userInfoService->getPushTarget($this->userInfoService->find($receiverId));
        // Names the store, which also brings in its employees (NotificationRouter::toVendor).
        $payload = VendorAudience::tag($payload, $target['store_id'] ?? null);

        // The web topic goes through the router rather than beside it. It is the
        // vendor panel's Firebase address -- the panel has no device token -- so
        // sending it here as well meant an online vendor got the socket banner and
        // the push: one message, two banners. The router now picks one.
        NotificationRouter::toActor(
            $target['party'],
            $target['token'],
            $target['party_id'],
            $payload,
            webTopic: $target['web_topic'],
        );
    }

    private function emptyThread(Request $request): JsonResponse
    {
        $empty = new LengthAwarePaginator([], 0, $this->perPage($request), $this->page($request));

        return $this->responseFormatter(config('response.default_200'), [
            'status' => false,
            'conversation' => null,
            'data' => [],
            'pagination' => $this->paginateFormatter($empty),
        ]);
    }
}
