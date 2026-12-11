<?php

namespace App\Listeners\Notifications;

use App\Events\Account\MonthlyOrderReminderDue;
use App\Services\System\NotificationMessageService;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\NotificationText;

class SendMonthlyOrderReminderNotification
{
    public function __construct(
        private readonly UserNotificationService $userNotifications,
        private readonly NotificationMessageService $notificationMessages,
    ) {}

    public function handle(MonthlyOrderReminderDue $event): void
    {
        $reminder = $event->reminder;
        $user = $reminder->user;

        if (! $user || ! NotificationRouter::canReachCustomer($user->cm_firebase_token, $user->id)) {
            return;
        }

        $notification = $this->notificationMessages->findEnabledWithTranslations(key: 'monthly_order_reminder', locale: $user->current_language_key ?: 'en');

        $message = $notification ? ($notification->translations->first()->value ?? $notification->message) : null;

        if (trim((string) $message) === '') {
            return;
        }

        $body = NotificationText::format(
            value: $message,
            user_name: trim(($user->f_name ?? '').' '.($user->l_name ?? '')),
        );

        $data = NotificationMessages::monthlyOrderReminder(translate('Time to Reorder!'), $body, $reminder->order_id, $reminder->id);

        NotificationRouter::toCustomer($user->cm_firebase_token, $user->id, $data);
        $this->userNotifications->record($user->id, $data);

        $reminder->update([
            'status' => 'sent',
            'notified_at' => now(),
        ]);
    }
}
