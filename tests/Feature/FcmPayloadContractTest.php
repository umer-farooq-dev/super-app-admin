<?php

namespace Tests\Feature;

use App\Support\Notification\Fcm\FcmClient;
use App\Support\Notification\Fcm\FcmException;
use App\Support\Notification\Fcm\FcmMessage;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use App\Jobs\Notification\SendPushNotification;

class FcmPayloadContractTest extends TestCase
{
    private array $captured = [];

    private $fcmResponder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->captured = [];
        config()->set('queue.default', 'sync');
        Bus::withoutDispatchingAfterResponses();
        $this->fcmResponder = fn () => Http::response(['name' => 'projects/x/messages/1'], 200);

        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'test-token', 'expires_in' => 3600], 200);
            }

            if (str_contains($request->url(), 'fcm.googleapis.com')) {
                $this->captured[] = json_decode((string) $request->body(), true);

                return ($this->fcmResponder)($request);
            }

            return Http::response([], 200);
        });
    }

    private function richData(): array
    {
        return [
            'title' => 'T', 'description' => 'D', 'image' => 'IMG', 'type' => 'order_status',
            'order_id' => 11, 'trip_id' => 22, 'status' => 'ST', 'data_id' => 33,
            'advertisement_id' => 44, 'conversation_id' => 55, 'module_id' => 66,
            'sender_type' => 'customer', 'order_type' => 'delivery', 'zone_id' => 77,
        ];
    }

    private function bareData(): array
    {
        return ['title' => 'T', 'description' => 'D', 'image' => 'IMG', 'type' => 'x'];
    }

    private function sole(): array
    {
        $this->assertCount(1, $this->captured, 'Expected exactly one FCM request.');

        return $this->captured[0];
    }

    public function test_a_prescription_push_carries_request_and_offer_ids(): void
    {
        SendPushNotification::toDevice('a-valid-token', \App\Support\Notification\NotificationMessages::prescriptionOfferReceived(7, 9, 'Pharmacy'), null);

        $data = $this->sole()['message']['data'];
        $this->assertSame('7', $data['requestId']);
        $this->assertSame('9', $data['offerId']);
        $this->assertSame('prescription_offer', $data['type']);

        // The Reverb copy carries the same pair.
        $frame = \App\Support\Notification\NotificationPayload::data(\App\Support\Notification\NotificationMessages::prescriptionRequestAssigned(7), 'reverb', 'n1');
        $this->assertSame(['7', ''], [$frame['requestId'], $frame['offerId']]);
        $this->assertSame([7, 5], array_values(\App\Support\Notification\NotificationPayload::extras(\App\Support\Notification\NotificationMessages::prescriptionRequestCancelled(7, 5))));
    }

    public function test_a_restock_push_carries_the_item_id(): void
    {
        SendPushNotification::toDevice('a-valid-token', \App\Support\Notification\NotificationMessages::pharmacyItemRestocked(12, 3, 4, 'Napa', 'Pharmacy'), null);

        $data = $this->sole()['message']['data'];
        $this->assertSame(['12', '3', 'pharmacy_restock'], [$data['item_id'], $data['store_id'], $data['type']]);

        $frame = \App\Support\Notification\NotificationPayload::data(\App\Support\Notification\NotificationMessages::pharmacyItemRestocked(12, 3, 4, 'Napa', 'Pharmacy'), 'reverb', 'n1');
        $this->assertSame('12', $frame['item_id']);
    }

    public function test_device_payload_keys_and_order_are_stable(): void
    {
        SendPushNotification::toDevice('a-valid-token', $this->richData(), 'https://link');

        $message = $this->sole()['message'];

        $this->assertSame('a-valid-token', $message['token']);
        $this->assertSame([
            'title', 'body', 'image', 'order_id', 'trip_id', 'status', 'type', 'data_id',
            'advertisement_id', 'conversation_id', 'module_id', 'sender_type', 'order_type',
            'click_action', 'sound',
        ], array_keys($message['data']));

        $this->assertSame('11', $message['data']['order_id']);
        $this->assertSame('https://link', $message['data']['click_action']);
        $this->assertSame('notification.wav', $message['data']['sound']);
        $this->assertSame(['title' => 'T', 'body' => 'D', 'image' => 'IMG'], $message['notification']);
        $this->assertSame('6ammart', $message['android']['notification']['channelId']);
        $this->assertSame('notification.wav', $message['apns']['payload']['aps']['sound']);

        // Delivery priority is part of the contract, not a detail: dropping to
        // 'normal' lets Android hold a notification until its next maintenance
        // window, which on an idle phone is minutes rather than seconds.
        $this->assertSame('high', $message['android']['priority']);
        $this->assertSame('10', $message['apns']['headers']['apns-priority']);
    }

    public function test_topic_payload_with_order_id_keeps_loc_keys(): void
    {
        SendPushNotification::toTopic($this->richData(), 'admin_message', 'order_request', 'https://link');

        $message = $this->sole()['message'];

        $this->assertSame('admin_message', $message['topic']);
        $this->assertSame([
            'title', 'body', 'order_id', 'order_type', 'type', 'image', 'data_id', 'module_id',
            'zone_id', 'title_loc_key', 'body_loc_key', 'click_action', 'sound',
        ], array_keys($message['data']));

        $this->assertSame('11', $message['data']['title_loc_key']);
        $this->assertSame('order_request', $message['data']['body_loc_key']);
    }

    public function test_topic_payload_without_order_id_uses_short_shape(): void
    {
        SendPushNotification::toTopic($this->bareData(), 'zone_1_customer', 'general');

        $message = $this->sole()['message'];

        $this->assertSame([
            'title', 'body', 'type', 'image', 'body_loc_key', 'click_action', 'sound',
        ], array_keys($message['data']));

        $this->assertSame('', $message['data']['click_action']);
    }

    public function test_demo_reset_and_maintenance_are_data_only(): void
    {
        SendPushNotification::silentToTopic($this->bareData(), 'topic', 'maintenance');
        $message = $this->sole()['message'];

        $this->assertSame(['title', 'body', 'type', 'image', 'body_loc_key'], array_keys($message['data']));
        $this->assertArrayNotHasKey('notification', $message);
        $this->assertArrayNotHasKey('android', $message);
        $this->assertArrayNotHasKey('apns', $message);

        $this->captured = [];
        SendPushNotification::silentToTopic($this->bareData(), 'topic', 'maintenance');
        $maintenance = $this->sole()['message'];

        $this->assertSame($message['data'], $maintenance['data']);
    }

    public function test_retryable_failures_do_not_escape_to_the_caller(): void
    {
        $this->fcmResponder = fn () => Http::response(['error' => ['status' => 'UNAVAILABLE', 'message' => 'down']], 503);

        SendPushNotification::toDevice('a-valid-token', $this->bareData());
        SendPushNotification::toTopic($this->bareData(), 'topic', 'general');
        SendPushNotification::silentToTopic($this->bareData(), 'topic', 'maintenance');

        $this->assertCount(3, $this->captured, 'All three sends should have reached the fake transport.');
    }

    public function test_client_reports_dead_tokens_without_asking_for_a_retry(): void
    {
        $this->fcmResponder = fn () => Http::response([
            'error' => ['status' => 'UNREGISTERED', 'message' => 'token no longer valid'],
        ], 404);

        $result = app(FcmClient::class)->sendRaw(
            FcmMessage::toDevice('a-valid-token')->alert('T', 'D')->data(['type' => 'x'])->toArray(),
        );

        $this->assertFalse($result->sent);
        $this->assertTrue($result->tokenIsDead);
        $this->assertSame('UNREGISTERED', $result->errorCode);
    }

    public function test_client_throws_on_retryable_status_so_the_queue_can_retry(): void
    {
        $this->fcmResponder = fn () => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503);

        $this->expectException(FcmException::class);

        app(FcmClient::class)->sendRaw(
            FcmMessage::toDevice('a-valid-token')->alert('T', 'D')->data(['type' => 'x'])->toArray(),
        );
    }

    public function test_client_reports_the_message_id_on_success(): void
    {
        $result = app(FcmClient::class)->sendRaw(
            FcmMessage::toDevice('a-valid-token')->alert('T', 'D')->data(['type' => 'x'])->toArray(),
        );

        $this->assertTrue($result->sent);
        $this->assertSame('projects/x/messages/1', $result->messageId);
    }
}
