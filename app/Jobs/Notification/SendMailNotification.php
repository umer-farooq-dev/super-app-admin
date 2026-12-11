<?php

namespace App\Jobs\Notification;

use App\Jobs\Notification\Concerns\QueuesNotification;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Mail;

class SendMailNotification implements ShouldQueue, ShouldQueueAfterCommit
{
    use QueuesNotification;

    public function __construct(
        public readonly mixed $recipient,
        public readonly Mailable $mailable,
        public readonly array $context = [],
    ) {
        $this->configureQueue('mail');
    }

    public static function to(mixed $recipient, Mailable $mailable, array $context = []): void
    {
        if (blank($recipient)) {
            return;
        }

        self::dispatchAfterCommit(
            fn () => self::dispatch($recipient, $mailable, $context),
            $context + ['mailable' => $mailable::class],
            'mail:'.json_encode($recipient),
            self::fingerprint($mailable, $context),
        );
    }

    private static function fingerprint(Mailable $mailable, array $context): ?string
    {
        try {
            return sha1(serialize($mailable).'|'.($context['occurrence'] ?? ''));
        } catch (\Throwable) {
            return null;
        }
    }

    public function handle(): void
    {
        if ($this->connection === 'sync') {
            try {
                Mail::to($this->recipient)->sendNow($this->mailable);
            } catch (\Throwable $exception) {
                $this->failed($exception);
            }

            return;
        }

        Mail::to($this->recipient)->sendNow($this->mailable);
    }

    public function failed(\Throwable $exception): void
    {
        $this->reportFailure('mail.send_failed', $exception, ['mailable' => $this->mailable::class]);
    }
}
