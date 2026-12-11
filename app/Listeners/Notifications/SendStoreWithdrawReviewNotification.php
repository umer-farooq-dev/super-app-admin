<?php

namespace App\Listeners\Notifications;

use App\Events\Store\StoreWithdrawRequestReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\WithdrawRequestMail;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use Modules\Rental\Emails\ProviderWithdrawRequestMail;
use Modules\Service\Emails\ProviderWithdrawRequestMail as ServiceProviderWithdrawRequestMail;
use App\Support\Notification\NotificationRouter;

class SendStoreWithdrawReviewNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(StoreWithdrawRequestReviewed $event): void
    {
        $withdrawRequest = $event->withdrawRequest;
        $withdrawRequest->loadMissing('vendor.stores.module');
        $vendor = $withdrawRequest->vendor;
        $store = $vendor?->stores[0];
        $moduleType = $store?->module->module_type;
        $result = $event->approved ? 'approved' : 'denied';

        [$pushGate, $mailGate, $audience, $settingKey, $mailTemplate] = $this->settingsFor($moduleType, $event->approved);

        if (NotificationGate::{$pushGate}($audience, $settingKey, 'push_notification_status', storeId: $store->id) == 1 && NotificationRouter::canReachVendor($vendor?->firebase_token, $vendor?->id)) {
            $data = NotificationMessages::withdrawRequestProcessed($result);

            NotificationRouter::toVendor($vendor->firebase_token, $vendor->id, $data, context: ['occurrence' => $withdrawRequest->id]);
            $this->userNotifications->recordForVendor($withdrawRequest->vendor_id, $data, occurrence: $withdrawRequest->id);
        }

        if (NotificationGate::{$mailGate}($mailTemplate, $audience, $settingKey, storeId: $store->id)) {
            SendMailNotification::to($vendor->getRawOriginal('email'), $this->mailFor($moduleType, $result, $withdrawRequest));
        }
    }

    private function settingsFor(?string $moduleType, bool $approved): array
    {
        return match (true) {
            $moduleType == 'rental' => $approved
                ? ['allowsForRental', 'canSendRentalMail', 'provider', 'provider_withdraw_approve', 'rental_withdraw_approve_mail_status_provider']
                : ['allowsForRental', 'canSendRentalMail', 'provider', 'provider_withdraw_rejaction', 'rental_withdraw_deny_mail_status_provider'],
            $moduleType == 'service' => $approved
                ? ['allowsForService', 'canSendServiceMail', 'provider', 'service_provider_withdraw_approve', 'service_withdraw_approve_mail_status_provider']
                : ['allowsForService', 'canSendServiceMail', 'provider', 'service_provider_withdraw_rejaction', 'service_withdraw_deny_mail_status_provider'],
            default => $approved
                ? ['allows', 'canSendMail', 'store', 'store_withdraw_approve', 'withdraw_approve_mail_status_store']
                : ['allows', 'canSendMail', 'store', 'store_withdraw_rejaction', 'withdraw_deny_mail_status_store'],
        };
    }

    private function mailFor(?string $moduleType, string $result, mixed $withdrawRequest): mixed
    {
        return match (true) {
            $moduleType == 'rental' && addon_published_status('Rental') => new ProviderWithdrawRequestMail($result, $withdrawRequest),
            $moduleType == 'service' && service_addon_active() => new ServiceProviderWithdrawRequestMail($result, $withdrawRequest),
            default => new WithdrawRequestMail($result, $withdrawRequest),
        };
    }
}
