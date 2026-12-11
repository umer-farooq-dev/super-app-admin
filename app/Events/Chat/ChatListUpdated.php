<?php

namespace App\Events\Chat;

use App\Support\Notification\Reverb\ReverbChannels;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A change to one of a party's conversations, delivered to their inbox feed.
 *
 * Distinct from ChatMessageBroadcast: that one carries a message to the single
 * thread on screen, this one carries the conversation's current list state to a
 * party who may be looking at the inbox list and not that thread at all.
 *
 * The payload is a serialised ConversationResource plus a `change` discriminator
 * (`message_new` / `message_seen`), so the client updates the matching row with
 * the same shape the list endpoint returns.
 */
class ChatListUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $channel,
        public readonly array $payload,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->channel)];
    }

    public function broadcastAs(): string
    {
        return 'chat-list.updated';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
