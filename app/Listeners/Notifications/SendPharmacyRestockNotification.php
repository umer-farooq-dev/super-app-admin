<?php

namespace App\Listeners\Notifications;

use App\Events\Pharmacy\PharmacyItemRestocked;
use App\Models\PharmacyRestockRequest;
use App\Services\Item\PharmacyRestockRequestService;
use App\Services\System\BusinessSettingService;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendPharmacyRestockNotification
{
    public function __construct(
        private readonly PharmacyRestockRequestService $restockRequests,
        private readonly UserNotificationService $userNotifications,
        private readonly BusinessSettingService $businessSettings,
    ) {}

    public function handle(PharmacyItemRestocked $event): void
    {
        if (! $this->businessSettings->value('pharmacy_restock_notification_status', false)) {
            return;
        }

        $listing = $event->listing->loadMissing(['item', 'store']);
        $requests = $this->restockRequests->pendingFor($listing->store_id, $listing->item_id);

        if ($requests->isEmpty()) {
            return;
        }

        if (! NotificationGate::allows('customer', 'customer_pharmacy_restock', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::pharmacyItemRestocked($listing->item_id, $listing->store_id, $listing->item?->module_id, $listing->item?->name, $listing->store?->name);

        $notified = $requests->filter(function (PharmacyRestockRequest $request) use ($data, $listing) {
            $customer = $request->customer;

            if (! $customer || ! NotificationRouter::canReachCustomer($customer->cm_firebase_token, $customer->id)) {
                return false;
            }

            NotificationRouter::toCustomer($customer->cm_firebase_token, $customer->id, $data, context: ['occurrence' => $listing->id.'-'.$request->id]);
            $this->userNotifications->record($customer->id, $data);

            return true;
        });

        $this->restockRequests->deleteMany($notified->pluck('id')->all());
    }
}
