<?php

namespace App\Events\Chat;

use App\Support\Notification\Reverb\ReverbChannels;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A message delivered to an open thread.
 *
 * Separate from NotificationBroadcast on purpose. That one is an alternative to
 * an FCM push and only one of the two is ever sent. This is not an alternative to
 * anything: the FCM chat notification still goes out exactly as before, because
 * it does a different job — it tells a closed app that something arrived, while
 * this puts the message into a thread somebody is looking at.
 *
 * ShouldBroadcastNow because the dispatch is already deferred until after the
 * response; a queue hop on top would add seconds to a chat message.
 */
class ChatMessageBroadcast implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly int $conversationId,
        public readonly array $payload,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel(ReverbChannels::conversation($this->conversationId))];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
