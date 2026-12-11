<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Vendor\Chat;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Common\Chat\ConversationSearchRequest;
use App\Http\Resources\Common\Chat\ConversationResource;
use App\Http\Resources\Common\Chat\MessageResource;
use App\Services\Chat\ConversationService;
use App\Services\Chat\MessageService;
use App\Services\Chat\UserInfoService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Jobs\Notification\SendPushNotification;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\Chat\ChatBroadcaster;
use App\Support\Notification\Chat\ChatListBroadcaster;
use App\Support\Notification\NotificationRouter;
use Modules\Rental\Services\Vehicle\VehicleDriverService;

class ConversationController extends BaseApiController
{
    use ApiRequestContextTrait;

    private const VIEWER_TYPE = UserInfoService::TYPE_VENDOR;

    private const DRIVER_TYPE = UserInfoService::TYPE_RENTAL_DRIVER;

    public function __construct(
        private readonly ConversationService $conversationService,
        private readonly MessageService $messageService,
        private readonly UserInfoService $userInfoService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $conversations = $this->conversationService->getList(
            filters: $this->listFilters($request),
            paginate: $this->pageParams($request),
        );

        return $this->pagedResponse($conversations, ConversationResource::class);
    }

    public function search(ConversationSearchRequest $request): JsonResponse
    {
        $conversations = $this->conversationService->getSearchList(
            filters: $this->listFilters($request) + ['name' => $request->filters()['name']],
            paginate: $this->pageParams($request),
        );

        return $this->pagedResponse($conversations, ConversationResource::class);
    }

    public function show(Request $request): JsonResponse
    {
        $viewer = $this->viewer($request);
        $conversation = $this->resolveThread($request, $viewer?->id);

        if (! $conversation) {
            return $this->emptyThread($request);
        }

        $status = $this->engagement($request, $conversation) > 0;

        $this->conversationService->clearUnread($conversation, $viewer->id);
        $this->messageService->markSeenForViewer($conversation->id, $viewer->id);

        $messages = $this->messageService->getList(
            filters: ['conversation_id' => $conversation->id],
            paginate: $this->pageParams($request),
        );

        return $this->responseFormatter(config('response.default_200'), [
            'status' => $status,
            'conversation' => new ConversationResource($conversation),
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
                translate('No data found'),
                'receiver_id'
            );
        }

        $conversation = $this->conversationService->openThread($sender->id, self::VIEWER_TYPE, $receiverId, $receiverType);

        $message = $this->messageService->send([
            'conversation_id' => $conversation->id,
            'sender_id' => $sender->id,
            'message' => $request->input('message'),
            'files' => $this->uploadedFiles($request),
        ]);

        $this->conversationService->registerMessage($conversation, $message->id);
        // Live update for whoever has this thread open. The push above is unchanged.
        ChatBroadcaster::toConversation($conversation->id, $message);
        ChatListBroadcaster::messageSent($conversation->id);
        $this->notify($sender, $message, $conversation, $receiverId);

        $thread = $this->conversationService->findThread($conversation->id);

        $messages = $this->messageService->getList(
            filters: ['conversation_id' => $conversation->id],
            paginate: $this->pageParams($request),
        );

        return $this->responseFormatter(config('response.default_store_201'), [
            'status' => $this->engagement($request, $thread) > 0,
            'conversation' => new ConversationResource($thread),
            'data' => MessageResource::collection($messages),
            'pagination' => $this->paginateFormatter($messages),
        ]);
    }

    /**
     * Who is speaking: the selected store's chat identity, or — to and about the admin — the
     * vendor's own (multi-store plan, decision #27). Admin threads are listed with ?admin=1.
     */
    private function viewer(Request $request): mixed
    {
        $vendorLevel = $this->userInfoService->findVendorLevel($this->vendorId($request));
        $conversationId = $request->input('conversation_id', $request->query('conversation_id'));

        $aboutAdmin = $request->input('receiver_type') === UserInfoService::TYPE_ADMIN
            || $request->boolean('admin')
            || ($conversationId && $vendorLevel && $this->conversationService->findThread($conversationId, $vendorLevel->id));

        return $aboutAdmin ? $vendorLevel : $this->userInfoService->findForStore($this->vendorStoreId($request));
    }

    private function engagement(Request $request, mixed $conversation): int
    {
        return $this->conversationService->vendorEngagementCount(
            $conversation,
            $this->vendorStoreId($request),
            $this->vendorStore($request)?->module_type
        );
    }

    private function listFilters(Request $request): array
    {
        return [
            'viewer_info_id' => $this->viewer($request)?->id,
            'viewer_type' => self::VIEWER_TYPE,
            'type' => null,
        ];
    }

    private function resolveThread(Request $request, mixed $viewerInfoId): mixed
    {
        if ($request->query('conversation_id')) {
            return $this->conversationService->findThread($request->query('conversation_id'), $viewerInfoId);
        }

        foreach ([self::DRIVER_TYPE => 'driver_id', UserInfoService::TYPE_CUSTOMER => 'user_id'] as $type => $param) {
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

        // A rental driver is reachable only by a provider they may drive for -- their vendor's,
        // in their zone (decision #33); findByOwner() resolves any driver on the platform by id.
        if ($this->ownerType($receiverType) === self::DRIVER_TYPE
            && ! app(VehicleDriverService::class)->canChatWithDriver($this->vendorStoreId($request), $request->input('receiver_id'))) {
            return [null, $receiverType];
        }

        $party = $this->userInfoService->findByOwner($this->ownerType($receiverType), $request->input('receiver_id'));

        return [$party?->id, $receiverType];
    }

    private function ownerType(?string $receiverType): ?string
    {
        return $receiverType === UserInfoService::TYPE_DELIVERY_MAN ? self::DRIVER_TYPE : $receiverType;
    }

    private function uploadedFiles(Request $request): array
    {
        if (! $request->hasFile('image')) {
            return [];
        }

        return $this->messageService->storeAttachments((array) $request->file('image'));
    }

    private function notify(mixed $sender, mixed $message, mixed $conversation, mixed $receiverId): void
    {
        $target = $this->userInfoService->getPushTarget($this->userInfoService->find($receiverId), self::DRIVER_TYPE);

        if (! $target['token']) {
            return;
        }

        NotificationRouter::toActor($target['party'], $target['token'], $target['party_id'], NotificationMessages::make(
            translate('messages.Message from').' '.$sender->f_name,
            $message->message ?? translate('Attachment'),
            ['type' => 'message', 'conversation_id' => $conversation->id, 'sender_type' => self::VIEWER_TYPE],
        ));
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
