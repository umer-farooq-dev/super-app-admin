<?php

use App\Jobs\Notification\SendPushNotification;
use App\Support\Notification\NotificationGate;

function sendNotificationToHttp(array|null $data)
{
    if (! is_array($data)) {
        return false;
    }

    $target = data_get($data, 'message.token') ?? data_get($data, 'message.topic');

    if (! $target) {
        return false;
    }

    $content = sha1(json_encode(data_get($data, 'message.data', [])));

    if (! NotificationGate::isFirstSend($target, $content, ['kind' => 'ride'])) {
        return false;
    }

    SendPushNotification::dispatch(payload: $data, context: ['kind' => 'ride']);

    return true;
}

if (!function_exists('sendDeviceNotification')) {
    /**
     * `$actor` ('customer' or 'deliveryman') opts this send into presence routing:
     * Reverb while the recipient is connected, Firebase otherwise. Left null — as
     * every pre-existing caller leaves it — the behaviour is exactly what it was,
     * a straight FCM push, because the recipient's kind cannot be guessed from a
     * token or from an id that both tables share.
     */
    function sendDeviceNotification($fcm_token, $title, $description, $status, $image = null, $ride_request_id = null, $type = null, $action = null, $user_id = null, $user_name = null, array $notificationData = [], ?string $actor = null): bool|string
    {
        if ($actor !== null) {
            \App\Support\Notification\NotificationRouter::toRide($actor, $fcm_token, $user_id, $notificationData + [
                'title' => $title,
                'description' => $description,
                'status' => $status,
                'image' => $image,
                'ride_request_id' => $ride_request_id,
                'type' => $type,
                'action' => $action,
                'user_name' => $user_name,
            ]);

            return true;
        }

        return sendNotificationToHttp(rideNotificationPayload(
            $fcm_token, $title, $description, $status, $image, $ride_request_id, $type, $action, $user_name, $notificationData
        ));
    }
}

if (!function_exists('rideNotificationPayload')) {
    function rideNotificationPayload($fcm_token, $title, $description, $status, $image = null, $ride_request_id = null, $type = null, $action = null, $user_name = null, array $notificationData = []): array
    {
        $imageUrl = $image ? asset("storage/app/public/push-notification/$image") : null;

        $postData = [
            'message' => [
                'token' => $fcm_token,
                'data' => [
                    'title' => (string)$title,
                    'body' => (string)$description,
                    'status' => (string)$status,
                    "ride_request_id" => (string)$ride_request_id,
                    "type" => (string)$type,
                    "user_name" => (string)$user_name,
                    "title_loc_key" => (string)$ride_request_id,
                    "body_loc_key" => (string)$type,
                    "image" => (string)$imageUrl,
                    "action" => (string)$action,
                    "reward_type" => (string)($notificationData['reward_type'] ?? null),
                    "reward_amount" => (string)($notificationData['reward_amount'] ?? 0),
                    "next_level" => (string)($notificationData['next_level'] ?? null),
                    "sound" => "notification.wav",
                    "android_channel_id" => "hexaride"
                ],
                'notification' => [
                    'title' => (string)$title,
                    'body' => (string)$description,
                    "image" => (string)$imageUrl,
                ],
                "android" => [
                    'priority' => 'high',
                    "notification" => [
                        "channel_id" => "hexaride",
                        "sound" => "notification.wav",
                        "icon" => "notification_icon",
                    ]
                ],
                "apns" => [
                    "payload" => [
                        "aps" => [
                            "sound" => "notification.wav"
                        ]
                    ],
                    'headers' => [
                        'apns-priority' => '10',
                    ],
                ],
            ]
        ];

        return $postData;
    }
}

if (!function_exists('sendTopicNotification')) {
    function sendTopicNotification($topic, $title, $description, $image = null, $ride_request_id = null, $type = null, $sentBy = null, $tripReferenceId = null, $route = null, $senderType = null): bool|string
    {

        $image = asset('storage/app/public/push-notification') . '/' . $image;
        $postData = [
            'message' => [
                'topic' => $topic,
                'data' => [
                    'title' => (string)$title,
                    'body' => (string)$description,
                    "ride_request_id" => (string)$ride_request_id,
                    "type" => (string)$type,
                    "title_loc_key" => (string)$ride_request_id,
                    "body_loc_key" => (string)$type,
                    "image" => (string)$image,
                    "sound" => "notification.wav",
                    "android_channel_id" => "hexaride",
                    "sent_by" => (string)$sentBy,
                    "sender_type" => (string)$senderType,
                    "trip_reference_id" => (string)$tripReferenceId,
                    "route" => (string)$route,
                ],
                'notification' => [
                    'title' => (string)$title,
                    'body' => (string)$description,
                    "image" => (string)$image,
                ],
                "android" => [
                    'priority' => 'high',
                    "notification" => [
                        "channelId" => "hexaride"
                    ]
                ],
                "apns" => [
                    "payload" => [
                        "aps" => [
                            "sound" => "notification.wav"
                        ]
                    ],
                    'headers' => [
                        'apns-priority' => '10',
                    ],
                ],
            ]
        ];
        return sendNotificationToHttp($postData);
    }
}