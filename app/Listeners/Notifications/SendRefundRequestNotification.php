<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderRefundRequested;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\RefundRequest;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationGate;

class SendRefundRequestNotification
{
    public function __construct(private readonly AdminService $admins) {}

    public function handle(OrderRefundRequested $event): void
    {
        if (NotificationGate::canSendMail('refund_request_mail_status_admin', 'admin', 'order_refund_request')) {
            SendMailNotification::to($this->admins->findSuperAdminEmail(), new RefundRequest($event->order->id));
        }
    }
}
