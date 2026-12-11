<?php

namespace App\Support\Notification;

/**
 * The one data dictionary both transports carry.
 *
 * Deliberately the same key set SendPushNotification::deviceMessage() builds, so
 * an app that already parses an FCM push parses a Reverb frame with the same
 * code. The three fields below are the only additions:
 *
 *   notification_id  correlation key, identical on both transports
 *   notification_ts  unix milliseconds, so a client can age its seen-set out
 *   transport        which one actually carried this copy
 *
 * `transport` is the only field whose value differs between the two.
 */
class NotificationPayload
{
    public const FIREBASE = 'firebase';

    public const REVERB = 'reverb';

    public static function data(array $data, string $transport, string $notificationId, ?string $webPushLink = null): array
    {
        // Every value a string, because FcmMessage::data() casts the same way. A
        // client that reads order_id as text off one transport must not get a
        // number off the other.
        // A vendor-side notification names its store, so a vendor with several opens the right one
        // (multi-store plan, decision #33). Only then: other recipients' payloads stay as they were.
        $store = isset($data['store_id']) ? ['store_id' => $data['store_id'], 'store_name' => $data['store_name'] ?? ''] : [];

        return array_map(static fn ($value) => (string) $value, $store + self::extras($data) + [
            'title' => $data['title'] ?? '',
            'body' => $data['description'] ?? '',
            'image' => $data['image'] ?? '',
            'order_id' => $data['order_id'] ?? '',
            'trip_id' => $data['trip_id'] ?? '',
            'status' => $data['status'] ?? '',
            'type' => $data['type'] ?? '',
            'data_id' => $data['data_id'] ?? '',
            'advertisement_id' => $data['advertisement_id'] ?? '',
            'conversation_id' => $data['conversation_id'] ?? '',
            'module_id' => $data['module_id'] ?? '',
            'sender_type' => $data['sender_type'] ?? '',
            'order_type' => $data['order_type'] ?? '',
            'click_action' => $webPushLink ?: '',
            'sound' => (string) config('notification.fcm.sound', 'notification.wav'),
            'notification_id' => $notificationId,
            'notification_ts' => (string) (int) (microtime(true) * 1000),
            'transport' => $transport,
        ]);
    }

    /** Keys only some pushes carry (prescription request/offer, restocked item) so the app opens them; other pushes are unchanged. */
    public static function extras(array $data): array
    {
        return (array_key_exists('requestId', $data) ? ['requestId' => $data['requestId'] ?? '', 'offerId' => $data['offerId'] ?? ''] : [])
            + (isset($data['item_id']) ? ['item_id' => $data['item_id']] : []);
    }
}
