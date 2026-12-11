<?php

namespace Tests\Feature;

use App\Jobs\Notification\SendPushNotification;
use App\Models\Guest;
use App\Models\NotificationSetting;
use App\Models\StoreNotificationSetting;
use App\Models\UserNotification;
use App\Support\Notification\NotificationLinks;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Modules\Service\Entities\ServiceBooking;
use Modules\Service\Entities\Serviceman;
use Modules\Service\Entities\CustomServiceBiddingOffer;
use Modules\Service\Entities\CustomServiceRequest;
use Modules\Service\Events\BookingCanceled;
use Modules\Service\Events\BookingCanceledByCustomer;
use Modules\Service\Events\BookingCanceledByServiceman;
use Modules\Service\Events\BookingCompletionOtpRequested;
use Modules\Service\Events\BookingEdited;
use Modules\Service\Events\BookingRescheduled;
use Modules\Service\Events\BookingRescheduledByCustomer;
use Modules\Service\Events\BookingServiceLocationUpdated;
use Modules\Service\Events\CustomServiceBidSelected;
use Modules\Service\Events\CustomServiceBidSubmitted;
use Modules\Service\Events\CustomServiceBidWithdrawn;
use Modules\Service\Events\CustomServiceRequestPosted;
use Modules\Service\Events\CustomServiceRequestRemoved;
use Modules\Service\Events\BookingOfflinePaymentReviewed;
use Modules\Service\Events\BookingPaidOnline;
use Modules\Service\Events\BookingPlaced;
use Modules\Service\Events\BookingPlacedWithOfflinePayment;
use Modules\Service\Events\BookingServicemenChanged;
use Modules\Service\Listeners\SendBookingServicemenNotification;
use Modules\Service\Listeners\SendBookingStatusNotification;
use Modules\Service\Listeners\SendNewBookingToAdminNotification;
use Modules\Service\Listeners\SendNewBookingToProviderNotification;
use Modules\Service\Support\BookingNotificationMessages;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;
use Modules\Service\Events\BookingStatusChangedByServiceman;
use App\Support\Notification\NotificationGate;

class ServiceNotificationEventTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private ?ServiceBooking $booking = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Service')) {
            $this->markTestSkipped('Service addon is not published');
        }

        config()->set('queue.default', 'database');
        $this->booking = ServiceBooking::with(['provider.vendor', 'customer'])
            ->whereHas('provider.vendor')
            ->whereHas('customer')
            ->where('is_guest', 0)
            ->first();

        if (! $this->booking) {
            $this->markTestSkipped('dataset has no booking with a provider and a customer');
        }

        $this->booking->booking_status = 'pending';
        $this->booking->provider->vendor->forceFill(['firebase_token' => 'a-provider-token']);
        $this->booking->customer->forceFill(['cm_firebase_token' => 'a-customer-token']);
        $this->enableNotifications();
    }

    public function test_a_placed_booking_has_one_listener_per_recipient(): void
    {
        $listeners = Event::getRawListeners();

        $this->assertSame(
            [SendNewBookingToAdminNotification::class, SendNewBookingToProviderNotification::class, SendBookingStatusNotification::class],
            $listeners[BookingPlaced::class],
        );
        $this->assertSame([SendNewBookingToAdminNotification::class, SendBookingStatusNotification::class], $listeners[BookingPlacedWithOfflinePayment::class]);
        $this->assertSame([SendBookingStatusNotification::class, SendBookingServicemenNotification::class], $listeners[BookingCanceled::class]);
    }

    public function test_a_placed_booking_notifies_admin_provider_and_customer(): void
    {
        $expected = $this->devicePayloadFor('a-provider-token', BookingNotificationMessages::forBooking(
            $this->booking,
            translate('Booking Notification'),
            translate('messages.You have a new service booking'),
            'new_order',
        ));
        Queue::fake();

        BookingPlaced::dispatch($this->booking);

        $this->assertSame(['admin_message', "store_panel_{$this->booking->provider_id}_message"], $this->pushedTopics());
        // The provider's push carries the multi-store context now; `devicePayloadFor()` builds the
        // expected side without a store, so both are compared without it. The context itself is
        // pinned by FcmPayloadContractTest.
        $this->assertSame(
            $this->withoutStoreContext($expected),
            $this->withoutStoreContext($this->devicePushesTo('a-provider-token')[0]->payload),
        );
        $this->assertCount(1, $this->devicePushesTo('a-customer-token'));
    }

    public function test_the_provider_topic_links_to_the_service_booking_list(): void
    {
        Queue::fake();

        BookingPlaced::dispatch($this->booking);

        $providerTopic = $this->firebasePushes()
            ->first(fn (object $push) => data_get($push->payload, 'message.topic') === "store_panel_{$this->booking->provider_id}_message");

        $this->assertStringContainsString(json_encode(NotificationLinks::vendorServiceBookings()), json_encode($providerTopic->payload));
    }

    public function test_an_offline_payment_booking_waits_before_notifying_the_provider(): void
    {
        Queue::fake();

        BookingPlacedWithOfflinePayment::dispatch($this->booking);

        $this->assertSame(['admin_message'], $this->pushedTopics());
        $this->assertCount(0, $this->devicePushesTo('a-provider-token'));
        $this->assertCount(1, $this->devicePushesTo('a-customer-token'));
    }

    public function test_an_online_paid_booking_sends_the_same_new_booking_notification(): void
    {
        $this->assertSame(
            [SendNewBookingToAdminNotification::class, SendNewBookingToProviderNotification::class],
            Event::getRawListeners()[BookingPaidOnline::class],
        );

        Queue::fake();

        BookingPaidOnline::dispatch($this->booking);

        $this->assertSame(['admin_message', "store_panel_{$this->booking->provider_id}_message"], $this->pushedTopics());
        $this->assertSame(translate('Booking Notification'), data_get($this->devicePushesTo('a-provider-token')[0]->payload, 'message.data.title'));
        $this->assertCount(0, $this->devicePushesTo('a-customer-token'));
    }

    public function test_an_offline_payment_review_on_a_guest_booking_pushes_the_guest_only(): void
    {
        $this->booking->is_guest = 1;
        $this->booking->setRelation('guest', (new Guest)->forceFill(['fcm_token' => 'a-guest-token']));
        Queue::fake();
        $rows = UserNotification::where('user_id', $this->booking->user_id)->count();

        BookingOfflinePaymentReviewed::dispatch(booking: $this->booking, verified: false, note: 'Transfer not found');

        $pushes = $this->devicePushesTo('a-guest-token');

        $this->assertCount(1, $pushes);
        $this->assertSame('Transfer not found', data_get($pushes[0]->payload, 'message.data.body'));
        $this->assertCount(0, $this->devicePushesTo('a-customer-token'));
        $this->assertSame($rows, UserNotification::where('user_id', $this->booking->user_id)->count());
    }

    public function test_a_serviceman_status_update_keeps_the_legacy_payload_and_feed_row(): void
    {
        NotificationSetting::where('type', 'customer')->where('key', 'service_customer_booking_notification')->update(['push_notification_status' => 'inactive']);
        NotificationGate::flush();
        $this->booking->booking_status = 'ongoing';
        Queue::fake();
        $rows = UserNotification::where('user_id', $this->booking->user_id)->count();

        BookingStatusChangedByServiceman::dispatch($this->booking);

        $pushes = $this->devicePushesTo('a-customer-token');

        $this->assertCount(1, $pushes);
        $this->assertSame('service_booking', data_get($pushes[0]->payload, 'message.data.type'));
        $this->assertSame((string) $this->booking->id, (string) data_get($pushes[0]->payload, 'message.data.order_id'));
        $this->assertSame($rows + 1, UserNotification::where('user_id', $this->booking->user_id)->count());
    }

    public function test_assigning_servicemen_saves_their_feed_rows(): void
    {
        $serviceman = Serviceman::query()->first();

        if (! $serviceman) {
            $this->markTestSkipped('dataset has no serviceman');
        }

        $serviceman->forceFill(['fcm_token' => 'a-serviceman-token'])->save();
        Queue::fake();
        $rows = UserNotification::where('serviceman_id', $serviceman->id)->count();

        BookingServicemenChanged::dispatch(booking: $this->booking, assignedServicemanIds: [$serviceman->id], unassignedServicemanIds: []);

        $bulkPushes = Queue::pushed(SendPushNotification::class)
            ->filter(fn (SendPushNotification $job) => $job->tokens === ['a-serviceman-token'])
            ->values();

        $this->assertCount(1, $bulkPushes);
        $this->assertSame(translate('messages.New booking assigned'), data_get($bulkPushes[0]->payload, 'message.data.title'));
        $this->assertSame($rows + 1, UserNotification::where('serviceman_id', $serviceman->id)->count());
        $this->assertSame('serviceman_assigned', data_get($this->devicePushesTo('a-customer-token')[0]->payload, 'message.data.type'));
    }

    public function test_a_customer_cancelation_pushes_the_provider(): void
    {
        Queue::fake();

        BookingCanceledByCustomer::dispatch($this->booking);

        $this->assertCount(1, $this->devicePushesTo('a-provider-token'));
    }

    public function test_a_serviceman_cancelation_pushes_the_customer(): void
    {
        Queue::fake();

        BookingCanceledByServiceman::dispatch($this->booking);

        $this->assertCount(1, $this->devicePushesTo('a-customer-token'));
    }

    public function test_the_completion_otp_reaches_the_customer(): void
    {
        $this->booking->otp = '135790';
        Queue::fake();

        BookingCompletionOtpRequested::dispatch($this->booking);

        $pushes = $this->devicePushesTo('a-customer-token');

        $this->assertCount(1, $pushes);
        $this->assertSame('otp', data_get($pushes[0]->payload, 'message.data.type'));
        $this->assertStringContainsString('135790', data_get($pushes[0]->payload, 'message.data.body'));
    }

    public function test_every_booking_update_pushes_the_customer_with_its_own_type(): void
    {
        $moments = [
            [new BookingRescheduled($this->booking), 'booking_reschedule'],
            [new BookingServiceLocationUpdated($this->booking), 'booking_location'],
            [new BookingEdited($this->booking, 'added'), 'booking_edit'],
        ];

        foreach ($moments as [$event, $type]) {
            Queue::fake();

            event($event);

            $pushes = $this->devicePushesTo('a-customer-token');

            $this->assertCount(1, $pushes, $type);
            $this->assertSame($type, data_get($pushes[0]->payload, 'message.data.type'), $type);
        }
    }

    public function test_a_canceled_booking_tells_the_assigned_servicemen(): void
    {
        $this->assertServicemenPushed(new BookingCanceled($this->withServiceman()));
    }

    public function test_a_customer_reschedule_tells_the_assigned_servicemen(): void
    {
        $this->assertServicemenPushed(new BookingRescheduledByCustomer($this->withServiceman()));
    }

    public function test_a_posted_custom_request_reaches_the_requesting_customer(): void
    {
        $request = $this->customRequest();
        Queue::fake();

        CustomServiceRequestPosted::dispatch($request);

        $this->assertCount(1, $this->devicePushesTo('a-customer-token'));
    }

    /**
     * With Firebase set up, the provider panel stops polling and waits for a `custom_service_request`
     * push on its store topic (layouts/vendor/app.blade.php -> serviceCsrPoll). The listener only
     * pushed the vendor apps, so the panel's new-request popup never fired.
     */
    public function test_a_posted_custom_request_reaches_each_eligible_providers_panel_topic(): void
    {
        $service = \Modules\Service\Entities\Service::query()->where('status', 1)->where('is_approved', 1)
            ->whereNotNull('category_id')->whereHas('store', fn ($s) => $s->where('status', 1))->first()
            ?? $this->markTestSkipped('dataset has no active, approved service');

        $request = $this->customRequest()->forceFill(['module_id' => $service->module_id, 'category_id' => $service->category_id]);
        $vendorId = \App\Models\Store::withoutGlobalScopes()->whereKey($service->store_id)->value('vendor_id');
        \App\Models\Vendor::whereKey($vendorId)->update(['firebase_token' => 'an-eligible-provider-token']);
        Queue::fake();

        CustomServiceRequestPosted::dispatch($request);

        $panel = $this->firebasePushes()
            ->first(fn (object $push) => data_get($push->payload, 'message.topic') === "store_panel_{$service->store_id}_message");

        $this->assertNotNull($panel, 'the provider panel topic is pushed');
        $this->assertSame('custom_service_request', data_get($panel->payload, 'message.data.type'));
        $this->assertSame((string) $service->store_id, data_get($panel->payload, 'message.data.store_id'));

        // The provider app gets it per store too, and it is saved in the app's notification list.
        $app = collect($this->devicePushesTo('an-eligible-provider-token'))
            ->first(fn (object $push) => (string) data_get($push->payload, 'message.data.store_id') === (string) $service->store_id);
        $this->assertNotNull($app, 'the provider app is pushed, tagged with the store');
        $this->assertSame('custom_service_request', data_get($app->payload, 'message.data.type'));
        $this->assertTrue(UserNotification::where('vendor_id', $vendorId)->where('store_id', $service->store_id)
            ->where('data', 'like', '%"type":"custom_service_request"%')->exists(), 'feed row');
    }

    public function test_every_custom_request_update_pushes_the_requesting_customer(): void
    {
        $request = $this->customRequest();
        $offer = (new CustomServiceBiddingOffer)->forceFill([
            'id' => 801,
            'custom_service_request_id' => $request->id,
            'provider_id' => $this->booking->provider_id,
        ]);
        $offer->setRelation('request', $request);

        $moments = [
            [new CustomServiceBidSubmitted($offer), 'custom_service_bid'],
            [new CustomServiceBidWithdrawn($request), 'custom_service_bid_withdrawn'],
            [new CustomServiceRequestRemoved($request), 'custom_service_request_removed'],
        ];

        foreach ($moments as [$event, $type]) {
            Queue::fake();

            event($event);

            $pushes = $this->devicePushesTo('a-customer-token');

            $this->assertCount(1, $pushes, $type);
            $this->assertSame($type, data_get($pushes[0]->payload, 'message.data.type'), $type);
        }
    }

    public function test_a_selected_bid_reaches_the_winning_provider_and_the_panel_topic(): void
    {
        $request = $this->customRequest();
        $offer = (new CustomServiceBiddingOffer)->forceFill([
            'id' => 802,
            'custom_service_request_id' => $request->id,
            'provider_id' => $this->booking->provider_id,
        ]);
        $offer->setRelation('request', $request);
        $offer->setRelation('provider', $this->booking->provider);
        Queue::fake();

        CustomServiceBidSelected::dispatch($offer, collect());

        $this->assertContains("store_panel_{$this->booking->provider_id}_message", $this->pushedTopics());

        // One push to the app (it used to get a second, type new_order, that it took for a booking).
        $pushes = $this->devicePushesTo('a-provider-token');
        $this->assertCount(1, $pushes);
        $this->assertSame('custom_service_bid_selected', data_get($pushes[0]->payload, 'message.data.type'));

        // The panel's popup still gets its new_order + bid_approved message, on the topic only.
        $panel = $this->firebasePushes()->first(fn (object $push) => data_get($push->payload, 'message.topic') === "store_panel_{$this->booking->provider_id}_message");
        $this->assertSame('new_order', data_get($panel->payload, 'message.data.type'));
        $this->assertSame('bid_approved', data_get($panel->payload, 'message.data.order_type'));
    }

    private function customRequest(): CustomServiceRequest
    {
        $this->booking->customer->forceFill(['cm_firebase_token' => 'a-customer-token'])->save();

        $request = new CustomServiceRequest;
        $request->forceFill([
            'id' => 9001,
            'user_id' => $this->booking->user_id,
            'module_id' => $this->booking->module_id,
            'description' => 'Need a plumber',
        ]);

        return $request;
    }

    private function withServiceman(): ServiceBooking
    {
        $this->booking->setRelation('servicemen', collect([
            (new Serviceman)->forceFill(['id' => 901, 'fcm_token' => 'a-serviceman-token']),
        ]));

        return $this->booking;
    }

    private function assertServicemenPushed(object $event): void
    {
        Queue::fake();

        event($event);

        $bulkPushes = Queue::pushed(SendPushNotification::class)
            ->filter(fn (SendPushNotification $job) => $job->tokens === ['a-serviceman-token'])
            ->values();

        $this->assertCount(1, $bulkPushes, $event::class);
    }

    private function enableNotifications(): void
    {
        foreach ([['customer', 'service_customer_booking_notification'], ['provider', 'service_provider_booking_notification']] as [$type, $key]) {
            NotificationSetting::where('type', $type)->where('key', $key)->delete();
            NotificationSetting::create([
                'type' => $type,
                'key' => $key,
                'module_type' => 'service',
                'title' => 'Service notification test',
                'mail_status' => 'inactive',
                'push_notification_status' => 'active',
                'sms_status' => 'inactive',
            ]);
        }

        StoreNotificationSetting::updateOrCreate(
            ['store_id' => $this->booking->provider_id, 'key' => 'service_provider_booking_notification'],
            ['mail_status' => 'inactive', 'push_notification_status' => 'active', 'sms_status' => 'inactive'],
        );
    }
}
