<?php

namespace App\Http\Controllers\Admin;

use App\Support\Storage\FileStorage;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use App\Models\Conversation;
use App\Models\UserInfo;
use App\Models\Message;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Database\Query\Expression;
use App\Http\Requests\Panel\Admin\Conversation\ReplyRequest;
use App\Support\Notification\NotificationMessages;
use Illuminate\Support\Facades\Log;
use App\Support\Notification\Chat\ChatBroadcaster;
use App\Support\Notification\Chat\ChatListBroadcaster;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\Reverb\ReverbChannels;
use App\Services\Chat\ConversationService;
use App\Services\Chat\UserInfoService;

class ConversationController extends Controller
{
    private const USER_INFO_RELATIONS = ConversationService::USER_INFO_RELATIONS;

    public function list(Request $request)
    {
        $conversations = app(ConversationService::class)->adminListQuery();
        if($request->query('key')) {
            $key = explode(' ', $request->input('key'));
            $conversations = $conversations->where(function($qu)use($key){
                    $qu->whereHas('sender',function($query)use($key){
                    foreach ($key as $value) {
                        $query->where('f_name', 'like', "%{$value}%")->orWhere('l_name', 'like', "%{$value}%")->orWhere('phone', 'like', "%{$value}%");
                    }
                })
                ->orWhereHas('receiver',function($query1)use($key){
                    foreach ($key as $value) {
                        $query1->where('f_name', 'like', "%{$value}%")->orWhere('l_name', 'like', "%{$value}%")->orWhere('phone', 'like', "%{$value}%");
                    }
                });
            });
        }
        if ($request->boolean('unread')) {
            $this->scopeUnread($conversations);
        }

        $conversations = $conversations->orderBy('last_message_time', 'DESC')
        ->paginate(8);

        if ($request->ajax()) {
            $view = view('admin-views.messages.data',compact('conversations'))->render();

            // has_more lets the rail stop paginating instead of walking past
            // the last page forever.
            return response()->json([
                'html' => $view,
                'has_more' => $conversations->hasMorePages(),
                'total' => $conversations->total(),
            ]);
        }

        $total_conversations = app(ConversationService::class)->adminConversationCount();
        $unread_conversations = $this->scopeUnread(app(ConversationService::class)->adminConversationsQuery())->count();

        return view('admin-views.messages.index', compact('conversations', 'total_conversations', 'unread_conversations'));
    }

    /**
     * Conversations whose newest message came from the other side and is still
     * unread — the same rule the badge in the rail uses, so the "Unread" filter
     * and the counters never disagree with what a row shows.
     */
    private function scopeUnread($query)
    {
        return $query->where('unread_message_count', '>', 0)
            ->whereHas('last_message', function ($builder) {
                $builder->whereColumn('messages.sender_id', new Expression(
                    "CASE WHEN conversations.sender_type = 'admin' THEN conversations.receiver_id ELSE conversations.sender_id END"
                ));
            });
    }

    public function view($conversation_id,$user_id)
    {
        $conversation = app(ConversationService::class)->findWithPartiesById($conversation_id);

        if (! $conversation) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        // Seen is about who is *not* reading, so it is keyed on the viewer — the
        // admin — rather than on the {user_id} in the URL. That parameter is the
        // counterparty the list rendered, so the panel used to mark the admin's own
        // messages read and leave the other party's unseen forever.
        $this->markThreadSeen($conversation);
        $convs = app(ConversationService::class)->messagesWithOrder($conversation_id);
        $receiver = app(ConversationService::class)->findUserInfoWithRelations($user_id);

        if (! $receiver) {
            return response()->json(['errors' => [['code' => 'user', 'message' => translate('No data found')]]], 404);
        }

        $user = $receiver;
        return response()->json([
            'view' => view('admin-views.messages.partials._conversations', compact('convs', 'user', 'receiver'))->render()
        ]);
    }

    public function store(ReplyRequest $request, $user_id)
    {

        if ($request->has('images')) {
            $image_name=[];
            foreach($request->images as $key=>$img)
            {
                $name = FileStorage::upload('conversation/', $img);
                array_push($image_name,['img'=>$name, 'storage'=> FileStorage::getDisk()]);
            }
        } else {
            $image_name = null;
        }

        $admin = auth('admin')->user();
        $sender = app(ConversationService::class)->findAdminUserInfo($admin);
        if(!$sender){
            $sender = new UserInfo();
            $sender->admin_id = $admin->id;
            $sender->f_name = $admin->f_name;
            $sender->l_name = $admin->l_name;
            $sender->phone = $admin->phone;
            $sender->email = $admin->email;
            $sender->image = $admin->image;
            $sender->save();
        }

        if($request->user_type == 'deliveryman'){
            $user = app(ConversationService::class)->findDeliveryManAnyKind($user_id);
            $fcm_token=$user->fcm_token;
            $receiver = app(ConversationService::class)->findDeliveryManUserInfo($user);
        }else{
            $user = app(ConversationService::class)->findCustomer($user_id);
            $fcm_token=$user->cm_firebase_token;
            $receiver = app(ConversationService::class)->findCustomerUserInfo($user);
        }
        if(!$receiver){
            $receiver = new UserInfo();
            $receiver->user_id = $user->id;
            $receiver->f_name = $user->f_name;
            $receiver->l_name = $user->l_name;
            $receiver->phone = $user->phone;
            $receiver->email = $user->email;
            $receiver->image = $user->image;
            $receiver->save();
        }

        $conversation = app(ConversationService::class)->findWithAdmin($receiver);


        if(!$conversation){
            $conversation = new Conversation;
            $conversation->sender_id = 0;
            $conversation->sender_type = 'admin';
            $conversation->receiver_id = $receiver->id;
            $conversation->receiver_type = $receiver->user_type == 'customer' ? 'user' : 'delivery_man';
            $conversation->last_message_time = Carbon::now()->toDateTimeString();
            $conversation->save();

            $conversation= app(ConversationService::class)->findConversation($conversation);
        }

        $message = new Message();
        $message->conversation_id = $conversation->id;
        $message->sender_id = $sender->id;
        $message->message = $request->reply;
        if($image_name && count($image_name)>0){
            $message->file = json_encode($image_name, JSON_UNESCAPED_SLASHES);
        }
        try {
            if($message->save())
            $conversation->unread_message_count = $conversation->unread_message_count? $conversation->unread_message_count+1:1;
            $conversation->last_message_id=$message->id;
            $conversation->last_message_time = Carbon::now()->toDateTimeString();
            $conversation->save();
            {
                $data = NotificationMessages::chatMessage(translate('messages.Message from admin'), $message, ['conversation_id' => $conversation->id, 'sender_type' => 'admin']);
                NotificationRouter::toActor(
                    $request->user_type == 'deliveryman' ? ReverbChannels::DELIVERY_MAN : ReverbChannels::CUSTOMER,
                    $fcm_token,
                    $user->id,
                    $data,
                );

                // Live update for whoever has this thread open. The push above is unchanged.
                ChatBroadcaster::toConversation($conversation->id, $message);
                ChatListBroadcaster::messageSent($conversation->id);
            }

        } catch (\Exception $e) {
            Log::error('admin.conversation_controller.store_failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);
        }

        $convs = app(ConversationService::class)->messagesWithOrder($conversation->id);
        $receiver->loadMissing(self::USER_INFO_RELATIONS);
        $user = $receiver;
        return response()->json([
            'view' => view('admin-views.messages.partials._conversations', compact('convs', 'user', 'receiver'))->render()
        ]);
    }

    /**
     * Mark everything the admin did not write as read, and clear the badge when the
     * last message was not theirs either. Mirrors MessageService::markSeenForViewer
     * and ConversationService::clearUnread, which the chat APIs already use.
     *
     * The admin has two ids in play: the conversation stores its side as the
     * ADMIN_RECEIVER_ID sentinel, while messages carry the real user_infos row, so
     * both count as "mine" when deciding what is still unseen.
     */
    private function markThreadSeen(Conversation $conversation): void
    {
        $adminInfo = app(UserInfoService::class)->findOrCreateForAdmin();

        if (! $adminInfo) {
            return;
        }

        $mine = array_unique([$adminInfo->id, ConversationService::ADMIN_RECEIVER_ID]);

        app(ConversationService::class)->markSeenForAdmin($conversation, $mine);

        app(ConversationService::class)->clearUnread($conversation, $adminInfo->id);
    }
}
