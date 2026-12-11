<?php

namespace Tests\Feature;

use App\Events\Order\OrderAcceptedByDeliveryMan;
use App\Events\Order\OrderOfflinePaymentSubmitted;
use App\Events\Order\OrderOfflinePaymentUpdated;
use App\Events\Order\OrderRefundRequested;
use App\Events\Order\ParcelDeliveryChargeRefunded;
use App\Events\Order\PosOrderPaidFromWallet;
use App\Mail\RefundRequest;
use App\Models\BusinessSetting;
use App\Models\NotificationSetting;
use App\Models\Order;
use App\Models\UserNotification;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class OrderSideNotificationEventTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private const CUSTOMER_KEYS = [
        'customer_order_notification',
        'customer_refund_request_approval',
        'customer_pos_order_wallet_notification',
    ];

    private ?Order $order = null;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('queue.default', 'database');

        $this->order = Order::with(['customer', 'zone', 'module', 'store'])
            ->where('is_guest', 0)
            ->whereHas('customer')
            ->first();

        if (! $this->order) {
            $this->markTestSkipped('dataset has no order with a customer');
        }

        $this->order->customer->forceFill(['cm_firebase_token' => 'a-customer-token'])->save();
        $this->order->customer->refresh();

        NotificationSetting::where('type', 'customer')
            ->whereIn('key', self::CUSTOMER_KEYS)
            ->update(['push_notification_status' => 'active', 'mail_status' => 'active']);
        NotificationSetting::where('type', 'admin')->where('key', 'order_refund_request')->update(['mail_status' => 'active']);
        BusinessSetting::updateOrCreate(['key' => 'refund_request_mail_status_admin'], ['value' => '1']);
        NotificationGate::flush();
        config()->set('mail.status', 1);
    }

    public function test_a_submitted_offline_payment_alerts_the_admin_topic(): void
    {
        Queue::fake();

        OrderOfflinePaymentSubmitted::dispatch($this->order);

        $this->assertSame(['admin_message'], $this->pushedTopics());
    }

    public function test_updated_offline_payment_info_pushes_the_customer_and_writes_a_feed_row(): void
    {
        $rows = UserNotification::where('user_id', $this->order->user_id)->count();
        Queue::fake();

        OrderOfflinePaymentUpdated::dispatch($this->order);

        $pushes = $this->devicePushesTo('a-customer-token');

        $this->assertCount(1, $pushes);
        $this->assertSame(
            NotificationMessages::offlinePaymentInfoUpdated($this->order)['title'],
            data_get($pushes[0]->payload, 'message.data.title'),
        );
        $this->assertSame($rows + 1, UserNotification::where('user_id', $this->order->user_id)->count());
    }

    public function test_a_delivery_man_accepting_the_order_pushes_the_customer_without_a_feed_row(): void
    {
        $rows = UserNotification::where('user_id', $this->order->user_id)->count();
        Queue::fake();

        OrderAcceptedByDeliveryMan::dispatch($this->order);

        $this->assertCount(1, $this->devicePushesTo('a-customer-token'));
        $this->assertSame($rows, UserNotification::where('user_id', $this->order->user_id)->count());
    }

    public function test_a_parcel_delivery_charge_refund_pushes_the_customer(): void
    {
        Queue::fake();

        ParcelDeliveryChargeRefunded::dispatch($this->order, true);

        $pushes = $this->devicePushesTo('a-customer-token');

        $this->assertCount(1, $pushes);
        $this->assertSame(
            NotificationMessages::parcelDeliveryChargeRefunded($this->order, true)['description'],
            data_get($pushes[0]->payload, 'message.data.body'),
        );
    }

    public function test_a_pos_order_paid_from_the_wallet_pushes_the_customer(): void
    {
        Queue::fake();

        PosOrderPaidFromWallet::dispatch($this->order, $this->order->customer);

        $this->assertCount(1, $this->devicePushesTo('a-customer-token'));
    }

    public function test_a_refund_request_emails_the_super_admin(): void
    {
        Queue::fake();

        OrderRefundRequested::dispatch($this->order);

        $this->assertCount(1, $this->mailsOf(RefundRequest::class));
    }

    public function test_a_closed_gate_sends_nothing(): void
    {
        NotificationSetting::where('type', 'customer')
            ->whereIn('key', self::CUSTOMER_KEYS)
            ->update(['push_notification_status' => 'inactive']);
        NotificationGate::flush();
        Queue::fake();

        OrderOfflinePaymentUpdated::dispatch($this->order);
        OrderAcceptedByDeliveryMan::dispatch($this->order);
        ParcelDeliveryChargeRefunded::dispatch($this->order, false);
        PosOrderPaidFromWallet::dispatch($this->order, $this->order->customer);

        $this->assertSame([], $this->devicePushesTo('a-customer-token'));
    }
}
