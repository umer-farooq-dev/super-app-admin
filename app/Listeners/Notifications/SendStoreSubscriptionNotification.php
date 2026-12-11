<?php

namespace App\Listeners\Notifications;

use App\Events\Store\StoreSubscriptionPurchased;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\SubscriptionRenewOrShift;
use App\Mail\SubscriptionSuccessful;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use Modules\Rental\Emails\ProviderSubscriptionRenewOrShift;
use Modules\Rental\Emails\ProviderSubscriptionSuccessful;
use Modules\Service\Emails\ProviderSubscriptionRenewOrShift as ServiceProviderSubscriptionRenewOrShift;
use Modules\Service\Emails\ProviderSubscriptionSuccessful as ServiceProviderSubscriptionSuccessful;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendStoreSubscriptionNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(StoreSubscriptionPurchased $event): void
    {
        $store = $event->store;
        $moduleType = $store->module->module_type;
        $isRenewal = $event->type == 'renew';
        // A move to another plan is what the transaction records as `new_plan`. Anything else -- a
        // store's first plan (`first_purchased`, the `new_join` flow) -- is not a shift: it used to
        // fall into the shift branch, so a new store got "Subscription shifted" before
        // "Subscription successful".
        $isShift = ! $isRenewal && $event->transaction->plan_type === 'new_plan';
        $push = $this->pushSettingsFor($moduleType);
        $mail = $this->mailSettingsFor($moduleType);
        $email = $store->getRawOriginal('email');

        if (($isRenewal || $isShift) && NotificationGate::{$push['gate']}($push['audience'], $isRenewal ? $push['renew'] : $push['shift'], 'push_notification_status', storeId: $store->id)) {
            $this->pushToVendor($store, $isRenewal
                ? NotificationMessages::storeSubscription(translate('Subscription Renewed'), translate('Your subscription successfully renewed'))
                : NotificationMessages::storeSubscription(translate('Subscription shifted'), translate('Your subscription successfully shifted')));
        }

        [$mailTemplate, $audience, $settingKey] = $isRenewal ? $mail['renew'] : $mail['shift'];

        if (($isRenewal || $isShift) && NotificationGate::{$mail['gate']}($mailTemplate, $audience, $settingKey, storeId: $store->id)) {
            SendMailNotification::to($email, new $mail['renewOrShiftMail']($event->type, $store->name));
        }

        [$mailTemplate, $audience, $settingKey] = $mail['success'];

        if (NotificationGate::{$mail['gate']}($mailTemplate, $audience, $settingKey, storeId: $store->id)) {
            $invoiceUrl = route('subscription_invoice', ['id' => base64_encode($event->transaction->id)]);
            SendMailNotification::to($email, new $mail['successMail']($store->name, $invoiceUrl));
        }

        if (NotificationGate::{$push['gate']}($push['audience'], $push['success'], 'push_notification_status', storeId: $store->id)) {
            $this->pushToVendor($store, NotificationMessages::subscriptionSuccessful());
        }
    }

    private function pushToVendor(mixed $store, array $data): void
    {
        if (! NotificationRouter::canReachVendor($store->vendor?->firebase_token, $store->vendor_id)) {
            return;
        }

        $data = VendorAudience::tag($data, $store);

        NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
        $this->userNotifications->recordForVendor($store->vendor_id, $data);
    }

    private function pushSettingsFor(?string $moduleType): array
    {
        return match (true) {
            $moduleType == 'rental' => ['gate' => 'allowsForRental', 'audience' => 'provider', 'renew' => 'provider_subscription_renew', 'shift' => 'provider_subscription_shift', 'success' => 'provider_subscription_success'],
            $moduleType == 'service' => ['gate' => 'allowsForService', 'audience' => 'provider', 'renew' => 'service_provider_subscription_renew', 'shift' => 'service_provider_subscription_shift', 'success' => 'service_provider_subscription_success'],
            default => ['gate' => 'allows', 'audience' => 'store', 'renew' => 'store_subscription_renew', 'shift' => 'store_subscription_shift', 'success' => 'store_subscription_success'],
        };
    }

    private function mailSettingsFor(?string $moduleType): array
    {
        return match (true) {
            $moduleType == 'rental' && addon_published_status('Rental') => [
                'gate' => 'canSendRentalMail',
                'renew' => ['rental_subscription_renew_mail_status_provider', 'provider', 'provider_subscription_renew'],
                'shift' => ['rental_subscription_shift_mail_status_provider', 'provider', 'provider_subscription_shift'],
                'success' => ['rental_subscription_successful_mail_status_provider', 'provider', 'provider_subscription_success'],
                'renewOrShiftMail' => ProviderSubscriptionRenewOrShift::class,
                'successMail' => ProviderSubscriptionSuccessful::class,
            ],
            $moduleType == 'service' && service_addon_active() => [
                'gate' => 'canSendServiceMail',
                'renew' => ['service_subscription_renew_mail_status_provider', 'provider', 'service_provider_subscription_renew'],
                'shift' => ['service_subscription_shift_mail_status_provider', 'provider', 'service_provider_subscription_shift'],
                'success' => ['service_subscription_successful_mail_status_provider', 'provider', 'service_provider_subscription_success'],
                'renewOrShiftMail' => ServiceProviderSubscriptionRenewOrShift::class,
                'successMail' => ServiceProviderSubscriptionSuccessful::class,
            ],
            default => [
                'gate' => 'canSendMail',
                'renew' => ['subscription_renew_mail_status_store', 'store', 'store_subscription_renew'],
                'shift' => ['subscription_shift_mail_status_store', 'store', 'store_subscription_shift'],
                'success' => ['subscription_successful_mail_status_store', 'store', 'store_subscription_success'],
                'renewOrShiftMail' => SubscriptionRenewOrShift::class,
                'successMail' => SubscriptionSuccessful::class,
            ],
        };
    }
}
