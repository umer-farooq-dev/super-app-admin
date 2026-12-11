<?php

namespace App\Listeners\Notifications;

use App\Events\Store\StoreApplicationReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Mail\VendorSelfRegistration;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationLinks;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;
use Modules\Rental\Emails\ProviderSelfRegistration;
use Modules\Service\Emails\ProviderSelfRegistration as ServiceProviderSelfRegistration;

class SendStoreApplicationReviewNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(StoreApplicationReviewed $event): void
    {
        $settings = $this->settingsFor($event->store->module?->module_type, $event->approved);

        if ($settings === null) {
            return;
        }

        [$mailGate, $audience, $settingKey, $mailTemplate, $mailable] = $settings;

        // The vendor is usually logged in already (they added this store), in the panel or the app.
        // Not gated: these settings have no push switch. The panel topic is sent on its own, as
        // NotificationRouter only uses it when the app is offline.
        $vendor = $event->store->vendor;
        $data = VendorAudience::tag(NotificationMessages::storeApplicationReviewed($event->approved, (string) $event->store->name), $event->store);
        SendPushNotification::toTopic(
            data: $data,
            topic: "store_panel_{$event->store->id}_message",
            type: $data['type'],
            webPushLink: NotificationLinks::vendorPanel('business'),
        );

        if (NotificationRouter::canReachVendor($vendor?->firebase_token, $vendor?->id)) {
            NotificationRouter::toVendor($vendor->firebase_token, $vendor->id, $data);
        }
        $this->userNotifications->recordForVendor($vendor?->id, $data);

        if (! NotificationGate::{$mailGate}($mailTemplate, $audience, $settingKey)) {
            return;
        }

        SendMailNotification::to(
            $vendor?->getRawOriginal('email'),
            // The store being reviewed — a vendor may run several, so their name says nothing.
            // `store` picks the store templates rather than the vendor-registration pair, which
            // this event shared until QA Vendor-20. The module mailables take two arguments, so
            // only the core one is told.
            $mailable === VendorSelfRegistration::class
                ? new $mailable($event->approved ? 'approved' : 'denied', $event->store->name, 'store')
                : new $mailable($event->approved ? 'approved' : 'denied', $event->store->name),
        );
    }

    private function settingsFor(?string $moduleType, bool $approved): ?array
    {
        return match (true) {
            ! in_array($moduleType, ['rental', 'service'], true) => [
                'canSendMail', 'store',
                $approved ? 'store_registration_approval' : 'store_registration_deny',
                $approved ? 'approve_mail_status_store' : 'deny_mail_status_store',
                VendorSelfRegistration::class,
            ],
            $moduleType === 'rental' && addon_published_status('Rental') => [
                'canSendRentalMail', 'provider',
                $approved ? 'provider_registration_approval' : 'provider_registration_deny',
                $approved ? 'rental_approve_mail_status_provider' : 'rental_deny_mail_status_provider',
                ProviderSelfRegistration::class,
            ],
            $moduleType === 'service' && addon_published_status('Service') => [
                'canSendServiceMail', 'provider',
                $approved ? 'service_provider_registration_approval' : 'service_provider_registration_deny',
                $approved ? 'service_approve_mail_status_provider' : 'service_deny_mail_status_provider',
                ServiceProviderSelfRegistration::class,
            ],
            default => null,
        };
    }
}
