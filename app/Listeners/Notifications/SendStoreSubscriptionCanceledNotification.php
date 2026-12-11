<?php

namespace App\Listeners\Notifications;

use App\Events\Store\StoreSubscriptionCanceled;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\SubscriptionCancel;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use Modules\Rental\Emails\ProviderSubscriptionCancel;
use Modules\Service\Emails\ProviderSubscriptionCancel as ServiceProviderSubscriptionCancel;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendStoreSubscriptionCanceledNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(StoreSubscriptionCanceled $event): void
    {
        $store = $event->store->loadMissing(['vendor', 'module', 'translations']);
        $moduleType = $store->module?->module_type;

        [$pushGate, $mailGate, $audience, $settingKey, $mailTemplate, $mailable] = match (true) {
            $moduleType === 'rental' && addon_published_status('Rental') => ['allowsForRental', 'canSendRentalMail', 'provider', 'provider_subscription_cancel', 'rental_subscription_cancel_mail_status_provider', ProviderSubscriptionCancel::class],
            $moduleType === 'service' && addon_published_status('Service') => ['allowsForService', 'canSendServiceMail', 'provider', 'service_provider_subscription_cancel', 'service_subscription_cancel_mail_status_provider', ServiceProviderSubscriptionCancel::class],
            default => ['allows', 'canSendMail', 'store', 'store_subscription_cancel', 'subscription_cancel_mail_status_store', SubscriptionCancel::class],
        };

        if (NotificationGate::{$pushGate}($audience, $settingKey, 'push_notification_status', storeId: $store->id) && NotificationRouter::canReachVendor($store->vendor?->firebase_token, $store->vendor_id)) {
            $data = NotificationMessages::subscriptionCanceled();

            $data = VendorAudience::tag($data, $store);

            NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
            $this->userNotifications->recordForVendor($store->vendor_id, $data);
        }

        if (NotificationGate::{$mailGate}($mailTemplate, $audience, $settingKey, storeId: $store->id)) {
            SendMailNotification::to($store->getRawOriginal('email'), new $mailable($store->name));
        }
    }
}
