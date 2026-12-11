<?php

namespace Tests\Feature;

use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Models\BusinessSetting;
use App\Models\Guest;
use App\Models\NotificationSetting;
use App\Models\StoreNotificationSetting;
use App\Models\UserNotification;
use App\Support\Notification\NotificationLinks;
use App\Support\Notification\VendorAudience;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Modules\Rental\Emails\TripBooking;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Events\TripBooked;
use Modules\Rental\Events\TripPaymentStatusChanged;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Listeners\SendTripBookedNotification;
use Modules\Rental\Listeners\SendTripDepositClaimableNotification;
use Modules\Rental\Listeners\SendTripPaymentNotification;
use Modules\Rental\Listeners\SendTripStatusNotification;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\TripNotificationMessages;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class RentalNotificationEventTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private ?Trips $trip = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('Rental addon is not published');
        }

        config()->set('queue.default', 'database');
        $this->trip = Trips::with(['provider.vendor', 'customer'])
            ->whereHas('provider.vendor')
            ->whereHas('customer')
            ->where('is_guest', 0)
            ->first();

        if (! $this->trip) {
            $this->markTestSkipped('dataset has no trip with a provider and a customer');
        }

        $this->trip->provider->vendor->forceFill(['firebase_token' => 'a-provider-token']);
        $this->trip->customer->forceFill(['cm_firebase_token' => 'a-customer-token', 'email' => 'rider@example.test'])->syncOriginal();
        $this->enableNotifications();
    }

    public function test_each_trip_event_has_its_listeners(): void
    {
        $listeners = Event::getRawListeners();

        $this->assertSame([SendTripBookedNotification::class, SendTripStatusNotification::class], $listeners[TripBooked::class]);
        $this->assertSame([SendTripStatusNotification::class, SendTripDepositClaimableNotification::class], $listeners[TripStatusChanged::class]);
        $this->assertSame([SendTripPaymentNotification::class, SendTripDepositClaimableNotification::class], $listeners[TripPaymentStatusChanged::class]);
    }

    public function test_a_booked_trip_pushes_the_provider_once(): void
    {
        // Routed (NotificationRouter::toVendor), tagged with the provider's store.
        $expected = $this->routedPayloadFor('a-provider-token', VendorAudience::tag(TripNotificationMessages::forTrip(
            $this->trip,
            translate('Trip Notification'),
            translate('messages.You have a new trip booking'),
            type: 'new_order',
        ), $this->trip->provider));
        $vendorRows = UserNotification::where('vendor_id', $this->trip->provider->vendor_id)->count();
        Queue::fake();

        TripBooked::dispatch($this->trip);

        $providerPushes = $this->devicePushesTo('a-provider-token');

        $this->assertCount(1, $providerPushes);
        $this->assertSame($expected, $providerPushes[0]->payload);
        $this->assertSame($vendorRows + 1, UserNotification::where('vendor_id', $this->trip->provider->vendor_id)->count());
        $this->assertSame(['admin_message', "store_panel_{$this->trip->provider_id}_message"], $this->pushedTopics());
        $this->assertCount(1, $this->devicePushesTo('a-customer-token'));
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof TripBooking
            && $job->recipient === 'rider@example.test');
    }

    public function test_the_provider_topic_links_to_the_real_trip_list(): void
    {
        Queue::fake();

        TripBooked::dispatch($this->trip);

        $providerTopic = $this->firebasePushes()
            ->first(fn (object $push) => data_get($push->payload, 'message.topic') === "store_panel_{$this->trip->provider_id}_message");

        $this->assertStringContainsString(json_encode(NotificationLinks::vendorTrips()), json_encode($providerTopic->payload));
        $this->assertStringNotContainsString('trip/list/all', NotificationLinks::vendorTrips());
    }

    public function test_a_trip_status_change_pushes_the_customer_and_saves_a_trip_row(): void
    {
        $this->trip->trip_status = 'confirmed';
        Queue::fake();
        $rows = UserNotification::where('user_id', $this->trip->user_id)->where('order_type', 'trip')->count();

        TripStatusChanged::dispatch($this->trip);

        $pushes = $this->devicePushesTo('a-customer-token');

        $this->assertCount(1, $pushes);
        $this->assertSame('trip_status', data_get($pushes[0]->payload, 'message.data.type'));
        $this->assertSame((string) $this->trip->id, (string) data_get($pushes[0]->payload, 'message.data.order_id'));
        $this->assertSame($rows + 1, UserNotification::where('user_id', $this->trip->user_id)->where('order_type', 'trip')->count());
    }

    public function test_a_guest_trip_payment_pushes_the_guest_and_saves_no_row(): void
    {
        $this->trip->is_guest = 1;
        $this->trip->payment_status = 'paid';
        $this->trip->setRelation('guest', (new Guest)->forceFill(['fcm_token' => 'a-guest-token']));
        $expected = $this->routedPayloadFor('a-guest-token', TripNotificationMessages::forTripPayment($this->trip, translate('Your transaction has been completed')));
        $rows = UserNotification::where('user_id', $this->trip->user_id)->count();
        Queue::fake();

        TripPaymentStatusChanged::dispatch($this->trip);

        $pushes = $this->devicePushesTo('a-guest-token');

        $this->assertCount(1, $pushes);
        $this->assertSame($expected, $pushes[0]->payload);
        $this->assertSame($rows, UserNotification::where('user_id', $this->trip->user_id)->count());
    }

    public function test_placing_a_trip_dispatches_its_event(): void
    {
        Event::fake([TripBooked::class]);

        app(TripService::class)->notifyTripPlaced($this->trip);

        Event::assertDispatched(TripBooked::class, fn (TripBooked $event) => $event->trip->id === $this->trip->id);
    }

    private function enableNotifications(): void
    {
        foreach ([['customer', 'customer_trip_notification'], ['provider', 'provider_trip_notification']] as [$type, $key]) {
            NotificationSetting::where('type', $type)->where('key', $key)->delete();
            NotificationSetting::create([
                'type' => $type,
                'key' => $key,
                'module_type' => 'rental',
                'title' => 'Rental notification test',
                'mail_status' => 'active',
                'push_notification_status' => 'active',
                'sms_status' => 'inactive',
            ]);
        }

        StoreNotificationSetting::updateOrCreate(
            ['store_id' => $this->trip->provider_id, 'key' => 'provider_trip_notification'],
            ['mail_status' => 'active', 'push_notification_status' => 'active', 'sms_status' => 'inactive'],
        );

        BusinessSetting::updateOrCreate(['key' => 'rental_place_order_mail_status_user'], ['value' => '1']);
        config()->set('mail.status', 1);
    }
}
