<?php

namespace Tests\Feature;

use App\Events\Order\DeliveryManAssignedToOrder;
use App\Events\Order\OrderOfflinePaymentReviewed;
use App\Events\Order\OrderPaidOnline;
use App\Events\Order\OrderPlaced;
use App\Events\Order\OrderRefundRequestReviewed;
use App\Events\Order\OrderStatusChanged;
use App\Events\Order\OrderSwitchedToCashOnDelivery;
use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\RouteNotification;
use App\Listeners\Notifications\SendCashOnDeliverySwitchNotification;
use App\Listeners\Notifications\SendOrderPaidOnlineNotification;
use App\Listeners\Notifications\SendOrderPlacedNotification;
use App\Listeners\Notifications\SendOrderStatusNotification;
use App\Mail\OrderVerificationMail;
use App\Mail\PlaceOrder;
use App\Mail\RefundRejected;
use App\Mail\UserOfflinePaymentMail;
use App\Models\BusinessSetting;
use App\Models\DeliveryMan;
use App\Models\Guest;
use App\Models\NotificationSetting;
use App\Models\Order;
use App\Models\StoreNotificationSetting;
use App\Models\UserNotification;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\Reverb\ReverbChannels;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;
use App\Events\Order\OrderDeliveryOtpRequested;

class OrderNotificationEventTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private const CUSTOMER_SETTINGS = [
        'customer_order_notification',
        'customer_delivery_verification',
        'customer_offline_payment_approve',
        'customer_offline_payment_deny',
        'customer_refund_request_approval',
        'customer_refund_request_rejaction',
    ];

    private const MAIL_TEMPLATES = [
        'place_order_mail_status_user',
        'order_verification_mail_status_user',
        'offline_payment_approve_mail_status_user',
        'offline_payment_deny_mail_status_user',
        'refund_order_mail_status_user',
        'refund_request_deny_mail_status_user',
    ];

    private ?Order $order = null;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('queue.default', 'database');
        $this->order = Order::with(['customer', 'delivery_man', 'store.vendor', 'zone', 'module'])
            ->where('is_guest', 0)
            ->where('order_type', 'delivery')
            ->whereHas('customer')
            ->whereNotNull('delivery_man_id')
            ->first();

        if (! $this->order) {
            $this->markTestSkipped('dataset has no delivery order with a customer and a delivery man');
        }

        $this->order->customer->forceFill(['cm_firebase_token' => 'a-customer-token', 'email' => 'buyer@example.test'])->save();
        $this->order->customer->refresh();
        $this->enableNotifications();
    }

    public function test_every_order_moment_sends_the_status_notification_first(): void
    {
        $listeners = Event::getRawListeners();

        $this->assertSame([SendOrderStatusNotification::class], $listeners[OrderStatusChanged::class]);
        $this->assertSame([SendOrderStatusNotification::class, SendOrderPlacedNotification::class], $listeners[OrderPlaced::class]);
        $this->assertSame([SendOrderStatusNotification::class, SendOrderPaidOnlineNotification::class], $listeners[OrderPaidOnline::class]);
        $this->assertSame([SendOrderStatusNotification::class, SendCashOnDeliverySwitchNotification::class], $listeners[OrderSwitchedToCashOnDelivery::class]);
    }

    public function test_a_registered_customer_gets_one_otp_email_for_a_placed_order(): void
    {
        $this->order->order_status = 'pending';
        Queue::fake();

        OrderPlaced::dispatch($this->order);

        $this->assertCount(1, $this->mailsOf(OrderVerificationMail::class));
        $this->assertCount(1, $this->mailsOf(PlaceOrder::class));
        $this->assertSame('buyer@example.test', $this->mailsOf(PlaceOrder::class)[0]->recipient);
    }

    public function test_a_guest_placed_order_emails_the_contact_address_with_the_otp(): void
    {
        $guestOrder = $this->guestOrder();
        $guestOrder->order_status = 'pending';
        Queue::fake();

        OrderPlaced::dispatch($guestOrder);

        $this->assertSame(['guest@example.test'], array_map(fn ($job) => $job->recipient, $this->mailsOf(PlaceOrder::class)));
        $this->assertSame(['guest@example.test'], array_map(fn ($job) => $job->recipient, $this->mailsOf(OrderVerificationMail::class)));
    }

    public function test_a_guest_paid_online_otp_email_uses_the_contact_name(): void
    {
        $guestOrder = $this->guestOrder();
        Queue::fake();

        OrderPaidOnline::dispatch($guestOrder);

        $mails = $this->mailsOf(OrderVerificationMail::class);

        $this->assertCount(1, $mails);
        $this->assertSame('guest@example.test', $mails[0]->recipient);
        $this->assertSame('Guest Contact', $this->mailableProperty($mails[0]->mailable, 'name'));
    }

    public function test_a_guest_refund_rejection_reaches_only_the_guest(): void
    {
        $guestOrder = $this->guestOrder();
        $guestOrder->order_status = 'refund_request_canceled';
        $guestOrder->setRelation('guest', (new Guest)->forceFill(['fcm_token' => 'a-guest-token']));
        $guestOrder->setRelation('customer', $this->order->customer);
        Queue::fake();
        $rows = UserNotification::where('user_id', $this->order->customer->id)->count();

        OrderRefundRequestReviewed::dispatch($guestOrder, false);

        $this->assertCount(1, $this->devicePushesTo('a-guest-token'));
        $this->assertCount(0, $this->devicePushesTo('a-customer-token'));
        Queue::assertNotPushed(SendMailNotification::class);
        $this->assertSame($rows, UserNotification::where('user_id', $this->order->customer->id)->count());
    }

    public function test_offline_payment_review_emails_use_the_raw_address(): void
    {
        foreach (['approved' => true, 'denied' => false] as $decision => $verified) {
            Queue::fake();

            OrderOfflinePaymentReviewed::dispatch(order: $this->order, verified: $verified, note: 'Transfer not found');

            $mails = $this->mailsOf(UserOfflinePaymentMail::class);

            $this->assertCount(1, $mails);
            $this->assertSame('buyer@example.test', $mails[0]->recipient);
            $this->assertSame($decision, $this->mailableProperty($mails[0]->mailable, 'status'));
        }
    }

    public function test_the_admin_cash_on_delivery_switch_dispatches_the_switch_event(): void
    {
        $this->order->forceFill(['payment_method' => 'offline_payment'])->save();
        Event::fake([OrderSwitchedToCashOnDelivery::class]);

        $this->actingAsSuperAdmin(moduleId: $this->order->module_id)
            ->post(route('admin.order.switch_to_cod', $this->order->id))
            ->assertRedirect();

        Event::assertDispatched(OrderSwitchedToCashOnDelivery::class, fn (OrderSwitchedToCashOnDelivery $event) => $event->order->id === $this->order->id
            && $event->order->payment_method === 'cash_on_delivery');
    }

    public function test_a_cash_on_delivery_switch_emails_the_order_placed_mail(): void
    {
        $this->order->forceFill(['order_status' => 'pending', 'payment_method' => 'cash_on_delivery']);
        Queue::fake();

        OrderSwitchedToCashOnDelivery::dispatch($this->order);

        $this->assertSame(['buyer@example.test'], array_map(fn ($job) => $job->recipient, $this->mailsOf(PlaceOrder::class)));
    }

    public function test_a_rejected_refund_pushes_and_emails_the_customer(): void
    {
        $this->order->order_status = 'refund_request_canceled';
        Queue::fake();

        OrderRefundRequestReviewed::dispatch($this->order, false);

        $pushes = $this->devicePushesTo('a-customer-token');

        $this->assertCount(1, $pushes);
        $this->assertSame(NotificationMessages::orderRefundRejected($this->order)['title'], data_get($pushes[0]->payload, 'message.data.title'));
        $this->assertSame('buyer@example.test', $this->mailsOf(RefundRejected::class)[0]->recipient);
    }

    public function test_a_customer_without_a_language_key_still_gets_the_status_push(): void
    {
        $this->order->order_status = 'confirmed';
        $this->order->customer->forceFill(['current_language_key' => null])->save();
        $this->order->customer->refresh();
        Queue::fake();

        OrderStatusChanged::dispatch($this->order);

        $this->assertCount(1, $this->devicePushesTo('a-customer-token'));
    }

    public function test_an_admin_status_change_routes_one_store_scoped_notification_to_the_vendor(): void
    {
        $this->enableStoreOrderNotifications();
        $vendor = $this->order->store->vendor;
        $vendor->forceFill(['firebase_token' => 'admin-status-vendor-token'])->save();
        $this->order->forceFill(['order_status' => 'processing']);
        Queue::fake();

        OrderStatusChanged::dispatch($this->order, OrderStatusChanged::ACTOR_ADMIN);

        $jobs = Queue::pushed(RouteNotification::class)
            ->filter(fn (RouteNotification $job) => $job->channel === ReverbChannels::vendor($vendor->id))
            ->values();

        $this->assertCount(1, $jobs, 'One routed job prevents duplicate vendor banners.');
        $this->assertSame('admin-status-vendor-token', $jobs[0]->token);
        $this->assertSame('order_status', $jobs[0]->data['type']);
        $this->assertSame('processing', $jobs[0]->data['order_status']);
        $this->assertSame('admin', $jobs[0]->data['changed_by']);
        $this->assertSame($this->order->store_id, (int) $jobs[0]->data['store_id']);
        $this->assertSame("store_panel_{$this->order->store_id}_message", $jobs[0]->webTopic);

        $feed = UserNotification::where('vendor_id', $vendor->id)
            ->where('store_id', $this->order->store_id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('processing', data_get($feed->data, 'order_status'));
    }

    public function test_an_admin_picked_up_change_does_not_duplicate_the_existing_vendor_alert(): void
    {
        $this->enableStoreOrderNotifications();
        $vendor = $this->order->store->vendor;
        $vendor->forceFill(['firebase_token' => 'admin-picked-up-vendor-token'])->save();
        $this->order->forceFill(['order_status' => 'picked_up']);
        Queue::fake();

        OrderStatusChanged::dispatch($this->order, OrderStatusChanged::ACTOR_ADMIN);

        $this->assertCount(1, Queue::pushed(RouteNotification::class)
            ->filter(fn (RouteNotification $job) => $job->channel === ReverbChannels::vendor($vendor->id)));
    }

    public function test_reassigning_a_delivery_man_notifies_both_delivery_men(): void
    {
        $newDeliveryMan = DeliveryMan::whereKeyNot($this->order->delivery_man_id)->first();

        if (! $newDeliveryMan) {
            $this->markTestSkipped('dataset has only one delivery man');
        }

        NotificationSetting::where('type', 'deliveryman')->where('key', 'deliveryman_order_assign_unassign')->update(['push_notification_status' => 'active']);
        NotificationGate::flush();
        $previous = $this->order->delivery_man->forceFill(['fcm_token' => 'old-dm-token']);
        $newDeliveryMan->forceFill(['fcm_token' => 'new-dm-token']);
        Queue::fake();

        DeliveryManAssignedToOrder::dispatch($this->order, $newDeliveryMan, $previous);

        $this->assertSame('unassign', data_get($this->devicePushesTo('old-dm-token')[0]->payload, 'message.data.type'));
        $this->assertSame((string) $this->order->id, (string) data_get($this->devicePushesTo('new-dm-token')[0]->payload, 'message.data.order_id'));
    }

    public function test_a_guest_delivery_otp_pushes_the_guest_and_writes_no_feed_row(): void
    {
        $guestOrder = $this->guestOrder();
        $guestOrder->setRelation('guest', (new Guest)->forceFill(['fcm_token' => 'a-guest-token']));
        Queue::fake();
        $rows = UserNotification::where('user_id', $guestOrder->user_id)->count();

        OrderDeliveryOtpRequested::dispatch($guestOrder);

        $this->assertCount(1, $this->devicePushesTo('a-guest-token'));
        $this->assertSame($rows, UserNotification::where('user_id', $guestOrder->user_id)->count());
    }

    private function guestOrder(): Order
    {
        $guestOrder = Order::where('is_guest', 1)->whereNotNull('delivery_address')->first();

        if (! $guestOrder) {
            $this->markTestSkipped('dataset has no guest order');
        }

        $address = json_decode($guestOrder->delivery_address, true);
        $address['contact_person_email'] = 'guest@example.test';
        $address['contact_person_name'] = 'Guest Contact';

        return $guestOrder->forceFill(['delivery_address' => json_encode($address)]);
    }

    private function enableNotifications(): void
    {
        NotificationSetting::where('type', 'customer')
            ->whereIn('key', self::CUSTOMER_SETTINGS)
            ->update(['push_notification_status' => 'active', 'mail_status' => 'active']);
        NotificationGate::flush();

        foreach (self::MAIL_TEMPLATES as $template) {
            BusinessSetting::updateOrCreate(['key' => $template], ['value' => '1']);
        }

        BusinessSetting::updateOrCreate(['key' => 'order_delivery_verification'], ['value' => '1']);
        config()->set('mail.status', 1);
    }

    private function enableStoreOrderNotifications(): void
    {
        NotificationSetting::where('type', 'store')
            ->where('key', 'store_order_notification')
            ->update(['push_notification_status' => 'active']);
        StoreNotificationSetting::updateOrCreate(
            ['store_id' => $this->order->store_id, 'key' => 'store_order_notification'],
            ['push_notification_status' => 'active', 'mail_status' => 'inactive', 'sms_status' => 'inactive'],
        );
        NotificationGate::flush();
    }
}
