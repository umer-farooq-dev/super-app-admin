<?php

namespace App\Support\Notification\Chat;

use App\Events\Chat\ChatMessageBroadcast;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\Notification\NotificationConfig;
use App\Support\Notification\Reverb\ReverbChannels;
use App\Support\Notification\Reverb\ReverbCredentials;
use App\Support\Notification\Reverb\ReverbPresence;
use Illuminate\Support\Facades\Log;

/**
 * The chat counterpart of NotificationRouter: one entry point, called once per
 * saved message.
 *
 * Purely additive. Every existing SendPushNotification call in the chat
 * controllers stays exactly where it is and keeps doing what it did — this adds
 * the live thread update alongside it, it does not replace or route around it.
 *
 * Presence is not used to choose a transport here, unlike the notification path.
 * There is nothing to choose between: if nobody is listening the frame is simply
 * dropped by the server, and the FCM notification that went out alongside it is
 * what reaches the recipient. It is only read to decide whether the message lands
 * already-read — see markSeenIfWatched().
 */
class ChatBroadcaster
{
    /**
     * Deferred so the sender's HTTP response is not waiting on a call to the
     * socket server. InvokeDeferredCallbacks is in the global middleware stack,
     * so the callback runs immediately after the response is sent — no queue
     * worker involved, which matters for a chat message.
     */
    public static function toConversation(mixed $conversationId, mixed $message): void
    {
        if (! ReverbCredentials::enabled() || blank($message)) {
            return;
        }

        if (ReverbChannels::conversation($conversationId) === null) {
            return;
        }

        defer(static function () use ($conversationId, $message) {
            self::markSeenIfWatched($conversationId, $message);

            try {
                ChatMessageBroadcast::dispatch((int) $conversationId, ChatPayload::data($conversationId, $message));
            } catch (\Throwable $exception) {
                // A thread that fails to update is a degraded chat, not a failed
                // send: the message is already saved and the push already queued.
                Log::channel(NotificationConfig::logChannel())->warning('chat.broadcast_failed', [
                    'conversation_id' => $conversationId,
                    'error' => $exception->getMessage(),
                ]);
            }
        });
    }

    /**
     * The other party is looking at this thread right now, so the message they are
     * about to receive over the socket arrives already read.
     *
     * Needed because is_seen only ever flipped on GET message/details — a live frame
     * touches no database — so a message delivered while the thread was open stayed
     * unread until the recipient left the thread and came back. The panels never hit
     * this, because they re-fetch the thread on every frame; the apps and the React
     * storefront render the frame directly and never call the endpoint.
     *
     * The signal is the subscriber count on the thread's own channel, which a client
     * joins only while that thread's screen is open. The sender posting from an open
     * chatbox is itself one subscriber, so anything beyond one is the other party —
     * hence a count rather than `occupied`, which is already true for the sender
     * alone. Undercounting only leaves a message unread until the next fetch, so the
     * ambiguity resolves in the harmless direction.
     *
     * Runs inside the caller's deferred callback, so the probe stays off the sender's
     * response, and before the frame is built so the frame carries the seen state.
     */
    private static function markSeenIfWatched(mixed $conversationId, mixed $message): void
    {
        if (! $message instanceof Message || $message->is_seen) {
            return;
        }

        if (ReverbPresence::subscriberCount(ReverbChannels::conversation($conversationId)) < 2) {
            return;
        }

        try {
            Message::whereKey($message->getKey())->update(['is_seen' => 1]);
            $message->is_seen = 1;

            // The badge counts messages for whoever did not send the last one, and
            // that party has just read it.
            Conversation::whereKey($conversationId)->update(['unread_message_count' => 0]);

            // Tells the sender's thread to show the read tick. seenNow(), not seen():
            // a defer() registered from inside a deferred callback never runs.
            ChatListBroadcaster::seenNow($conversationId);
        } catch (\Throwable $exception) {
            // The message is saved and the frame still goes out; only the read state
            // is stale, and the recipient's next fetch corrects it.
            Log::channel(NotificationConfig::logChannel())->warning('chat.auto_seen_failed', [
                'conversation_id' => $conversationId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
