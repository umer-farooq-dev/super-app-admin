<?php

namespace App\Support\Notification\Chat;

use App\Events\Chat\ChatListUpdated;
use App\Http\Resources\Common\Chat\ConversationResource;
use App\Models\Conversation;
use App\Models\UserInfo;
use App\Support\Notification\NotificationConfig;
use App\Support\Notification\Reverb\ReverbChannels;
use App\Support\Notification\Reverb\ReverbCredentials;
use Illuminate\Support\Facades\Log;

/**
 * Pushes a conversation's current list state to both parties' inbox feeds.
 *
 * Both, not just the recipient: a new message changes the sender's list too —
 * the thread jumps to the top, the preview and time change — and a sender with
 * the inbox open in another tab or on another device needs that. Each party's
 * client renders the frame the same way it renders a row from the list endpoint,
 * because the payload is a ConversationResource.
 *
 * Purely additive, like ChatBroadcaster. Deferred so the sender's HTTP response
 * never waits on the socket server, and every failure is swallowed — a stale
 * list is a degraded inbox, not a failed send.
 */
class ChatListBroadcaster
{
    public static function messageSent(mixed $conversationId): void
    {
        self::dispatch($conversationId, 'message_new');
    }

    public static function seen(mixed $conversationId): void
    {
        self::dispatch($conversationId, 'message_seen');
    }

    /**
     * The same seen frame, sent without deferring, for a caller that is already
     * inside a deferred callback. A defer() registered from within one is never
     * reached — the collection is iterated over a copy of itself — so nesting
     * would drop the frame silently.
     */
    public static function seenNow(mixed $conversationId): void
    {
        if (! ReverbCredentials::enabled() || blank($conversationId)) {
            return;
        }

        self::broadcast($conversationId, 'message_seen');
    }

    private static function dispatch(mixed $conversationId, string $change): void
    {
        if (! ReverbCredentials::enabled() || blank($conversationId)) {
            return;
        }

        defer(static fn () => self::broadcast($conversationId, $change));
    }

    private static function broadcast(mixed $conversationId, string $change): void
    {
        try {
            $conversation = Conversation::with(['sender', 'receiver', 'last_message'])->find($conversationId);

            if (! $conversation) {
                return;
            }

            // Built per party: the unread count is the other party's only, so the sender's
            // frame says 0 (see ConversationResource::unreadCount()).
            foreach (self::channelsFor($conversation) as $channel => $viewerInfoId) {
                ChatListUpdated::dispatch($channel, ['change' => $change]
                    + ConversationResource::forViewer($conversation, $viewerInfoId)->resolve());
            }
        } catch (\Throwable $exception) {
            Log::channel(NotificationConfig::logChannel())->warning('chat_list.broadcast_failed', [
                'conversation_id' => $conversationId,
                'change' => $change,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * The inbox channel for each of the conversation's two parties, mapped to that
     * party's user_infos id and de-duplicated (a channel string resolves to null for
     * a party that cannot be addressed — e.g. a guest with no account — and is dropped).
     */
    private static function channelsFor(Conversation $conversation): array
    {
        $channels = [];

        foreach ([
            [$conversation->sender_type, $conversation->sender],
            [$conversation->receiver_type, $conversation->receiver],
        ] as [$type, $party]) {
            $channel = self::channelFor($type, $party);

            if ($channel !== null) {
                $channels[$channel] = $party?->id;
            }
        }

        return $channels;
    }

    /**
     * The conversation's `*_type` is a chat role (user/vendor/delivery_man/admin),
     * mapped here to the inbox channel for that actor. `user` is the customer app.
     * The owner id comes off the party's UserInfo row, except admin, whose feed is
     * shared and needs no id.
     */
    private static function channelFor(?string $type, ?UserInfo $party): ?string
    {
        // The API controllers store the customer role as `customer`; the admin
        // panel's own path has historically written `user`. Both mean the
        // customer app, so both map to the customer feed.
        return match ($type) {
            'admin' => ReverbChannels::chatList(ReverbChannels::ADMIN),
            'customer', 'user' => ReverbChannels::chatList(ReverbChannels::CUSTOMER, $party?->user_id),
            'vendor' => ReverbChannels::chatList(ReverbChannels::VENDOR, $party?->vendor_id),
            'delivery_man' => ReverbChannels::chatList(ReverbChannels::DELIVERY_MAN, $party?->deliveryman_id),
            default => null,
        };
    }
}
