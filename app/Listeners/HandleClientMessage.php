<?php

namespace App\Listeners;

use App\Events\DeliveryLocationUpdated;
use App\Models\DeliveryHistory;
use App\Models\DeliveryMan;
use App\Support\Location\GpsPoints;
use Illuminate\Support\Facades\Broadcast;
use Laravel\Reverb\Events\MessageReceived;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Modules\RideShare\Services\User\UserLastLocationService;

class HandleClientMessage
{
    public function __construct()
    {
    }

    public function handle(MessageReceived $event): void
    {
        $message = json_decode($event->message, true);

        if (isset($message['event']) && str_starts_with($message['event'], 'client-')) {
            $channel = $message['channel'] ?? null;
            $eventName = $message['event'] ?? null;
            $data = $message['data'] ?? [];

            if (! is_array($data)) {
                return;
            }

            if ($eventName === 'client-location-update' && str_starts_with($channel, 'private-user-location')) {
                $token = $data['token'] ?? null;
                $receivedAt = microtime(true);
                $points = GpsPoints::parse($data, $receivedAt);
                $newest = GpsPoints::newest($points);
                $latitude = $newest === null ? null : (isset($data['points']) ? (string) $newest['latitude'] : $data['latitude']);
                $longitude = $newest === null ? null : (isset($data['points']) ? (string) $newest['longitude'] : $data['longitude']);

                $deliveryman = is_string($token) && $token !== ''
                    ? DeliveryMan::withoutGlobalScope('delivery_only')
                        ->where(['auth_token' => $token])
                        ->first(['id', 'is_ride', 'zone_id'])
                    : null;
                $deliverymanId = $deliveryman?->id;

                if ($deliverymanId && $latitude && $longitude) {
                    DeliveryHistory::updateOrCreate(['delivery_man_id' => $deliverymanId], [
                        'longitude' => $longitude,
                        'latitude' => $latitude,
                        'time' => now(),
                        'location' => $data['location'] ?? null,
                    ]);

                    $this->syncRiderLocation($deliveryman, $data, $latitude, $longitude);
                    $this->feedRideTracker($deliveryman, $data, $points, $newest, $receivedAt);

                    try {
                        $this->broadcastLocation(
                            new DeliveryLocationUpdated($deliverymanId, $latitude, $longitude, $data['location'] ?? null, GpsPoints::output($points)),
                        );
                    } catch (\Exception $e) {
                        info($e->getMessage());
                    }
                }
            }
        }
    }

    /**
     * Send the location now, from inside the Reverb process this listener runs in.
     *
     * Straight to the broadcaster rather than through the queue: a location is stale in
     * seconds, and a queued job needs a worker that may not be running. Inside `reverb:start`
     * the `reverb` broadcaster is InProcessReverbBroadcaster, which hands the message to the
     * subscribers in memory -- the stock one would POST to this very loop and hang it, which is
     * what froze the server under `QUEUE_CONNECTION=sync`.
     */
    private function broadcastLocation(DeliveryLocationUpdated $location): void
    {
        Broadcast::connection()->broadcast(
            $location->broadcastOn(),
            $location->broadcastAs(),
            $location->broadcastWith(),
        );
    }

    /**
     * Keep the ride dispatch table in step with what the socket just reported.
     *
     * `delivery_histories` above is the delivery-order tracking store -- one row per
     * delivery man, read by the customer's order map. RideShare matches drivers out of
     * a different table, `user_last_locations`, and nothing on this path wrote it: it
     * was only filled by POST /api/v1/delivery-man/record-location-data and, during a
     * trip, by RideTrackingService. So a rider who was idle and reporting only over the
     * socket stayed invisible to UserLastLocationService::nearestAvailableDrivers() and
     * was never offered a ride.
     *
     * Same two guards the HTTP endpoint applies, so the two paths agree on who gets a
     * `rider` row: the addon has to be published and the account has to be a rider.
     *
     * `zone_id` matters as much as the coordinates -- the matching query filters on it,
     * so a row written without one can never match. The app's own value wins when it
     * sends one; otherwise the rider's registered zone stands in, which beats leaving
     * the column null and costs no geometry lookup on a ping that arrives every few
     * seconds.
     */
    private function syncRiderLocation(DeliveryMan $deliveryman, array $data, mixed $latitude, mixed $longitude): void
    {
        if (! addon_published_status('RideShare') || (int) $deliveryman->is_ride !== 1) {
            return;
        }

        try {
            app(UserLastLocationService::class)->upsertFor(
                userId: $deliveryman->id,
                type: 'rider',
                data: array_filter([
                    'user_id' => $deliveryman->id,
                    'type' => 'rider',
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'zone_id' => $data['zone_id'] ?? $deliveryman->zone_id,
                ], fn ($value) => $value !== null),
            );
        } catch (\Throwable $exception) {
            // A missed sync costs this rider one dispatch window, not the location
            // history or the broadcast that already succeeded above.
            info('rider_last_location_sync_failed: '.$exception->getMessage());
        }
    }

    private function feedRideTracker(DeliveryMan $deliveryman, array $data, array $points, array $newest, float $receivedAt): void
    {
        if (! addon_published_status('RideShare') || (int) $deliveryman->is_ride !== 1) {
            return;
        }

        $driverId = $deliveryman->id;
        $payload = GpsPoints::sample($newest, $data);

        app(RideTrackingService::class)->rememberPoints($driverId, $points);

        dispatch(fn () => app(RideTrackingService::class)->ingestForDriver($driverId, $payload, $receivedAt));
    }
}
