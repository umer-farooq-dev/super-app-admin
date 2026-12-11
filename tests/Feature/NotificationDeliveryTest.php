<?php

namespace Tests\Feature;

use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Mail\TestEmailSender;
use App\Models\UserNotification;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationConfig;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;
use Illuminate\Support\Facades\Log;
use Mockery;
use App\Models\Notification;

class NotificationDeliveryTest extends TestCase
{
    use InspectsNotifications;

    private array $captured = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->captured = [];

        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'test-token', 'expires_in' => 3600], 200);
            }

            if (str_contains($request->url(), 'fcm.googleapis.com')) {
                $this->captured[] = json_decode((string) $request->body(), true);
            }

            return Http::response(['name' => 'projects/x/messages/1'], 200);
        });
    }

    private function data(): array
    {
        return ['title' => 'T', 'description' => 'D', 'image' => '', 'type' => 'order_status'];
    }

    private function inline(): void
    {
        config()->set('queue.default', 'sync');
        Bus::withoutDispatchingAfterResponses();
    }

    public function test_a_database_connection_queues_on_the_push_queue(): void
    {
        config()->set('queue.default', 'database');
        Queue::fake();

        SendPushNotification::toDevice('a-valid-token', $this->data());

        $this->assertCount(0, $this->captured);
        Queue::assertPushed(SendPushNotification::class, function ($job) {
            return $job->connection === 'database' && $job->queue === 'notifications-high';
        });
    }

    public function test_the_same_payload_is_produced_inline_and_queued(): void
    {
        $this->inline();
        SendPushNotification::toDevice('a-valid-token', $this->data());
        $inlinePayload = $this->captured[0];

        config()->set('queue.default', 'database');
        Queue::fake();
        SendPushNotification::toDevice('a-valid-token', $this->data());

        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->payload === $inlinePayload);
    }

    public function test_a_rolled_back_transaction_sends_nothing(): void
    {
        config()->set('queue.default', 'sync');

        DB::beginTransaction();
        SendPushNotification::toDevice('a-valid-token', $this->data());
        DB::rollBack();

        $this->app->terminate();

        $this->assertCount(0, $this->captured, 'A rolled back transaction must not notify.');
    }

    public function test_a_committed_transaction_sends_after_the_response(): void
    {
        config()->set('queue.default', 'sync');

        DB::beginTransaction();
        SendPushNotification::toDevice('a-valid-token', $this->data());
        DB::commit();

        $this->assertCount(0, $this->captured);

        $this->app->terminate();

        $this->assertCount(1, $this->captured, 'The push should go out once the transaction commits.');
    }

    public function test_bulk_sends_chunk_and_skip_placeholder_tokens(): void
    {
        config()->set('notification.fcm.batch_size', 2);
        $this->inline();

        $accepted = SendPushNotification::toMany(
            ['tok-a', 'tok-b', 'tok-c', '@', '', null, 'tok-a'],
            $this->data(),
        );

        $this->assertSame(3, $accepted, 'Placeholders and duplicates should be dropped.');
        $this->assertCount(3, $this->captured);
    }

    public function test_bulk_batches_on_a_real_queue(): void
    {
        config()->set('notification.fcm.batch_size', 2);
        config()->set('queue.default', 'database');
        Queue::fake();

        SendPushNotification::toMany(['tok-a', 'tok-b', 'tok-c'], $this->data());

        $this->assertCount(0, $this->captured);
        Queue::assertPushed(SendPushNotification::class, 2);
        Queue::assertPushed(SendPushNotification::class, fn (SendPushNotification $job) => count($job->tokens) === 2
            && $job->queue === 'notifications-bulk');
    }

    public function test_an_unusable_token_never_reaches_the_queue(): void
    {
        config()->set('queue.default', 'database');
        Queue::fake();

        SendPushNotification::toDevice('@', $this->data());
        SendPushNotification::toDevice('', $this->data());
        SendPushNotification::toDevice(null, $this->data());
        SendPushNotification::toDevice('  ', $this->data());

        Queue::assertNothingPushed();
    }

    public function test_the_same_push_within_the_window_is_sent_once(): void
    {
        config()->set('queue.default', 'database');
        config()->set('notification.duplicate_window', 30);
        Queue::fake();

        SendPushNotification::toDevice('a-valid-token', $this->data());
        SendPushNotification::toDevice('a-valid-token', $this->data());
        SendPushNotification::toDevice('another-valid-token', $this->data());
        SendPushNotification::toDevice('a-valid-token', ['title' => 'Other'] + $this->data());

        Queue::assertPushed(SendPushNotification::class, 3);
    }

    public function test_the_same_mail_within_the_window_is_sent_once(): void
    {
        config()->set('queue.default', 'database');
        config()->set('notification.duplicate_window', 30);
        Queue::fake();

        SendMailNotification::to('someone@example.test', new TestEmailSender);
        SendMailNotification::to('someone@example.test', new TestEmailSender);
        SendMailNotification::to('someone-else@example.test', new TestEmailSender);

        Queue::assertPushed(SendMailNotification::class, 2);
    }

    public function test_the_same_feed_row_within_the_window_is_saved_once(): void
    {
        config()->set('notification.duplicate_window', 30);
        $data = ['title' => 'Duplicate check '.uniqid(), 'description' => 'D'];

        DB::beginTransaction();

        try {
            app(UserNotificationService::class)->record(1, $data);
            app(UserNotificationService::class)->record(1, $data);
            app(UserNotificationService::class)->recordForVendor(1, $data);

            $this->assertSame(1, UserNotification::where('user_id', 1)->where('data', json_encode($data))->count());
            $this->assertSame(1, UserNotification::where('vendor_id', 1)->where('data', json_encode($data))->count());
        } finally {
            DB::rollBack();
        }
    }

    public function test_a_repeat_is_skipped_only_when_it_matches_the_last_send_to_that_target(): void
    {
        config()->set('queue.default', 'database');
        config()->set('notification.duplicate_window', 30);
        Queue::fake();
        $activated = ['title' => 'Activated'] + $this->data();
        $suspended = ['title' => 'Suspended'] + $this->data();

        SendPushNotification::toDevice('a-valid-token', $activated);
        SendPushNotification::toDevice('a-valid-token', $suspended);
        SendPushNotification::toDevice('a-valid-token', $activated);
        SendPushNotification::toDevice('a-valid-token', $activated);

        $titles = Queue::pushed(SendPushNotification::class)->map(fn (SendPushNotification $job) => data_get($job->payload, 'message.data.title'))->values()->all();

        $this->assertSame(['Activated', 'Suspended', 'Activated'], $titles);
    }

    public function test_separate_occurrences_of_an_identical_notification_are_all_delivered(): void
    {
        config()->set('queue.default', 'database');
        config()->set('notification.duplicate_window', 30);
        Queue::fake();

        SendPushNotification::toDevice('a-valid-token', $this->data(), context: ['occurrence' => 101]);
        SendPushNotification::toDevice('a-valid-token', $this->data(), context: ['occurrence' => 102]);
        SendPushNotification::toDevice('a-valid-token', $this->data(), context: ['occurrence' => 102]);
        SendMailNotification::to('someone@example.test', new TestEmailSender, context: ['occurrence' => 101]);
        SendMailNotification::to('someone@example.test', new TestEmailSender, context: ['occurrence' => 102]);

        Queue::assertPushed(SendPushNotification::class, 2);
        Queue::assertPushed(SendMailNotification::class, 2);
    }

    public function test_separate_occurrences_each_get_a_feed_row(): void
    {
        config()->set('notification.duplicate_window', 30);
        $data = ['title' => 'Fund added '.uniqid(), 'description' => 'D'];

        DB::beginTransaction();

        try {
            app(UserNotificationService::class)->record(1, $data, occurrence: 501);
            app(UserNotificationService::class)->record(1, $data, occurrence: 502);
            app(UserNotificationService::class)->record(1, $data, occurrence: 502);

            $this->assertSame(2, UserNotification::where('user_id', 1)->where('data', json_encode($data))->count());
        } finally {
            DB::rollBack();
        }
    }

    public function test_a_rolled_back_send_does_not_block_the_retry(): void
    {
        config()->set('queue.default', 'database');
        config()->set('notification.duplicate_window', 30);
        Queue::fake();

        try {
            DB::transaction(function () {
                SendPushNotification::toDevice('a-valid-token', $this->data());

                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }

        SendPushNotification::toDevice('a-valid-token', $this->data());

        Queue::assertPushed(SendPushNotification::class, 1);
    }

    public function test_a_zero_window_sends_every_repeat(): void
    {
        config()->set('queue.default', 'database');
        config()->set('notification.duplicate_window', 0);
        Queue::fake();

        SendPushNotification::toDevice('a-valid-token', $this->data());
        SendPushNotification::toDevice('a-valid-token', $this->data());

        Queue::assertPushed(SendPushNotification::class, 2);
    }

    public function test_the_scheduled_worker_drains_the_notification_queues_and_the_default_queue(): void
    {
        config()->set('queue.default', 'database');

        $this->assertSame(
            ['notifications-high', 'notifications', 'notifications-bulk', 'default'],
            NotificationConfig::workerQueues(),
        );
    }

    public function test_every_mailable_is_queueable(): void
    {
        $paths = array_merge(
            glob(base_path('app/Mail/*.php')) ?: [],
            glob(base_path('Modules/Rental/Emails/*.php')) ?: [],
            glob(base_path('Modules/Service/Emails/*.php')) ?: [],
        );

        $offenders = [];

        foreach ($paths as $path) {
            $source = file_get_contents($path);

            if (! preg_match('/class\s+\w+\s+extends\s+Mailable/', $source)) {
                continue;
            }

            if (! str_contains($source, 'implements ShouldQueue') || ! str_contains($source, 'QueueableMailable')) {
                $offenders[] = basename($path);
            }
        }

        $this->assertSame([], $offenders, 'Every mailable must be queueable so it follows the queue connection.');
    }

    public function test_mail_notifier_queues_on_the_app_queue_connection(): void
    {
        config()->set('queue.default', 'database');
        Queue::fake();

        SendMailNotification::to('someone@example.com', new TestEmailSender);

        Queue::assertPushed(SendMailNotification::class, function ($job) {
            return $job->mailable instanceof TestEmailSender
                && $job->connection === 'database'
                && $job->queue === 'notifications';
        });
    }

    public function test_a_blank_recipient_sends_nothing(): void
    {
        Mail::fake();

        SendMailNotification::to(null, new TestEmailSender);
        SendMailNotification::to('', new TestEmailSender);

        Mail::assertNothingOutgoing();
    }

    public function test_a_direct_mail_call_still_honours_the_queue_connection(): void
    {
        config()->set('queue.default', 'database');
        Queue::fake();

        Mail::to('someone@example.com')->send(new TestEmailSender);

        Queue::assertPushed(SendQueuedMailable::class, fn ($job) => $job->mailable->connection === 'database');
    }

    public function test_switching_the_queue_connection_switches_the_mail_connection(): void
    {
        Queue::fake();

        config()->set('queue.default', 'sync');
        Bus::withoutDispatchingAfterResponses();
        SendMailNotification::to('a@example.com', new TestEmailSender);

        config()->set('queue.default', 'database');
        SendMailNotification::to('b@example.com', new TestEmailSender);

        $connections = [];
        Queue::assertPushed(SendMailNotification::class, function ($job) use (&$connections) {
            $connections[] = $job->connection;

            return true;
        });

        $this->assertSame(['sync', 'database'], $connections, 'The mail connection must follow QUEUE_CONNECTION.');
    }

    public function test_the_admin_test_mail_reports_an_unreachable_mail_server(): void
    {
        config()->set('mail.driver', 'smtp');
        config()->set('mail.host', '127.0.0.1');
        config()->set('mail.port', 1);
        app('mail.manager')->forgetMailers();

        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.mail.send', ['email' => 'someone@example.com']))
            ->assertOk()
            ->assertExactJson(['success' => 2]);
    }

    public function test_chat_messages_and_silent_pushes_are_never_treated_as_duplicates(): void
    {
        config()->set('queue.default', 'database');
        config()->set('notification.duplicate_window', 30);
        Queue::fake();
        $run = uniqid();
        $chat = ['title' => 'Chat '.$run, 'description' => 'ok', 'image' => '', 'type' => 'message', 'conversation_id' => 7];
        $order = ['title' => 'Order '.$run, 'description' => 'D', 'image' => '', 'type' => 'order_status'];

        foreach ([1, 2] as $attempt) {
            SendPushNotification::toDevice('a-valid-token', $chat);
            SendPushNotification::silentToTopic($order, 'maintenance_'.$run, 'maintenance');
            SendPushNotification::toDevice('a-valid-token', $order);
        }

        $titles = Queue::pushed(SendPushNotification::class)->map(fn (SendPushNotification $job) => data_get($job->payload, 'message.data.title'))->countBy()->all();

        $this->assertSame(['Chat '.$run => 2, 'Order '.$run => 3], $titles);
    }

    public function test_a_failed_queue_push_is_logged_instead_of_breaking_the_caller(): void
    {
        config()->set('queue.connections.broken', ['driver' => 'database', 'connection' => null, 'table' => 'no_such_notification_jobs', 'queue' => 'default', 'retry_after' => 90]);
        config()->set('queue.default', 'broken');
        Log::shouldReceive('channel')->with(NotificationConfig::logChannel())->andReturnSelf();
        Log::shouldReceive('error')->once()->with('notification.dispatch_failed', Mockery::type('array'));

        SendPushNotification::toDevice('a-valid-token', $this->data());
    }

    public function test_the_admin_push_notification_reaches_the_zone_topic(): void
    {
        config()->set('queue.default', 'database');
        Queue::fake();
        $title = 'Weekend sale '.uniqid();

        try {
            $this->actingAsSuperAdmin()
                ->post(route('admin.notification.store'), ['notification_title' => $title, 'description' => 'Up to 50% off', 'tergat' => 'customer', 'zone' => 'all'])
                ->assertOk();

            $this->assertSame(['all_zone_customer'], $this->pushedTopics());
        } finally {
            Notification::where('title', $title)->delete();
        }
    }
}
