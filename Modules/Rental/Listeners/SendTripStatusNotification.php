<?php

namespace Modules\Rental\Listeners;

use App\Services\System\NotificationMessageService;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\NotificationText;
use Modules\Rental\Events\TripBooked;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Listeners\Concerns\NotifiesTripParties;
use Modules\Rental\Support\TripNotificationMessages;

class SendTripStatusNotification
{
    use NotifiesTripParties;

    private const STATUS_MESSAGE_KEYS = [
        'confirmed' => 'confirm',
        'completed' => 'complete',
        'canceled' => 'cancel',
    ];

    public function __construct(
        private readonly UserNotificationService $userNotifications,
        private readonly NotificationMessageService $notificationMessages,
    ) {}

    public function handle(TripBooked|TripStatusChanged $event): void
    {
        $trip = $event->trip;

        // The provider hears about changes it didn't make (customer cancel, admin status change).
        if ($event instanceof TripStatusChanged && in_array($event->changedBy, [TripStatusChanged::BY_CUSTOMER, TripStatusChanged::BY_ADMIN], true)) {
            $this->notifyProvider($trip, TripNotificationMessages::forProviderStatus($trip, $event->changedBy));
        }

        $token = $trip->is_guest ? $trip->guest?->fcm_token : $trip->customer?->cm_firebase_token;

        if (! NotificationRouter::canReachCustomer($token, $trip->is_guest ? null : $trip->user_id)
            || ! NotificationGate::allowsForRental('customer', 'customer_trip_notification', 'push_notification_status')) {
            return;
        }

        $message = $this->notificationMessages->forKey(
            key: 'trip_'.(self::STATUS_MESSAGE_KEYS[$trip->trip_status] ?? $trip->trip_status).'_message',
            moduleType: 'rental',
            locale: $trip->is_guest ? 'en' : ($trip->customer?->current_language_key ?? 'en'),
        );

        $customerName = $trip->is_guest ? $trip['user_info']['contact_person_name'] : "{$trip->customer?->f_name} {$trip->customer?->l_name}";
        $message = NotificationText::format(value: $message, store_name: $trip->provider?->name, order_id: $trip->id, user_name: $customerName);

        if (! $message) {
            return;
        }

        // Cancel / deny: the customer sees why.
        $message = TripNotificationMessages::withReason($trip, $message);

        $data = TripNotificationMessages::forTrip($trip, translate('Trip Notification'), $message, type: 'trip_status');

        NotificationRouter::toCustomer($token, $trip->is_guest ? null : $trip->user_id, $data);

        if (! $trip->is_guest) {
            $this->userNotifications->record($trip->user_id, $data, 'trip');
        }
    }
}
