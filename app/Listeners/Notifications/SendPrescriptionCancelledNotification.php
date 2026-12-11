<?php

namespace App\Listeners\Notifications;

use App\Events\Prescription\PrescriptionRequestCancelled;
use App\Models\Store;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendPrescriptionCancelledNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(PrescriptionRequestCancelled $event): void
    {
        $prescriptionRequest = $event->prescriptionRequest;
        $offerIds = $prescriptionRequest->offers()->pluck('id', 'store_id');
        $storeIds = $offerIds->keys()->push($prescriptionRequest->assigned_store_id)->filter()->unique();
        $stores = Store::with('vendor')->whereIn('id', $storeIds)->get();

        foreach ($stores as $store) {
            if (! NotificationGate::allows('store', 'store_prescription_request', 'push_notification_status', storeId: $store->id)
                || ! NotificationRouter::canReachVendor($store->vendor?->firebase_token, $store->vendor_id)) {
                continue;
            }

            $data = VendorAudience::tag(NotificationMessages::prescriptionRequestCancelled($prescriptionRequest->id, $offerIds[$store->id] ?? null), $store);

            NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
            $this->userNotifications->recordForVendor($store->vendor_id, $data, occurrence: $prescriptionRequest->id);
        }
    }
}
