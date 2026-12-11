<?php

namespace App\Jobs\Notification;

use App\Events\Notification\NotificationBroadcast;
use App\Jobs\Notification\Concerns\QueuesNotification;
use App\Support\Notification\Fcm\FcmMessage;
use App\Support\Notification\Fcm\FcmTokenResolver;
use App\Support\Notification\NotificationConfig;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationPayload;
use App\Support\Notification\Ride\RidePayload;
use App\Support\Notification\Reverb\ReverbPresence;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Log;

/**
 * Picks the transport for one notification to one recipient, then hands off.
 *
 * The choice is made here rather than at the call site because it depends on
 * whether the recipient's socket is open *at send time*. Deciding in the
 * listener would answer a question that can change before the notification
 * actually goes out.
 *
 * Exactly one transport runs. That is the point: an FCM message carrying a
 * `notification` block is drawn by the OS tray without the app ever seeing it,
 * so a client-side key cannot suppress it. Not sending it is the only thing
 * that can. The key still rides along for the narrow case where the socket
 * drops between the probe and the broadcast.
 */
class RouteNotification implements ShouldQueue, ShouldQueueAfterCommit
{
    use QueuesNotification;

    public const FLAVOR_DEFAULT = 'default';

    /** RideShare sends a different key set; see RidePayload. */
    public const FLAVOR_RIDE = 'ride';

    public function __construct(
        public readonly ?string $channel,
        public readonly ?string $token,
        public readonly array $data,
        public readonly string $notificationId,
        public readonly array $context = [],
        public readonly ?string $webPushLink = null,
        public readonly string $flavor = self::FLAVOR_DEFAULT,
        public readonly ?string $webTopic = null,
        /**
         * The web-push link for $webTopic, kept separate from $webPushLink so that
         * routing a topic cannot change the device payload: these sites give the
         * panel a link but send the vendor's own device push without one.
         */
        public readonly ?string $webTopicLink = null,
    ) {
        $this->configureQueue('push');
    }

    public function handle(): void
    {
        // Same guard the FCM-only path applies, moved here because this job is
        // the one place both transports pass through. Keyed on the recipient and
        // on the correlation id, so a repeat of the same notification is dropped
        // whichever transport it would have taken.
        if (! $this->repeatable()
            && ! NotificationGate::isFirstSend($this->dedupeTarget(), $this->notificationId, $this->context + ['kind' => 'routed'])) {
            return;
        }

        if (ReverbPresence::isRecipientOnline($this->channel)) {
            $this->overSocket();

            return;
        }

        $this->overFirebase();
    }

    public function failed(\Throwable $exception): void
    {
        $this->reportFailure('notification.route_failed', $exception);
    }

    private function overSocket(): void
    {
        NotificationBroadcast::dispatch($this->channel, $this->socketPayload());

        $this->record(NotificationPayload::REVERB);
    }

    /**
     * Builds the payload the same way SendPushNotification::toDevice() would and
     * hands the finished array to the existing job, so retries, dead-token
     * pruning and failure logging all behave exactly as they did before.
     */
    private function overFirebase(): void
    {
        $sent = false;

        if (FcmTokenResolver::isUsable($this->token)) {
            SendPushNotification::dispatch(
                payload: $this->firebasePayload(),
                context: $this->context + ['kind' => 'device'],
            );

            $sent = true;
        }

        // A vendor panel has no device token -- its FCM arrives as web push on the
        // store's own `store_panel_{id}_message` topic, which makes that topic the
        // panel's Firebase transport rather than an extra one. It used to be sent
        // straight from the chat controllers, outside this job, so an online vendor
        // got the socket banner here and the push anyway: two banners for one
        // message. Routing it through the same branch keeps "exactly one transport"
        // true for a recipient whose only FCM address is a topic.
        if (filled($this->webTopic)) {
            SendPushNotification::toTopic(
                data: $this->data,
                topic: (string) $this->webTopic,
                type: (string) ($this->data['type'] ?? 'message'),
                webPushLink: $this->webTopicLink ?? $this->webPushLink,
                context: $this->context,
            );

            $sent = true;
        }

        if ($sent) {
            $this->record(NotificationPayload::FIREBASE);
        }
    }

    /**
     * Some notifications legitimately repeat and must never be deduplicated.
     *
     * Two identical chat messages a minute apart are two notifications, not one.
     * SendPushNotification::isRepeatable() already carves `type: message` out of
     * the FCM dedup for exactly this reason; mirroring the same rule here keeps a
     * routed chat notification from silently dropping the second "ok".
     */
    private function repeatable(): bool
    {
        return ($this->data['type'] ?? null) === 'message';
    }

    private function dedupeTarget(): string
    {
        return 'routed:'.($this->channel ?: 'token:'.sha1((string) $this->token));
    }

    private function socketPayload(): array
    {
        return $this->flavor === self::FLAVOR_RIDE
            ? RidePayload::data($this->data, NotificationPayload::REVERB, $this->notificationId)
            : NotificationPayload::data($this->data, NotificationPayload::REVERB, $this->notificationId, $this->webPushLink);
    }

    /**
     * The ride flavour reuses rideNotificationPayload() rather than rebuilding it:
     * that helper also sets the `hexaride` android channel, the high-priority APNs
     * headers and the notification block the rider apps expect. Only the three
     * routing fields are merged into its data map, so an app that ignores them
     * sees byte-identical output to before.
     */
    private function firebasePayload(): array
    {
        if ($this->flavor !== self::FLAVOR_RIDE) {
            return FcmMessage::toDevice((string) $this->token)
                ->alert(
                    title: $this->data['title'] ?? '',
                    body: $this->data['description'] ?? '',
                    image: $this->data['image'] ?? '',
                )
                ->data(NotificationPayload::data($this->data, NotificationPayload::FIREBASE, $this->notificationId, $this->webPushLink))
                ->toArray();
        }

        $payload = rideNotificationPayload(
            (string) $this->token,
            $this->data['title'] ?? '',
            $this->data['description'] ?? '',
            $this->data['status'] ?? '',
            $this->data['image'] ?? null,
            $this->data['ride_request_id'] ?? null,
            $this->data['type'] ?? null,
            $this->data['action'] ?? null,
            $this->data['user_name'] ?? null,
            $this->data,
        );

        $payload['message']['data']['notification_id'] = $this->notificationId;
        $payload['message']['data']['notification_ts'] = (string) (int) (microtime(true) * 1000);
        $payload['message']['data']['transport'] = NotificationPayload::FIREBASE;

        return $payload;
    }

    private function record(string $transport): void
    {
        Log::channel(NotificationConfig::logChannel())->info('notification.routed', $this->context + [
            'transport' => $transport,
            'notification_id' => $this->notificationId,
            'channel' => $this->channel,
            'type' => $this->data['type'] ?? null,
        ]);
    }
}
