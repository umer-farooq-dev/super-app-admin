<?php

namespace App\Listeners\Notifications;

use App\Events\Account\CustomerStatusChanged;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\UserStatus;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;

class SendCustomerStatusNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(CustomerStatusChanged $event): void
    {
        $customer = $event->customer;
        $settingKey = $event->active ? 'customer_account_unblock' : 'customer_account_block';

        if (NotificationRouter::canReachCustomer($customer->cm_firebase_token, $customer->id) && NotificationGate::allows('customer', $settingKey, 'push_notification_status')) {
            $data = $event->active ? NotificationMessages::accountActivated() : NotificationMessages::accountBlocked();

            NotificationRouter::toCustomer($customer->cm_firebase_token, $customer->id, $data);
            $this->userNotifications->record($customer->id, $data);
        }

        $mailTemplate = $event->active ? 'unsuspend_mail_status_user' : 'suspend_mail_status_user';

        if (NotificationGate::canSendMail($mailTemplate, 'customer', $settingKey)) {
            SendMailNotification::to(
                $customer->getRawOriginal('email'),
                new UserStatus($event->active ? 'unsuspended' : 'suspended', $customer->f_name.' '.$customer->l_name),
            );
        }
    }
}
