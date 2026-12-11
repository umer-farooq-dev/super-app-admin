<?php

namespace App\Jobs\Notification;

use App\Jobs\Notification\Concerns\QueuesNotification;
use App\Support\Notification\Fcm\DeadTokenPruner;
use App\Support\Notification\Fcm\FcmClient;
use App\Support\Notification\Fcm\FcmMessage;
use App\Support\Notification\Fcm\FcmTokenResolver;
use App\Support\Notification\NotificationConfig;
use App\Support\Notification\NotificationPayload;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;

class SendPushNotification implements ShouldQueue, ShouldQueueAfterCommit
{
    use Batchable, QueuesNotification;

    public array $tokens = [];

    /**
     * `$tokenData` is `[token => [key => value]]`, merged into that token's data map only. It is
     * how a batch carries a per-recipient `notification_id` while sharing one payload.
     */
    public function __construct(
        public readonly array $payload,
        public readonly array $context = [],
        array $tokens = [],
        public readonly array $tokenData = [],
    ) {
        $this->tokens = $tokens;
        $this->configureQueue($tokens === [] ? 'push' : 'bulk');
    }

    public static function toDevice(mixed $token, array $data, ?string $webPushLink = null, array $context = []): void
    {
        self::dispatchMessage(self::deviceMessage((string) $token, $data, $webPushLink), $context + ['kind' => 'device']);
    }

    public static function toTopic(array $data, string $topic, string $type, ?string $webPushLink = null, array $context = []): void
    {
        $message = FcmMessage::toTopic($topic)
            ->alert(title: $data['title'] ?? '', body: $data['description'] ?? '', image: $data['image'] ?? '')
            ->data(self::topicPayload($data, $type, $webPushLink));

        self::dispatchMessage($message, $context + ['kind' => 'topic', 'topic' => $topic]);
    }

    public static function silentToTopic(array $data, string $topic, string $type): void
    {
        $message = FcmMessage::toTopic($topic)
            ->dataOnly()
            ->data([
                'title' => $data['title'] ?? '',
                'body' => $data['description'] ?? '',
                'type' => $type,
                'image' => $data['image'] ?? '',
                'body_loc_key' => $type,
            ]);

        self::dispatchMessage($message, ['kind' => 'silent_topic', 'topic' => $topic]);
    }

    public static function toMany(array $tokens, array $data, ?string $webPushLink = null, array $context = []): int
    {
        $tokens = FcmTokenResolver::clean($tokens);

        if ($tokens === []) {
            return 0;
        }

        $payload = self::deviceMessage('', $data, $webPushLink)->toArray();
        $chunks = FcmTokenResolver::chunks($tokens);
        $context += ['kind' => 'bulk_device'];

        if (! NotificationConfig::isSync()) {
            self::dispatchAfterCommit(fn () => Bus::batch(array_map(
                fn (array $chunk) => new self(payload: $payload, context: $context, tokens: $chunk),
                $chunks,
            ))
                ->name($context['batch'] ?? 'push-bulk')
                ->allowFailures()
                ->onConnection(NotificationConfig::connection())
                ->onQueue(NotificationConfig::queueFor('bulk'))
                ->dispatch(), $context, 'bulk:'.sha1(implode(',', $tokens)), self::fingerprint($payload, $context));

            return count($tokens);
        }

        foreach ($chunks as $chunk) {
            self::dispatchAfterCommit(fn () => self::dispatch(payload: $payload, context: $context, tokens: $chunk), $context, 'bulk:'.sha1(implode(',', $chunk)), self::fingerprint($payload, $context));
        }

        return count($tokens);
    }

    public function handle(FcmClient $client): void
    {
        if ($this->tokens !== []) {
            $this->sendToEachToken($client);

            return;
        }

        $result = $this->connection === 'sync'
            ? $client->sendRawQuietly($this->payload, $this->context)
            : $client->sendRaw($this->payload, $this->context);

        if ($result->tokenIsDead) {
            DeadTokenPruner::prune(data_get($this->payload, 'message.token'));
        }
    }

    public function failed(\Throwable $exception): void
    {
        if ($this->tokens === []) {
            $this->reportFailure('push.job_failed', $exception);

            return;
        }

        $this->reportFailure('push.bulk_job_failed', $exception, ['tokens' => count($this->tokens)]);
    }

    private function sendToEachToken(FcmClient $client): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $sent = 0;
        $pruned = 0;

        foreach ($this->tokens as $token) {
            $payload = $this->payload;
            $payload['message']['token'] = $token;

            if (isset($this->tokenData[$token])) {
                $payload['message']['data'] = array_merge($payload['message']['data'] ?? [], $this->tokenData[$token]);
            }

            $result = $client->sendRawQuietly($payload, $this->context);

            if ($result->sent) {
                $sent++;
            }

            if ($result->tokenIsDead) {
                $pruned += DeadTokenPruner::prune($token);
            }
        }

        $attempted = count($this->tokens);

        if ($sent < $attempted) {
            Log::channel(NotificationConfig::logChannel())->warning('push.bulk_chunk_failures', $this->context + [
                'attempted' => $attempted,
                'sent' => $sent,
                'failed' => $attempted - $sent,
                'pruned' => $pruned,
            ]);
        }
    }

    private static function dispatchMessage(FcmMessage $message, array $context): void
    {
        if (! $message->isBroadcast() && ! FcmTokenResolver::isUsable($message->target())) {
            return;
        }

        $payload = $message->toArray();

        self::dispatchAfterCommit(
            fn () => self::dispatch($payload, $context),
            $context,
            self::isRepeatable($payload, $context) ? null : ($message->isBroadcast() ? 'topic:' : 'device:').$message->target(),
            self::fingerprint($payload, $context),
        );
    }

    private static function isRepeatable(array $payload, array $context): bool
    {
        return ($context['kind'] ?? null) === 'silent_topic' || data_get($payload, 'message.data.type') === 'message';
    }

    private static function fingerprint(array $payload, array $context): string
    {
        return sha1(json_encode($payload).'|'.($context['occurrence'] ?? ''));
    }

    private static function deviceMessage(string $token, array $data, ?string $webPushLink): FcmMessage
    {
        return FcmMessage::toDevice($token)
            ->alert(title: $data['title'] ?? '', body: $data['description'] ?? '', image: $data['image'] ?? '')
            ->data((isset($data['store_id']) ? ['store_id' => $data['store_id'], 'store_name' => $data['store_name'] ?? ''] : []) + NotificationPayload::extras($data) + [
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
                'sound' => self::sound(),
            ]);
    }

    private static function topicPayload(array $data, string $type, ?string $webPushLink): array
    {
        $hasOrder = isset($data['order_id']);

        $payload = [
            'title' => $data['title'] ?? '',
            'body' => $data['description'] ?? '',
        ];

        if ($hasOrder) {
            $payload['order_id'] = $data['order_id'];
            $payload['order_type'] = $data['order_type'] ?? '';
        }

        $payload['type'] = $type;
        $payload['image'] = $data['image'] ?? '';

        foreach (['data_id', 'store_id', 'module_id', 'zone_id'] as $key) {
            if (filled($data[$key] ?? null)) {
                $payload[$key] = (string) $data[$key];
            }
        }

        if ($hasOrder) {
            $payload['module_id'] = $data['module_id'] ?? '';
            $payload['zone_id'] = $data['zone_id'] ?? '';
            $payload['title_loc_key'] = $data['order_id'];
        }

        $payload['body_loc_key'] = $type;
        $payload['click_action'] = $webPushLink ?: '';
        $payload['sound'] = self::sound();

        return $payload;
    }

    private static function sound(): string
    {
        return (string) config('notification.fcm.sound', 'notification.wav');
    }
}
