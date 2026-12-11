<?php

namespace Modules\Rental\Listeners;

use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationLinks;
use Modules\Rental\Emails\TripBooking;
use Modules\Rental\Events\TripBooked;
use Modules\Rental\Support\TripNotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendTripBookedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(TripBooked $event): void
    {
        $trip = $event->trip;

        if (NotificationGate::canSendRentalMail('rental_place_order_mail_status_user', 'customer', 'customer_trip_notification')) {
            $email = $trip->is_guest ? ($trip->user_info['contact_person_email'] ?? null) : $trip->customer?->getRawOriginal('email');
            SendMailNotification::to($email, new TripBooking($trip->id));
        }

        $data = TripNotificationMessages::forTrip($trip, translate('Trip Notification'), translate('messages.You have a new trip booking'), type: 'new_order');

        SendPushNotification::toTopic($data, 'admin_message', 'order_request', webPushLink: url('/').'/admin/rental/trip');

        if (! NotificationGate::allowsForRental('provider', 'provider_trip_notification', 'push_notification_status', storeId: $trip->provider_id)) {
            return;
        }

        // The panel's web-push topic is routed rather than sent alongside: it is the
        // provider's Firebase address (the panel has no device token), so sending it
        // unconditionally gave an online provider the socket banner and the push both.
        //
        // It also moves out from behind canReachVendor(). That guard asks whether a
        // device token or a channel exists, and a topic is neither -- leaving it in
        // would have silenced the panel on an install with the socket switched off
        // and no token on the vendor. The record below keeps the guard it had.
        // Names the provider, which also brings in its employees (VendorAudience).
        $data = VendorAudience::tag($data, $trip->provider);
        NotificationRouter::toVendor(
            $trip->provider?->vendor?->firebase_token,
            $trip->provider?->vendor_id,
            $data,
            webTopic: "store_panel_{$trip->provider_id}_message",
            webTopicLink: NotificationLinks::vendorTrips(),
        );

        if (NotificationRouter::canReachVendor($trip->provider?->vendor?->firebase_token, $trip->provider?->vendor_id)) {
            $this->userNotifications->recordForVendor($trip->provider->vendor_id, $data, 'trip');
        }
    }
}
