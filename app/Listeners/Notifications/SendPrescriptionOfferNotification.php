<?php

namespace App\Listeners\Notifications;

use App\Events\Prescription\PrescriptionOfferSubmitted;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendPrescriptionOfferNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(PrescriptionOfferSubmitted $event): void
    {
        $offer = $event->offer->loadMissing(['prescriptionRequest.customer', 'store']);
        $customer = $offer->prescriptionRequest?->customer;

        if (! $customer || ! NotificationRouter::canReachCustomer($customer->cm_firebase_token, $customer->id)) {
            return;
        }

        if (! NotificationGate::allows('customer', 'customer_prescription_offer', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::prescriptionOfferReceived($offer->prescription_request_id, $offer->id, $offer->store?->name);

        NotificationRouter::toCustomer($customer->cm_firebase_token, $customer->id, $data, context: ['occurrence' => $offer->id]);
        $this->userNotifications->record($customer->id, $data);
    }
}
