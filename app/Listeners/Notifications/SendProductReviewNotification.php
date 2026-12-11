<?php

namespace App\Listeners\Notifications;

use App\Events\Store\ProductRequestReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\VendorProductMail;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendProductReviewNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(ProductRequestReviewed $event): void
    {
        $store = $event->store;
        $settingKey = $event->approved ? 'store_product_approve' : 'store_product_reject';

        if (NotificationGate::allows('store', $settingKey, 'push_notification_status', storeId: $store->id) && NotificationRouter::canReachVendor($store->vendor?->firebase_token, $store->vendor_id)) {
            $data = $event->approved ? NotificationMessages::productApproved() : NotificationMessages::productRejected();

            $data = VendorAudience::tag($data, $store);

            NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data, context: ['occurrence' => $event->itemId]);
            $this->userNotifications->recordForVendor($store->vendor_id, $data, occurrence: $event->itemId);
        }

        $mailTemplate = $event->approved ? 'product_approve_mail_status_store' : 'product_deny_mail_status_store';

        if (NotificationGate::canSendMail($mailTemplate, 'store', $settingKey, storeId: $store->id)) {
            SendMailNotification::to(
                // The store's own email: this is the store's notification, not the vendor's.
                $store->getRawOriginal('email') ?: $store->vendor?->getRawOriginal('email'),
                new VendorProductMail($store->name, $event->approved ? 'approved' : 'denied'),
                context: ['occurrence' => $event->itemId],
            );
        }
    }
}
