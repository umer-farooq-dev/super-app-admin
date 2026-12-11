<?php

namespace App\Listeners\Notifications;

use App\Events\Store\SubscriptionPackageUpdated;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\SubscriptionPlanUpdate;
use App\Models\StoreSubscription;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use Modules\Rental\Emails\ProviderSubscriptionPlanUpdate;
use Modules\Service\Emails\ProviderSubscriptionPlanUpdate as ServiceProviderSubscriptionPlanUpdate;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendSubscriptionPlanUpdateNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(SubscriptionPackageUpdated $event): void
    {
        $subscribers = StoreSubscription::with(['store.vendor', 'store.module'])
            ->has('store')
            ->where(['package_id' => $event->package->id, 'status' => 1])
            ->get();

        foreach ($subscribers as $subscriber) {
            $this->notify($subscriber->store);
        }
    }

    private function notify(mixed $store): void
    {
        $moduleType = $store?->module?->module_type;

        [$pushGate, $mailGate, $audience, $settingKey, $mailTemplate, $mailable] = match (true) {
            $moduleType == 'rental' && addon_published_status('Rental') => ['allowsForRental', 'canSendRentalMail', 'provider', 'provider_subscription_plan_update', 'rental_subscription_plan_upadte_mail_status_provider', ProviderSubscriptionPlanUpdate::class],
            $moduleType == 'service' && addon_published_status('Service') => ['allowsForService', 'canSendServiceMail', 'provider', 'service_provider_subscription_plan_update', 'service_subscription_plan_upadte_mail_status_provider', ServiceProviderSubscriptionPlanUpdate::class],
            default => ['allows', 'canSendMail', 'store', 'store_subscription_plan_update', 'subscription_plan_upadte_mail_status_store', SubscriptionPlanUpdate::class],
        };

        if (NotificationGate::{$pushGate}($audience, $settingKey, 'push_notification_status', storeId: $store?->id) && NotificationRouter::canReachVendor($store?->vendor?->firebase_token, $store?->vendor_id)) {
            $data = NotificationMessages::subscriptionPlanUpdated();

            $data = VendorAudience::tag($data, $store);

            NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
            $this->userNotifications->recordForVendor($store->vendor_id, $data);
        }

        if (NotificationGate::{$mailGate}($mailTemplate, $audience, $settingKey, storeId: $store?->id)) {
            SendMailNotification::to($store?->getRawOriginal('email'), new $mailable($store?->name));
        }
    }
}
