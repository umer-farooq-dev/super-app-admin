<?php

namespace App\Support\Notification\Ride;

use App\Support\Notification\NotificationPayload;

/**
 * The RideShare counterpart of NotificationPayload.
 *
 * RideShare has always sent a different key set from the rest of the system —
 * `ride_request_id`, `user_name`, `action`, the reward trio — built by
 * rideNotificationPayload() in app/Library/Notification.php. The rider and
 * customer apps parse that shape, so the socket frame reproduces it exactly
 * rather than normalising it to the core dictionary; the only additions are the
 * three routing fields every transport carries.
 *
 * Keys and ordering deliberately mirror rideNotificationPayload()'s `data` map.
 * If that one gains a field, this one has to gain it too.
 */
class RidePayload
{
    public static function data(array $data, string $transport, string $notificationId): array
    {
        $rideRequestId = (string) ($data['ride_request_id'] ?? '');
        $type = (string) ($data['type'] ?? '');

        return array_map(static fn ($value) => (string) $value, [
            'title' => $data['title'] ?? '',
            'body' => $data['description'] ?? '',
            'status' => $data['status'] ?? '',
            'ride_request_id' => $rideRequestId,
            'type' => $type,
            'user_name' => $data['user_name'] ?? '',
            'title_loc_key' => $rideRequestId,
            'body_loc_key' => $type,
            'image' => self::imageUrl($data['image'] ?? null),
            'action' => $data['action'] ?? '',
            'reward_type' => $data['reward_type'] ?? '',
            'reward_amount' => $data['reward_amount'] ?? 0,
            'next_level' => $data['next_level'] ?? '',
            'sound' => 'notification.wav',
            'android_channel_id' => 'hexaride',

            'notification_id' => $notificationId,
            'notification_ts' => (int) (microtime(true) * 1000),
            'transport' => $transport,
        ]);
    }

    /** Same resolution rideNotificationPayload() uses, so both transports show one image. */
    public static function imageUrl(mixed $image): string
    {
        return $image ? asset('storage/app/public/push-notification/'.$image) : '';
    }

    public const FIREBASE = NotificationPayload::FIREBASE;

    public const REVERB = NotificationPayload::REVERB;
}
