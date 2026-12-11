<?php

return [

    'queues' => [
        'push' => 'notifications-high',
        'mail' => 'notifications',
        'bulk' => 'notifications-bulk',
    ],

    'retry' => [
        'tries' => 3,
        'backoff' => [10, 60, 300],
        'timeout' => 30,
    ],

    'token_columns' => [
        'users' => 'cm_firebase_token',
        'vendors' => 'firebase_token',
        'delivery_men' => 'fcm_token',
        'vendor_employees' => 'firebase_token',
        'guests' => 'fcm_token',
        'servicemen' => 'fcm_token',
    ],

    'sms' => [
        'connect_timeout' => 5,
        'timeout' => 10,
    ],

    'duplicate_window' => 30,

    /*
     * Reverb is the second transport for notifications that have one known
     * recipient. `presence_ttl` caches the "is this user connected" answer for a
     * few seconds so one event does not probe the socket server repeatedly;
     * `timeout` keeps a stalled probe from holding a queue worker, because a
     * failed probe just means the notification goes out over FCM instead.
     */
    'reverb' => [
        'timeout' => 2,
        'presence_ttl' => 5,

        // How long a queue worker may keep believing the admin switch is still
        // where it was. The worker holds settings in a per-process static that
        // only a restart clears, so this is read past it on a short cycle.
        'switch_ttl' => 10,
    ],

    'fcm' => [
        'connect_timeout' => 5,
        'timeout' => 10,
        'batch_size' => 100,
        'prune_dead_tokens' => true,
        'android_channel' => env('FCM_ANDROID_CHANNEL', '6ammart'),
        'sound' => 'notification.wav',

        /*
         * Android delivery priority, stated rather than inferred.
         *
         * 'high' is what lets a message through Doze and App Standby the moment
         * it arrives; 'normal' lets the OS hold it until the device's next
         * maintenance window, which on an idle phone is minutes away. FCM infers
         * high for a message that carries a `notification` block, and every
         * message built here carries one -- but a message that carries `data`
         * as well sits on the boundary of that rule, and the rule is Google's
         * to change. Saying it outright costs nothing and removes the guess.
         *
         * Google asks that high be reserved for messages a user is waiting on.
         * Everything routed through this client is exactly that: an order, a
         * ride, a chat message. Bulk marketing over FCM would not be, and should
         * set FCM_PRIORITY=normal rather than leave this as it stands.
         */
        'priority' => env('FCM_PRIORITY', 'high'),
    ],

    'log_channel' => env('NOTIFICATION_LOG_CHANNEL', 'notifications'),

];
