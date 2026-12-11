<?php

namespace Modules\Rental\Listeners;

use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationRouter;
use Modules\Rental\Events\TripPaymentStatusChanged;
use Modules\Rental\Support\TripNotificationMessages;

class SendTripPaymentNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(TripPaymentStatusChanged $event): void
    {
        $trip = $event->trip;
        $token = $trip->is_guest ? $trip->guest?->fcm_token : $trip->customer?->cm_firebase_token;

        if (! NotificationRouter::canReachCustomer($token, $trip->is_guest ? null : $trip->user_id)
            || ! NotificationGate::allowsForRental('customer', 'customer_trip_notification', 'push_notification_status')) {
            return;
        }

        $message = $trip->payment_status == 'paid' ? translate('Your transaction has been completed') : translate('Your payment has not been received yet');
        $data = TripNotificationMessages::forTripPayment($trip, $message);

        NotificationRouter::toCustomer($token, $trip->is_guest ? null : $trip->user_id, $data);

        if (! $trip->is_guest) {
            $this->userNotifications->record($trip->user_id, $data, 'trip');
        }
    }
}
