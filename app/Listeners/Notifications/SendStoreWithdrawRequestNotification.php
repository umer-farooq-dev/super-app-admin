<?php

namespace App\Listeners\Notifications;

use App\Events\Store\StoreWithdrawRequested;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\WithdrawRequestMail;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationGate;
use Modules\Rental\Emails\ProviderWithdrawRequestMail;
use Modules\Service\Emails\ProviderWithdrawRequestMail as ServiceProviderWithdrawRequestMail;

class SendStoreWithdrawRequestNotification
{
    public function __construct(private readonly AdminService $admins) {}

    public function handle(StoreWithdrawRequested $event): void
    {
        $event->withdrawRequest->loadMissing('vendor.stores.module');

        $moduleType = $event->withdrawRequest->vendor?->stores[0]?->module?->module_type;

        $settings = match (true) {
            $moduleType === 'rental' && addon_published_status('Rental') => ['canSendRentalMail', 'rental_withdraw_request_mail_status_admin', 'provider_withdraw_request', ProviderWithdrawRequestMail::class, 'pending'],
            $moduleType === 'service' && addon_published_status('Service') => ['canSendServiceMail', 'service_withdraw_request_mail_status_admin', 'service_provider_withdraw_request', ServiceProviderWithdrawRequestMail::class, 'pending'],
            ! in_array($moduleType, ['rental', 'service'], true) => ['canSendMail', 'withdraw_request_mail_status_admin', 'withdraw_request', WithdrawRequestMail::class, 'admin_mail'],
            default => null,
        };

        if ($settings === null) {
            return;
        }

        [$mailGate, $mailTemplate, $settingKey, $mailable, $mailStatus] = $settings;

        if (NotificationGate::{$mailGate}($mailTemplate, 'admin', $settingKey)) {
            SendMailNotification::to($this->admins->findSuperAdminEmail(), new $mailable($mailStatus, $event->withdrawRequest));
        }
    }
}
