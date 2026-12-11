<?php

namespace App\Support\Notification\Reverb;

/**
 * Recipient -> channel name, the way config('notification.token_columns') maps a
 * recipient to an FCM token column. One place so the channel the server probes,
 * the channel it broadcasts on, and the channel routes/channels.php authorises
 * can never drift apart.
 *
 * Names stay inside Pusher's allowed character set (/\A#?[-a-zA-Z0-9_=@,.;]+\z/),
 * which is what Reverb validates against.
 */
class ReverbChannels
{
    public const CUSTOMER = 'customer';

    public const DELIVERY_MAN = 'deliveryman';

    public const VENDOR = 'vendor';

    /** A Service-module serviceman, who authorises on the `serviceman` guard. */
    public const SERVICEMAN = 'serviceman';

    /**
     * A vendor's staff account. Its own id space, separate from the owner vendor's,
     * so a store's employees are addressed individually rather than through the
     * vendor channel they have no business listening on.
     */
    public const VENDOR_EMPLOYEE = 'employee';

    /** The Laravel-side name, i.e. what PrivateChannel() and Broadcast::channel() use. */
    public static function for(string $actor, mixed $id): ?string
    {
        if (blank($id) || ! is_numeric($id) || (int) $id <= 0) {
            return null;
        }

        return 'notifications.'.$actor.'.'.(int) $id;
    }

    public static function customer(mixed $id): ?string
    {
        return self::for(self::CUSTOMER, $id);
    }

    public static function deliveryMan(mixed $id): ?string
    {
        return self::for(self::DELIVERY_MAN, $id);
    }

    public static function vendor(mixed $id): ?string
    {
        return self::for(self::VENDOR, $id);
    }

    public static function serviceman(mixed $id): ?string
    {
        return self::for(self::SERVICEMAN, $id);
    }

    public static function vendorEmployee(mixed $id): ?string
    {
        return self::for(self::VENDOR_EMPLOYEE, $id);
    }

    /**
     * A chat thread. Both parties subscribe while the thread is open, which is
     * what makes the open conversation update — the per-recipient notification
     * channels above only say "something happened".
     */
    public static function conversation(mixed $conversationId): ?string
    {
        if (blank($conversationId) || ! is_numeric($conversationId) || (int) $conversationId <= 0) {
            return null;
        }

        return 'conversation.'.(int) $conversationId;
    }

    public const ADMIN = 'admin';

    /**
     * A party's chat-list feed: every conversation change they are involved in —
     * a new message, a thread marked seen — lands here so their inbox list can
     * update its unread badge, preview and ordering without re-fetching or being
     * inside the thread.
     *
     * Admin is a single shared feed rather than one per admin: conversations
     * store the admin side as the sentinel id 0, not a real admin id, so there is
     * no per-admin identity to route to. Every admin panel subscribes to the one
     * `chat-list.admin` channel.
     */
    public static function chatList(string $actor, mixed $id = null): ?string
    {
        if ($actor === self::ADMIN) {
            return 'chat-list.admin';
        }

        if (blank($id) || ! is_numeric($id) || (int) $id <= 0) {
            return null;
        }

        return 'chat-list.'.$actor.'.'.(int) $id;
    }

    /**
     * Every channel that means "this recipient's app is open".
     *
     * Presence routing asks whether the recipient is reachable over the socket,
     * but a client only has to be subscribed to *something* for that to be true.
     * Clients differ: an app may sit on its notification channel, a panel on its
     * inbox feed, both on neither when no inbox is showing. Probing one channel
     * and calling the recipient offline because that particular one is empty is
     * how a connected user ends up getting an FCM banner anyway.
     *
     * Derived from the notification channel's own name, so no caller has to
     * thread the actor and id through a second time.
     */
    public static function presenceSiblings(string $notificationChannel): array
    {
        if (! str_starts_with($notificationChannel, 'notifications.')) {
            return [$notificationChannel];
        }

        return [
            $notificationChannel,
            'chat-list.'.substr($notificationChannel, strlen('notifications.')),
        ];
    }

    /**
     * The wire name. Laravel prefixes private channels with `private-` before they
     * reach the socket server, so the occupancy probe has to ask for that form.
     */
    public static function wire(string $channel): string
    {
        return str_starts_with($channel, 'private-') ? $channel : 'private-'.$channel;
    }
}
