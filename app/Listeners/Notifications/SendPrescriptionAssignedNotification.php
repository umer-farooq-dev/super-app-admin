<?php

namespace App\Listeners\Notifications;

use App\Events\Prescription\PrescriptionRequestAssigned;
use App\Models\Store;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendPrescriptionAssignedNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(PrescriptionRequestAssigned $event): void
    {
        $prescriptionRequest = $event->prescriptionRequest;
        $store = Store::with('vendor')->find($prescriptionRequest->assigned_store_id);

        if (! $store?->vendor || ! NotificationGate::allows('store', 'store_prescription_request', 'push_notification_status', storeId: $store->id)) {
            return;
        }

        $data = VendorAudience::tag(NotificationMessages::prescriptionRequestAssigned($prescriptionRequest->id), $store);
        $panelLink = route('vendor.prescription-request.view', [$prescriptionRequest->id]);

        NotificationRouter::toVendor(
            $store->vendor->firebase_token,
            $store->vendor_id,
            $data,
            webPushLink: $panelLink,
            webTopic: "store_panel_{$store->id}_message",
            webTopicLink: $panelLink,
        );
        $this->userNotifications->recordForVendor($store->vendor_id, $data, occurrence: $prescriptionRequest->id);
    }
}
