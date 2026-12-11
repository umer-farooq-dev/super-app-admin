<?php

namespace App\Listeners\Notifications;

use App\Events\Store\StoreRegistered;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\StoreRegistration;
use App\Mail\VendorSelfRegistration;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationGate;
use Modules\Rental\Emails\ProviderRegistration;
use Modules\Rental\Emails\ProviderSelfRegistration;
use Modules\Service\Emails\ProviderRegistration as ServiceProviderRegistration;
use Modules\Service\Emails\ProviderSelfRegistration as ServiceProviderSelfRegistration;

class SendStoreRegistrationNotification
{
    public function __construct(private readonly AdminService $admins) {}

    public function handle(StoreRegistered $event): void
    {
        $emails = $this->emailsFor($event->module?->module_type);

        if ($emails === null) {
            return;
        }

        $vendorName = $event->vendor->f_name.' '.$event->vendor->l_name;
        $recipients = [
            'vendor' => $event->vendor->getRawOriginal('email'),
            'admin' => $this->admins->findSuperAdminEmail(),
        ];

        foreach ($recipients as $recipient => $email) {
            [$mailTemplate, $audience, $settingKey, $mailable] = $emails[$recipient];

            if (NotificationGate::{$emails['gate']}($mailTemplate, $audience, $settingKey)) {
                SendMailNotification::to($email, new $mailable('pending', $vendorName));
            }
        }
    }

    private function emailsFor(?string $moduleType): ?array
    {
        return match (true) {
            $moduleType != 'rental' && $moduleType != 'service' => [
                'gate' => 'canSendMail',
                'vendor' => ['registration_mail_status_store', 'store', 'store_registration', VendorSelfRegistration::class],
                'admin' => ['store_registration_mail_status_admin', 'admin', 'store_self_registration', StoreRegistration::class],
            ],
            $moduleType == 'rental' && addon_published_status('Rental') => [
                'gate' => 'canSendRentalMail',
                'vendor' => ['rental_registration_mail_status_provider', 'provider', 'provider_registration', ProviderSelfRegistration::class],
                'admin' => ['rental_provider_registration_mail_status_admin', 'admin', 'provider_self_registration', ProviderRegistration::class],
            ],
            $moduleType == 'service' && addon_published_status('Service') => [
                'gate' => 'canSendServiceMail',
                'vendor' => ['service_registration_mail_status_provider', 'provider', 'service_provider_registration', ServiceProviderSelfRegistration::class],
                'admin' => ['service_provider_registration_mail_status_admin', 'admin', 'service_provider_self_registration', ServiceProviderRegistration::class],
            ],
            default => null,
        };
    }
}
