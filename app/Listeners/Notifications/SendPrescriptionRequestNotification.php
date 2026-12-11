<?php

namespace App\Listeners\Notifications;

use App\Events\Prescription\PrescriptionRequestCreated;
use App\Services\Prescription\PrescriptionRequestService;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendPrescriptionRequestNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(PrescriptionRequestCreated $event): void
    {
        $prescriptionRequest = $event->prescriptionRequest;
        $stores = app(PrescriptionRequestService::class)->eligibleStores($prescriptionRequest)->with('vendor')->get();

        foreach ($stores as $store) {
            if (! NotificationGate::allows('store', 'store_prescription_request', 'push_notification_status', storeId: $store->id)
                || ! NotificationRouter::canReachVendor($store->vendor?->firebase_token, $store->vendor_id)) {
                continue;
            }

            $data = VendorAudience::tag(NotificationMessages::prescriptionRequestReceived($prescriptionRequest->id), $store);

            NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
            $this->userNotifications->recordForVendor($store->vendor_id, $data, occurrence: $prescriptionRequest->id);
        }
    }
}
