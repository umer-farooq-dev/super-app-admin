<?php

namespace App\Listeners\Notifications;

use App\Events\Wallet\LoyaltyPointsEarned;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendLoyaltyPointsNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(LoyaltyPointsEarned $event): void
    {
        if (! NotificationGate::allows('customer', 'customer_loyalty_point_earning', 'push_notification_status')) {
            return;
        }

        if (! NotificationRouter::canReachCustomer($event->customer->cm_firebase_token, $event->customer->id)) {
            return;
        }

        $data = NotificationMessages::loyaltyPointsEarned($event->points, $event->pushData);

        NotificationRouter::toCustomer($event->customer->cm_firebase_token, $event->customer->id, $data);
        $this->userNotifications->record($event->customer->id, $data);
    }
}
