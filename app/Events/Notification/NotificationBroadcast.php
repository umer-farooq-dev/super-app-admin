<?php

namespace App\Events\Notification;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The Reverb side of a notification.
 *
 * One event class for every notification type, not one per type: the payload is
 * already a flat dictionary built by NotificationPayload, so the only things that
 * vary are the channel and the data. The client subscribes once per account and
 * switches on `type`, exactly as it does for an FCM data message.
 *
 * ShouldBroadcastNow because the decision to use this transport was made on a
 * live-socket check moments earlier — a second queue hop would widen the window
 * in which that answer goes stale.
 */
class NotificationBroadcast implements ShouldBroadcastNow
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

    /**
     * Named after the channel, the way the RideShare events are, so a client can
     * bind to the event by the same string it subscribed with.
     */
    public function broadcastAs(): string
    {
        return 'notification';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
