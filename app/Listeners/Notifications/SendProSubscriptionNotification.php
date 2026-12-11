<?php

namespace App\Listeners\Notifications;

use App\Events\Account\ProSubscriptionActivated;
use App\Events\Account\ProSubscriptionCanceled;
use App\Events\Account\ProSubscriptionExpired;
use App\Events\Account\ProSubscriptionExpiringSoon;
use App\Models\User;
use App\Services\System\NotificationMessageService;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\NotificationText;

class SendProSubscriptionNotification
{
    public function __construct(
        private readonly NotificationMessageService $notificationMessages,
        private readonly UserNotificationService $userNotifications,
    ) {}

    public function handle(ProSubscriptionActivated|ProSubscriptionCanceled|ProSubscriptionExpired|ProSubscriptionExpiringSoon $event): void
    {
        [$user, $messageKey, $title, $type] = match ($event::class) {
            ProSubscriptionActivated::class => [
                $event->user,
                'subscription_activated',
                $event->renewed ? translate('messages.Subscription Renewed') : translate('messages.Subscription Activated'),
                'customer_subscription_activated',
            ],
            ProSubscriptionCanceled::class => [
                $event->user,
                'subscription_canceled',
                translate('messages.Subscription Canceled'),
                'subscription_canceled',
            ],
            ProSubscriptionExpired::class => [
                $event->subscription->user,
                'subscription_expired',
                translate('messages.Subscription Expire Message'),
                'subscription_expired',
            ],
            ProSubscriptionExpiringSoon::class => [
                $event->subscription->user,
                'subscription_expire_reminder',
                translate('messages.Subscription Expire Reminder'),
                'customer_subscription_expire_reminder',
            ],
        };

        $this->push(
            user: $user,
            messageKey: $messageKey,
            title: $title,
            type: $type,
            dataId: $event->subscription->id,
        );
    }

    private function push(User $user, string $messageKey, string $title, string $type, int|string|null $dataId): void
    {
        if (! NotificationRouter::canReachCustomer($user->cm_firebase_token, $user->id)) {
            return;
        }

        static $messages = [];

        $locale = $user->current_language_key ?: 'en';
        $memoKey = $messageKey.'|'.$locale;

        if (! array_key_exists($memoKey, $messages)) {
            $messages[$memoKey] = $this->notificationMessages->findEnabledWithTranslations(key: $messageKey, locale: $locale);
        }

        if (! $messages[$memoKey]) {
            return;
        }

        $description = NotificationText::format(
            value: $messages[$memoKey]->message,
            user_name: trim($user->f_name.' '.$user->l_name),
        );

        $data = NotificationMessages::proCustomerSubscription($title, $description, $type, $dataId);

        NotificationRouter::toCustomer($user->cm_firebase_token, $user->id, $data);
        $this->userNotifications->record($user->id, $data);
    }
}
