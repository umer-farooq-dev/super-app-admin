<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManWithdrawRequestReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\WithdrawRequestMail;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendDeliveryManWithdrawReviewNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(DeliveryManWithdrawRequestReviewed $event): void
    {
        $withdrawRequest = $event->withdrawRequest;
        $deliveryMan = $withdrawRequest->deliveryman;
        $result = $event->approved ? 'approved' : 'denied';
        $settingKey = $event->approved ? 'deliveryman_withdraw_approve' : 'deliveryman_withdraw_rejaction';

        if (NotificationRouter::canReachDeliveryMan($deliveryMan?->fcm_token, $deliveryMan?->id) && NotificationGate::allows('deliveryman', $settingKey, 'push_notification_status')) {
            $data = NotificationMessages::withdrawRequestProcessed($result);

            NotificationRouter::toDeliveryMan($deliveryMan->fcm_token, $deliveryMan->id, $data, context: ['occurrence' => $withdrawRequest->id]);
            $this->userNotifications->recordForDeliveryMan($withdrawRequest->delivery_man_id, $data, occurrence: $withdrawRequest->id);
        }

        $mailTemplate = $event->approved ? 'withdraw_approve_mail_status_dm' : 'withdraw_deny_mail_status_dm';

        if (NotificationGate::canSendMail($mailTemplate, 'deliveryman', $settingKey)) {
            SendMailNotification::to($deliveryMan?->getRawOriginal('email'), new WithdrawRequestMail($result, $withdrawRequest, 'dm'));
        }
    }
}
