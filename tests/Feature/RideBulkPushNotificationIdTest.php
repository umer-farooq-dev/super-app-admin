<?php

namespace Tests\Feature;

use App\Jobs\Notification\SendPushNotification;
use App\Support\Notification\Fcm\FcmClient;
use App\Support\Notification\Fcm\FcmResult;
use App\Support\Notification\NotificationIdentity;
use App\Support\Notification\Reverb\ReverbChannels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/**
 * The bulk FCM path of a ride fan-out used to send one shared data map with no `notification_id`,
 * so an app receiving the same alert over the socket and FCM could not tell they were one.
 */
class RideBulkPushNotificationIdTest extends TestCase
{
    private function notification(): array
    {
        return [
            'title' => 'New Ride Request',
            'description' => 'You have a new ride request '.Str::random(8),
            'status' => 1,
            'ride_request_id' => 100383,
            'type' => 'ride_request',
            'action' => 'driver_new_ride_request',
        ];
    }

    public function test_each_driver_in_a_bulk_push_gets_the_id_the_socket_would_have_used(): void
    {
        // Presence routing off: every driver goes through the bulk FCM path.
        Cache::put('reverb_switch', false, 60);
        Queue::fake();

        $data = $this->notification();

        sendRideFanOutNotification($data, [7 => 'token-seven', 8 => ' token-eight '], ReverbChannels::DELIVERY_MAN);

        Queue::assertPushed(SendPushNotification::class, function (SendPushNotification $job) use ($data) {
            foreach ([7 => 'token-seven', 8 => 'token-eight'] as $driverId => $token) {
                $expected = NotificationIdentity::make(ReverbChannels::deliveryMan($driverId), null, $data);

                $this->assertSame($expected, $job->tokenData[$token]['notification_id'] ?? null,
                    'driver '.$driverId.' must carry the same id the socket path computes for them');
                $this->assertSame('firebase', $job->tokenData[$token]['transport']);
            }

            $this->assertArrayNotHasKey('notification_id', $job->payload['message']['data'],
                'the shared payload stays recipient-free; the id is per token');

            return true;
        });
    }

    public function test_the_job_merges_each_tokens_data_into_only_that_tokens_message(): void
    {
        $sent = [];

        $client = Mockery::mock(FcmClient::class);
        $client->shouldReceive('sendRawQuietly')->andReturnUsing(function (array $payload) use (&$sent) {
            $sent[$payload['message']['token']] = $payload['message']['data'];

            return FcmResult::ok('id');
        });

        $job = new SendPushNotification(
            payload: ['message' => ['data' => ['title' => 'New Ride Request']]],
            context: ['kind' => 'ride_bulk'],
            tokens: ['a', 'b'],
            tokenData: ['a' => ['notification_id' => 'id-a']],
        );

        $job->handle($client);

        $this->assertSame('id-a', $sent['a']['notification_id']);
        $this->assertSame('New Ride Request', $sent['a']['title']);
        $this->assertArrayNotHasKey('notification_id', $sent['b'], 'a token without its own data gets the shared map only');
    }
}
