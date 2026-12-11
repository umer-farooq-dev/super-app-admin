<?php

namespace App\Listeners\Notifications;

use App\Events\Account\DeliveryManWithdrawRequested;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\WithdrawRequestMail;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationGate;

class SendDeliveryManWithdrawRequestNotification
{
    public function __construct(private readonly AdminService $admins) {}

    public function handle(DeliveryManWithdrawRequested $event): void
    {
        if (! NotificationGate::canSendMail('dm_withdraw_request_mail_status_admin', 'admin', 'dm_withdraw_request')) {
            return;
        }

        SendMailNotification::to($this->admins->findSuperAdminEmail(), new WithdrawRequestMail('admin_mail', $event->withdrawRequest, 'dm'));
    }
}
