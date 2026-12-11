<?php

namespace App\Broadcasting;

use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Support\Arr;
use Laravel\Reverb\Contracts\ApplicationProvider;
use Laravel\Reverb\Protocols\Pusher\Contracts\ChannelManager;
use Laravel\Reverb\Protocols\Pusher\EventDispatcher;
use Pusher\Pusher;

/**
 * The `reverb` broadcaster as used from inside the Reverb server process itself.
 *
 * The stock broadcaster publishes by POSTing to Reverb's HTTP API. Anywhere else that is right;
 * inside `reverb:start` it is a request to the very event loop that is busy making it, so it can
 * only be answered once it has already timed out (Guzzle's 30s). Code reaches that path from a
 * Reverb listener -- HandleClientMessage runs on every client message -- and with
 * `QUEUE_CONNECTION=sync` any queued broadcast it fires runs right there too. One rider location
 * ping every few seconds was enough to keep the loop stuck and every socket on the server hung.
 *
 * Here the message goes straight to the subscribed connections through EventDispatcher, which is
 * what Reverb's own events endpoint calls after it has parsed that same POST -- so subscribers
 * receive exactly what they would have, whatever the queue connection is. With scaling enabled
 * EventDispatcher publishes to the other Reverb nodes as usual.
 *
 * Channel authorization (auth / validAuthenticationResponse) is inherited unchanged; it is never
 * called inside the server, which does not serve /broadcasting/auth.
 */
class InProcessReverbBroadcaster extends PusherBroadcaster
{
    public function __construct(Pusher $pusher, private readonly string $appId)
    {
        parent::__construct($pusher);
    }

    public function broadcast(array $channels, $event, array $payload = [])
    {
        $socketId = Arr::pull($payload, 'socket');

        $application = app(ApplicationProvider::class)->findById($this->appId);

        // `toOthers()`: the HTTP endpoint looks the sender up the same way and leaves it out.
        $except = $socketId !== null
            ? (app(ChannelManager::class)->for($application)->connections()[$socketId] ?? null)?->connection()
            : null;

        EventDispatcher::dispatch(
            $application,
            [
                'event' => $event,
                'channels' => $this->formatChannels($channels),
                'data' => json_encode($payload, JSON_THROW_ON_ERROR),
            ],
            $except,
            $socketId,
        );
    }
}
