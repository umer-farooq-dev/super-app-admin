<?php

namespace App\Listeners\Notifications;

use App\Events\Store\CampaignJoinRequestReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Mail\VendorCampaignRequestMail;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

class SendCampaignJoinReviewNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(CampaignJoinRequestReviewed $event): void
    {
        $store = $event->store;
        $settingKey = $event->approved ? 'store_campaign_join_approval' : 'store_campaign_join_rejaction';

        if (NotificationGate::allows('store', $settingKey, 'push_notification_status', storeId: $store->id) && NotificationRouter::canReachVendor($store->vendor?->firebase_token, $store->vendor_id)) {
            $data = $event->approved
                ? NotificationMessages::campaignNotice($event->campaign, translate('Campaign Request Approved'), translate('Campaign Request Has Been Approved By Admin'))
                : NotificationMessages::campaignNotice($event->campaign, translate('Campaign Request Rejected'), translate('Campaign Request Has Been Rejected By Admin'));

            $data = VendorAudience::tag($data, $store);

            NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
            $this->userNotifications->recordForVendor($store->vendor_id, $data);
        }

        $mailTemplate = $event->approved ? 'campaign_approve_mail_status_store' : 'campaign_deny_mail_status_store';

        if (NotificationGate::canSendMail($mailTemplate, 'store', $settingKey, storeId: $store->id)) {
            SendMailNotification::to(
                // The store's own email: this is the store's notification, not the vendor's.
                $store->getRawOriginal('email') ?: $store->vendor?->getRawOriginal('email'),
                new VendorCampaignRequestMail($store->name, $event->approved ? 'approved' : 'denied'),
            );
        }
    }
}
