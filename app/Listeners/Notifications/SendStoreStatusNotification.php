<?php

namespace App\Listeners\Notifications;

use App\Events\Store\StoreStatusChanged;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\VendorStatus;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use Modules\Rental\Emails\ProviderStatus;
use Modules\Service\Emails\ProviderStatus as ServiceProviderStatus;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendStoreStatusNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(StoreStatusChanged $event): void
    {
        $settings = $this->settingsFor($event->store->module?->module_type, $event->active);

        if ($settings === null) {
            return;
        }

        [$pushGate, $mailGate, $audience, $settingKey, $mailTemplate, $mailable] = $settings;
        $store = $event->store;
        $vendor = $store->vendor;

        if (NotificationRouter::canReachVendor($vendor?->firebase_token, $vendor?->id) && NotificationGate::{$pushGate}($audience, $settingKey, 'push_notification_status', storeId: $store->id)) {
            $data = $event->active ? NotificationMessages::storeAccountActivated() : NotificationMessages::accountSuspended();

            $data = VendorAudience::tag($data, $store);
            NotificationRouter::toVendor($vendor->firebase_token, $vendor->id, $data);
            $this->userNotifications->recordForVendor($vendor->id, $data);
        }

        if (NotificationGate::{$mailGate}($mailTemplate, $audience, $settingKey, storeId: $store->id)) {
            SendMailNotification::to(
                $vendor?->getRawOriginal('email'),
                // The store whose status changed, not the owner (the template fills store_name).
                new $mailable($event->active ? 'unsuspended' : 'suspended', $store->name),
            );
        }
    }

    private function settingsFor(?string $moduleType, bool $active): ?array
    {
        return match (true) {
            ! in_array($moduleType, ['rental', 'service'], true) => [
                'allows', 'canSendMail', 'store',
                $active ? 'store_account_unblock' : 'store_account_block',
                $active ? 'unsuspend_mail_status_store' : 'suspend_mail_status_store',
                VendorStatus::class,
            ],
            $moduleType === 'rental' && addon_published_status('Rental') => [
                'allowsForRental', 'canSendRentalMail', 'provider',
                $active ? 'provider_account_unblock' : 'provider_account_block',
                $active ? 'rental_unsuspend_mail_status_provider' : 'rental_suspend_mail_status_provider',
                ProviderStatus::class,
            ],
            $moduleType === 'service' && addon_published_status('Service') => [
                'allowsForService', 'canSendServiceMail', 'provider',
                $active ? 'service_provider_account_unblock' : 'service_provider_account_block',
                $active ? 'service_unsuspend_mail_status_provider' : 'service_suspend_mail_status_provider',
                ServiceProviderStatus::class,
            ],
            default => null,
        };
    }
}
