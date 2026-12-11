<?php

namespace App\Support\Notification;

use App\Jobs\Notification\RouteNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Services\Chat\UserInfoService;
use App\Support\Notification\Fcm\FcmTokenResolver;
use App\Support\Notification\Reverb\ReverbChannels;
use App\Support\Notification\Reverb\ReverbCredentials;
use App\Support\Notification\Reverb\ReverbPresence;

/**
 * Entry point for a notification that has one known recipient and may travel
 * over either transport.
 *
 * Mirrors SendPushNotification::toDevice() on purpose — same argument order,
 * same `context` array — so a call site moves across by changing the class name
 * and naming who the recipient is.
 *
 * Only for sends with a single identifiable recipient. A topic send usually
 * reaches an audience whose members are a mix of online and offline, so "is the
 * channel occupied" has no answer that is right for all of them; those stay on
 * FCM.
 *
 * The one exception is a per-store topic such as `store_panel_{id}_message`. It
 * looks like a topic but addresses exactly one recipient -- that store's panel,
 * which has no device token and so receives its Firebase as web push. Passing it
 * as `$webTopic` lets the routing treat it as that recipient's FCM address
 * instead of an unconditional extra send.
 */
class NotificationRouter
{
    public static function toCustomer(mixed $token, mixed $customerId, array $data, array $context = [], ?string $webPushLink = null, ?string $webTopic = null, ?string $webTopicLink = null): void
    {
        self::send(ReverbChannels::customer($customerId), $token, $data, $context + ['actor' => ReverbChannels::CUSTOMER], $webPushLink, webTopic: $webTopic, webTopicLink: $webTopicLink);
    }

    public static function toDeliveryMan(mixed $token, mixed $deliveryManId, array $data, array $context = [], ?string $webPushLink = null, ?string $webTopic = null, ?string $webTopicLink = null): void
    {
        self::send(ReverbChannels::deliveryMan($deliveryManId), $token, $data, $context + ['actor' => ReverbChannels::DELIVERY_MAN], $webPushLink, webTopic: $webTopic, webTopicLink: $webTopicLink);
    }

    /**
     * The vendor; and when the notification is about one of their stores (VendorAudience::tag), the
     * employees working in it as well (multi-store plan, Phase 6).
     */
    public static function toVendor(mixed $token, mixed $vendorId, array $data, array $context = [], ?string $webPushLink = null, ?string $webTopic = null, ?string $webTopicLink = null): void
    {
        self::send(ReverbChannels::vendor($vendorId), $token, $data, $context + ['actor' => ReverbChannels::VENDOR], $webPushLink, webTopic: $webTopic, webTopicLink: $webTopicLink);

        if (! empty($data['store_id'])) {
            $employeeContext = [
                'batch' => 'store-employees',
                'store_id' => $data['store_id'],
            ] + array_intersect_key($context, ['occurrence' => true]);

            // Presence-routed per employee: whoever is on the socket gets it there, the rest by FCM.
            SendPushNotification::toMany(
                self::fanOut(ReverbChannels::VENDOR_EMPLOYEE, VendorAudience::employeeTargets($data['store_id']), $data, $employeeContext),
                $data,
                $webPushLink,
                $employeeContext,
            );
        }
    }

    /**
     * Can this notification reach the customer over *either* transport?
     *
     * Callers gate on this instead of on the FCM token alone. A token that is
     * missing, placeholder or pruned-dead no longer means "undeliverable" — it
     * means "not deliverable by Firebase", and the socket may still carry it.
     *
     * Still false when neither transport can work: no usable token and either no
     * account to subscribe with (a guest) or no socket server configured. That
     * keeps the early return doing its job rather than queueing a job that has
     * nowhere to go.
     */
    public static function canReachCustomer(mixed $token, mixed $customerId): bool
    {
        return self::canReach(ReverbChannels::customer($customerId), $token);
    }

    public static function canReachVendor(mixed $token, mixed $vendorId): bool
    {
        return self::canReach(ReverbChannels::vendor($vendorId), $token);
    }

    public static function canReachDeliveryMan(mixed $token, mixed $deliveryManId): bool
    {
        return self::canReach(ReverbChannels::deliveryMan($deliveryManId), $token);
    }

    private static function canReach(?string $channel, mixed $token): bool
    {
        return FcmTokenResolver::isUsable($token)
            || ($channel !== null && ReverbCredentials::enabled());
    }

    /**
     * RideShare, which carries its own payload shape (see RidePayload).
     *
     * `$actor` is `customer` or `deliveryman` — a RideShare driver is a Rider,
     * which extends DeliveryMan, so drivers share the delivery-man channel and
     * id space rather than needing one of their own.
     */
    public static function toRide(string $actor, mixed $token, mixed $id, array $data, array $context = []): void
    {
        $channel = match ($actor) {
            ReverbChannels::CUSTOMER => ReverbChannels::customer($id),
            ReverbChannels::DELIVERY_MAN => ReverbChannels::deliveryMan($id),
            default => null,
        };

        self::send(
            $channel,
            $token,
            $data,
            $context + ['actor' => $actor, 'kind' => 'ride'],
            null,
            RouteNotification::FLAVOR_RIDE,
        );
    }

    /**
     * A RideShare fan-out: one notification to many recipients at once.
     *
     * `$targets` is [recipientId => token], the shape rideFanOutTargets() already
     * builds. Occupancy for the whole set is resolved in a single request, then
     * the group is split: whoever is connected gets a broadcast, everybody else
     * stays on the existing chunked FCM path. Probing each recipient separately
     * would be one round trip per driver on a dispatch that may reach dozens.
     *
     * Returns the tokens that were NOT routed over the socket, so the caller can
     * hand exactly those to its bulk sender.
     */
    public static function rideFanOut(string $actor, array $targets, array $data, array $context = []): array
    {
        return self::fanOutTo($actor, $targets, $data, $context, RouteNotification::FLAVOR_RIDE, 'ride_fanout');
    }

    /**
     * One notification to a group, each member presence-routed on their own.
     *
     * `$targets` is `[recipientId => token|null]`. Everyone whose channel is
     * occupied is dispatched over the socket; the tokens of the rest are returned
     * for the caller's existing FCM batch, so a converted call site keeps its
     * `toMany()` and simply feeds it fewer tokens.
     *
     * A null token is deliberately allowed. A recipient with no usable FCM token is
     * still reachable over the socket, and filtering the list by token before the
     * probe -- which is what these call sites used to do -- silently excluded them
     * from the one transport that could have reached them.
     *
     * Presence for the whole group costs a single request, so this does not get
     * more expensive as the group grows.
     */
    public static function fanOut(string $actor, array $targets, array $data, array $context = []): array
    {
        return self::fanOutTo($actor, $targets, $data, $context, RouteNotification::FLAVOR_DEFAULT, 'fanout');
    }

    private static function fanOutTo(
        string $actor,
        array $targets,
        array $data,
        array $context,
        string $flavor,
        string $kind,
    ): array {
        if ($targets === []) {
            return [];
        }

        $channelFor = static fn (mixed $id): ?string => match ($actor) {
            ReverbChannels::CUSTOMER => ReverbChannels::customer($id),
            ReverbChannels::DELIVERY_MAN => ReverbChannels::deliveryMan($id),
            ReverbChannels::VENDOR => ReverbChannels::vendor($id),
            ReverbChannels::SERVICEMAN => ReverbChannels::serviceman($id),
            ReverbChannels::VENDOR_EMPLOYEE => ReverbChannels::vendorEmployee($id),
            default => null,
        };

        $byChannel = [];

        foreach ($targets as $id => $token) {
            $channel = $channelFor($id);

            if ($channel !== null) {
                $byChannel[$channel] = $id;
            }
        }

        $online = ReverbPresence::occupiedAmong(array_keys($byChannel), 'private-notifications.');

        foreach ($online as $channel) {
            $id = $byChannel[$channel];

            RouteNotification::dispatch(
                channel: $channel,
                // The token rides along even though this one was picked for the
                // socket: if the connection drops between the probe and the job,
                // the job's own check falls back to FCM instead of dropping it.
                token: $targets[$id],
                data: $data,
                notificationId: NotificationIdentity::make($channel, null, $data, $context),
                context: $context + ['actor' => $actor, 'kind' => $kind],
                flavor: $flavor,
            );

            unset($targets[$id]);
        }

        return array_values($targets);
    }

    /**
     * Dispatch when the recipient's kind is only known at runtime.
     *
     * The chat panels resolve whoever is being messaged — a customer one moment,
     * a delivery man the next — from a request field, so they cannot call the
     * per-actor methods directly.
     */
    public static function toActor(?string $actor, mixed $token, mixed $id, array $data, array $context = [], ?string $webPushLink = null, ?string $webTopic = null, ?string $webTopicLink = null): void
    {
        // `delivery_man` is the chat module's spelling, `deliveryman` the channel's.
        $actor = $actor === UserInfoService::TYPE_DELIVERY_MAN ? ReverbChannels::DELIVERY_MAN : $actor;

        match ($actor) {
            ReverbChannels::CUSTOMER => self::toCustomer($token, $id, $data, $context, $webPushLink, $webTopic, $webTopicLink),
            ReverbChannels::DELIVERY_MAN => self::toDeliveryMan($token, $id, $data, $context, $webPushLink, $webTopic, $webTopicLink),
            ReverbChannels::VENDOR => self::toVendor($token, $id, $data, $context, $webPushLink, $webTopic, $webTopicLink),

            // No actor to route to — an admin party, a rental driver, a UserInfo
            // with no owner. There is still a token in some of those cases, and it
            // used to be pushed to, so it still is: unroutable must not mean
            // undelivered.
            default => self::toFirebaseOnly($token, $data, $context, $webPushLink, $webTopic, $webTopicLink),
        };
    }

    private static function toFirebaseOnly(mixed $token, array $data, array $context, ?string $webPushLink, ?string $webTopic = null, ?string $webTopicLink = null): void
    {
        if (FcmTokenResolver::isUsable($token)) {
            SendPushNotification::toDevice($token, $data, $webPushLink, $context);
        }

        if (filled($webTopic)) {
            SendPushNotification::toTopic($data, (string) $webTopic, (string) ($data['type'] ?? 'message'), $webTopicLink ?? $webPushLink, $context);
        }
    }

    /**
     * A recipient with no channel (a guest, who has no account to subscribe with)
     * still goes through here: the socket probe answers false for them and they
     * get FCM, with the same payload shape as everyone else.
     */
    private static function send(
        ?string $channel,
        mixed $token,
        array $data,
        array $context,
        ?string $webPushLink,
        string $flavor = RouteNotification::FLAVOR_DEFAULT,
        ?string $webTopic = null,
        ?string $webTopicLink = null,
    ): void {
        $token = FcmTokenResolver::isUsable($token) ? (string) $token : null;

        // A topic counts as an address here: a vendor panel reaches this with no
        // device token at all, and dropping out early would have silenced it.
        if ($channel === null && $token === null && blank($webTopic)) {
            return;
        }

        RouteNotification::dispatch(
            channel: $channel,
            token: $token,
            data: $data,
            notificationId: NotificationIdentity::make($channel, $token, $data, $context),
            context: $context,
            webPushLink: $webPushLink,
            flavor: $flavor,
            webTopic: $webTopic,
            webTopicLink: $webTopicLink,
        );
    }
}
