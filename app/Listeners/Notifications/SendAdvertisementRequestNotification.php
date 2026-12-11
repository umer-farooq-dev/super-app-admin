<?php

namespace App\Listeners\Notifications;

use App\Events\Store\AdvertisementRequested;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\AdminAdversitementMail;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationGate;

class SendAdvertisementRequestNotification
{
    public function __construct(private readonly AdminService $admins) {}

    public function handle(AdvertisementRequested $event): void
    {
        [$settingKey, $mailTemplate, $mailType] = $event->isUpdate
            ? ['advertisement_update', 'update_advertisement_mail_status_admin', 'update_advertisement']
            : ['advertisement_add', 'new_advertisement_mail_status_admin', 'new_advertisement'];

        if (! NotificationGate::canSendMail($mailTemplate, 'admin', $settingKey)) {
            return;
        }

        $advertisement = $event->advertisement;
        $advertisement->loadMissing('store:id,name');

        SendMailNotification::to(
            $this->admins->findSuperAdminEmail(),
            new AdminAdversitementMail($advertisement->store?->name, $mailType, $advertisement->id),
        );
    }
}
