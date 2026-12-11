<?php

namespace App\Support\Notification;

use Illuminate\Support\Facades\Cache;

class NotificationConfig
{
    public static function connection(): string
    {
        return (string) config('queue.default', 'sync');
    }

    public static function isSync(): bool
    {
        return self::connection() === 'sync';
    }

    public static function workerRunning(): bool
    {
        return ! self::isSync() && now()->timestamp - (int) Cache::get('schedule_heartbeat', 0) < 180;
    }

    public static function queueFor(string $type): string
    {
        return config('notification.queues.'.$type, config('notification.queues.mail'));
    }

    public static function workerQueues(): array
    {
        return array_values(array_unique([
            self::queueFor('push'),
            self::queueFor('mail'),
            self::queueFor('bulk'),
            (string) config('queue.connections.'.self::connection().'.queue', 'default'),
        ]));
    }

    public static function tries(): int
    {
        return (int) config('notification.retry.tries', 3);
    }

    public static function backoff(): array
    {
        return (array) config('notification.retry.backoff', [10, 60, 300]);
    }

    public static function timeout(): int
    {
        return (int) config('notification.retry.timeout', 30);
    }

    public static function duplicateWindow(): int
    {
        return (int) config('notification.duplicate_window', 30);
    }

    public static function logChannel(): string
    {
        return (string) config('notification.log_channel', 'notifications');
    }
}
