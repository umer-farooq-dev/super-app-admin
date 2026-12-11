<?php

namespace App\Listeners\Notifications;

use App\Events\Store\CampaignJoinRequested;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\CampaignRequestMail;
use App\Mail\VendorCampaignRequestMail;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationGate;

class SendCampaignJoinRequestNotification
{
    public function __construct(private readonly AdminService $admins) {}

    public function handle(CampaignJoinRequested $event): void
    {
        $store = $event->store;

        if (NotificationGate::canSendMail('campaign_request_mail_status_admin', 'admin', 'campaign_join_request')) {
            SendMailNotification::to($this->admins->findSuperAdminEmail(), new CampaignRequestMail($store->name));
        }

        if (NotificationGate::canSendMail('campaign_request_mail_status_store', 'store', 'store_campaign_join_request', storeId: $store->id)) {
            // The store's own email, like its subscription and advertisement mail: a vendor's stores
            // each have one, and this is the store's notification (its own setting), not the vendor's.
            SendMailNotification::to($store->getRawOriginal('email') ?: $store->vendor?->getRawOriginal('email'), new VendorCampaignRequestMail($store->name, 'pending'));
        }
    }
}
