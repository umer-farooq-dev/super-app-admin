<?php

namespace App\Support\Notification;

/**
 * The correlation key a client uses to render a notification once, no matter
 * which transport carried it.
 *
 * Deterministic rather than random, for one reason: the two transports are not
 * always produced by the same line of code. A value derived from the
 * notification's identity comes out the same from either side with nothing
 * threaded between them.
 *
 * `occurrence` is the discriminator for things that legitimately repeat. It is
 * the same concept SendPushNotification::fingerprint() already uses, so callers
 * that pass `context: ['occurrence' => $id]` get the right behaviour for free.
 */
class NotificationIdentity
{
    /**
     * Every key a payload uses to name the thing the notification is about.
     *
     * All of them, not just `order_id`: the ride payloads carry `ride_request_id`
     * and no order id at all, so two payments on different trips for the same fare
     * hashed to one key and a client's seen-set threw the second away. `data_id`
     * does the same job for a campaign, a transaction or a DM history row, and
     * `store_id` separates two of a vendor's stores getting the same words at once.
     *
     * A key the payload does not carry contributes an empty string, so adding one
     * here cannot make two genuinely identical notifications stop deduplicating --
     * it can only stop two different ones from colliding.
     */
    private const SUBJECT_KEYS = [
        'order_id',
        'ride_request_id',
        'trip_id',
        'data_id',
        'store_id',
    ];

    public static function make(?string $channel, ?string $token, array $data, array $context = []): string
    {
        $occurrence = $context['occurrence'] ?? self::chatOccurrence($data);

        // The recipient, not the transport address: a user who replaces their FCM
        // token mid-flight must not be treated as a different person.
        $recipient = $channel ?: 'token:'.sha1((string) $token);

        $parts = [
            $recipient,
            (string) ($data['type'] ?? ''),
            (string) ($data['title'] ?? ''),
            (string) ($data['description'] ?? ''),
            (string) $occurrence,
        ];

        foreach (self::SUBJECT_KEYS as $key) {
            $parts[] = (string) ($data[$key] ?? '');
        }

        return substr(hash('sha256', implode('|', $parts)), 0, 32);
    }

    /**
     * A chat message is the one notification whose text legitimately repeats —
     * sending "Hello" twice is two notifications, not one — and nothing else in the
     * hashed set separates them: same recipient, same type, no order id, same title,
     * same description. Both came out with one key, so a client's seen-set rendered
     * the first and discarded the second.
     *
     * The message row's own id is the discriminator, and it is already inside the
     * `message` payload that chatMessage() builds, so both transports hash the same
     * value and cross-transport correlation is untouched. An explicit
     * `context['occurrence']` still wins; this only fills the gap nobody was filling.
     */
    private static function chatOccurrence(array $data): ?string
    {
        if (($data['type'] ?? null) !== 'message') {
            return null;
        }

        $message = json_decode((string) ($data['message'] ?? ''), true);

        return isset($message['id']) ? 'message:'.$message['id'] : null;
    }
}
