<?php

namespace App\Support\Notification\Reverb;

use App\Support\Notification\NotificationConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Is this recipient holding a live socket right now?
 *
 * Reverb answers GET /apps/{id}/channels/{channel} with `occupied`, which is true
 * while at least one connection is subscribed. For a per-recipient private channel
 * that is exactly "this user has the app open".
 *
 * Every failure answers false. Offline is the safe assumption: it routes the
 * notification to FCM, which is what the system did before this existed.
 */
class ReverbPresence
{
    public static function isOnline(?string $channel): bool
    {
        if (blank($channel) || ! ReverbCredentials::enabled()) {
            return false;
        }

        $wire = ReverbChannels::wire($channel);
        $ttl = ReverbCredentials::presenceTtl();

        // A single order status change probes the same recipient more than once
        // (status push plus whatever else the listener runs). The short TTL
        // collapses those into one HTTP call without outliving the answer.
        if ($ttl <= 0) {
            return self::probe($wire);
        }

        return (bool) Cache::remember('reverb_presence:'.sha1($wire), $ttl, fn () => self::probe($wire));
    }

    /**
     * Which of these channels are occupied, in one request.
     *
     * A ride dispatch fans out to every nearby driver at once; probing each one
     * separately would be one HTTP round trip per driver. Reverb's channels
     * endpoint accepts a prefix filter, so the whole set is answered by a single
     * call and the result intersected locally.
     *
     * An empty array on failure, like isOnline()'s false: nobody is treated as
     * online and everyone falls back to FCM, which is what happened before any
     * of this existed.
     */
    /**
     * Is this recipient reachable over the socket at all?
     *
     * Not "is this one channel occupied" — that was the question being asked, and
     * it is the wrong one: a vendor panel sits on its inbox feed and never joins
     * its notification channel, so it looked offline and every notification went
     * out as an FCM banner while the socket was right there updating the page.
     *
     * Short-circuits on the first hit, and each probe is cached, so the usual
     * cost is one request or none.
     */
    public static function isRecipientOnline(?string $notificationChannel): bool
    {
        if (blank($notificationChannel)) {
            return false;
        }

        foreach (ReverbChannels::presenceSiblings($notificationChannel) as $channel) {
            if (self::isOnline($channel)) {
                return true;
            }
        }

        return false;
    }

    /**
     * How many connections are subscribed to this channel right now.
     *
     * Reverb reports subscription_count only when it is asked for by name, and this
     * answers 0 both for an empty channel and for any failure — callers read a
     * lower count as "nobody is there", so failure degrades in the safe direction.
     *
     * Deliberately uncached, unlike isOnline(): that cache exists to collapse
     * repeated probes of one recipient inside a single send, while a caller asking
     * for a count is deciding something about this exact moment.
     */
    public static function subscriberCount(?string $channel): int
    {
        if (blank($channel) || ! ReverbCredentials::enabled()) {
            return 0;
        }

        $client = ReverbCredentials::client();

        if ($client === null) {
            return 0;
        }

        $wire = ReverbChannels::wire($channel);

        try {
            return (int) data_get(
                $client->getChannelInfo($wire, ['info' => 'subscription_count']),
                'subscription_count',
                0
            );
        } catch (\Throwable $exception) {
            Log::channel(NotificationConfig::logChannel())->warning('reverb.subscriber_count_failed', [
                'channel' => $wire,
                'error' => $exception->getMessage(),
            ]);

            return 0;
        }
    }

    public static function occupiedAmong(array $channels, string $prefix): array
    {
        if ($channels === [] || ! ReverbCredentials::enabled()) {
            return [];
        }

        $client = ReverbCredentials::client();

        if ($client === null) {
            return [];
        }

        try {
            $occupied = (array) $client->getChannels(['filter_by_prefix' => $prefix])->channels;
        } catch (\Throwable $exception) {
            Log::channel(NotificationConfig::logChannel())->warning('reverb.bulk_presence_failed', [
                'prefix' => $prefix,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }

        return array_values(array_filter(
            $channels,
            static fn (string $channel) => array_key_exists(ReverbChannels::wire($channel), $occupied),
        ));
    }

    private static function probe(string $wire): bool
    {
        $client = ReverbCredentials::client();

        if ($client === null) {
            return false;
        }

        try {
            return (bool) data_get($client->getChannelInfo($wire), 'occupied', false);
        } catch (\Throwable $exception) {
            Log::channel(NotificationConfig::logChannel())->warning('reverb.presence_probe_failed', [
                'channel' => $wire,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public static function forget(?string $channel): void
    {
        if (filled($channel)) {
            Cache::forget('reverb_presence:'.sha1(ReverbChannels::wire($channel)));
        }
    }
}
