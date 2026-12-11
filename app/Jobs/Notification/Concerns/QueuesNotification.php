<?php

namespace App\Jobs\Notification\Concerns;

use App\Support\Notification\NotificationConfig;
use App\Support\Notification\NotificationGate;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

trait QueuesNotification
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    public array $backoff;

    public int $timeout;

    protected function configureQueue(string $type): void
    {
        $this->tries = NotificationConfig::tries();
        $this->backoff = NotificationConfig::backoff();
        $this->timeout = NotificationConfig::timeout();

        $this->onConnection(NotificationConfig::connection());
        $this->onQueue(NotificationConfig::queueFor($type));
    }

    protected static function dispatchAfterCommit(callable $dispatch, array $context, ?string $dedupeTarget = null, ?string $dedupeContent = null): void
    {
        DB::afterCommit(function () use ($dispatch, $context, $dedupeTarget, $dedupeContent) {
            if ($dedupeTarget !== null && $dedupeContent !== null && ! NotificationGate::isFirstSend($dedupeTarget, $dedupeContent, $context)) {
                return;
            }

            try {
                $pending = $dispatch();

                if ($pending instanceof PendingDispatch && NotificationConfig::isSync()) {
                    $pending->afterResponse();
                }

                unset($pending);
            } catch (\Throwable $exception) {
                self::logError('notification.dispatch_failed', $context, $exception);
            }
        });
    }

    protected function reportFailure(string $message, \Throwable $exception, array $extra = []): void
    {
        self::logError($message, $this->context + $extra, $exception);
    }

    private static function logError(string $message, array $context, \Throwable $exception): void
    {
        Log::channel(NotificationConfig::logChannel())->error($message, $context + ['error' => $exception->getMessage()]);
    }
}
