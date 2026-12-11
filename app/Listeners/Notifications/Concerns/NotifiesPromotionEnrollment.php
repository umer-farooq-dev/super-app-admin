<?php

namespace App\Listeners\Notifications\Concerns;

use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Mail\PromotionEnrollmentMail;
use App\Models\BogoOffer;
use App\Models\Store;
use App\Services\Admin\AdminService;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationConfig;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;

trait NotifiesPromotionEnrollment
{
    private array $hydratedStores = [];

    private function pushToStore(string $promotion, $store, string $messageKey, $offer, string $title): void
    {
        $store = $this->hydrate($store);

        if (! NotificationRouter::canReachVendor($store?->vendor?->firebase_token, $store?->vendor_id)) {
            return;
        }

        if (! NotificationGate::allows('store', $this->settingKey($promotion, 'store'), 'push_notification_status', storeId: $store->id)) {
            return;
        }

        $data = NotificationMessages::promotionEnrollment(
            key: $messageKey,
            moduleType: $store->module?->module_type,
            replace: [
                'offerTitle' => $offer?->title ?? '',
                'storeName' => $store->name ?? '',
            ],
            title: $title,
            extra: ['data_id' => (string) ($offer?->id ?? '')],
            payloadType: $this->payloadType($promotion),
        );

        $data = VendorAudience::tag($data, $store);

        NotificationRouter::toVendor($store->vendor->firebase_token, $store->vendor_id, $data);
        app(UserNotificationService::class)->recordForVendor($store->vendor_id, $data);
    }

    private function broadcastToCustomers(string $promotion, $offer, $store): void
    {
        $store = $this->hydrate($store);
        $topic = $this->customerTopic($store);

        if (! $topic || ! $offer?->id) {
            return;
        }

        if (! NotificationGate::allows('customer', $this->customerSettingKey($promotion), 'push_notification_status')) {
            return;
        }

        $claimed = Cache::add(
            "promotion_customer_broadcast:{$promotion}:{$offer->id}:{$store->zone_id}",
            true,
            now()->addDay(),
        );

        if (! $claimed) {
            return;
        }

        $data = NotificationMessages::promotionEnrollment(
            key: $this->customerMessageKey($promotion),
            moduleType: $store->module?->module_type,
            replace: [
                'offerTitle' => $offer->title ?? '',
                'storeName' => $store->name ?? '',
            ],
            title: $promotion === BogoOffer::PROMOTION
                ? translate('messages.New BOGO offer')
                : translate('messages.New Happy Hour offer'),
            extra: [
                'data_id' => (string) $offer->id,
                'store_id' => (string) ($store->id ?? ''),
                'module_id' => (string) ($store->module_id ?? ''),
                'zone_id' => (string) ($store->zone_id ?? ''),
            ],
        );

        SendPushNotification::toTopic($data, $topic, $this->payloadType($promotion));
    }

    private function customerTopic($store): ?string
    {
        $zoneId = $store?->zone_id;
        $moduleId = $store?->module_id;

        if (! $zoneId || ! $moduleId) {
            return null;
        }

        return 'zone_'.$zoneId.'_module_'.$moduleId.'_customer';
    }

    private function mailStore(string $promotion, $store, $offer, string $emailType): void
    {
        $store = $this->hydrate($store);

        if (! $store) {
            return;
        }

        if (! NotificationGate::canSendMail($emailType.'_mail_status_store', 'store', $this->settingKey($promotion, 'store'), storeId: $store->id)) {
            return;
        }

        SendMailNotification::to(
            $store->getRawOriginal('email'),
            new PromotionEnrollmentMail($store->name, $emailType, $offer?->title),
        );
    }

    private function mailAdmin(string $promotion, $store, $offer, string $messageKey): void
    {
        if (! config('mail.status') || ! NotificationGate::allows('admin', $this->settingKey($promotion, 'admin'), 'mail_status')) {
            return;
        }

        $adminEmail = app(AdminService::class)->findSuperAdminEmail();

        if (! $adminEmail) {
            return;
        }

        $store = $this->hydrate($store);

        $subject = NotificationMessages::promotionEnrollment(
            key: $messageKey,
            moduleType: $store?->module?->module_type,
            replace: [
                'offerTitle' => $offer?->title ?? '',
                'storeName' => $store?->name ?? '',
            ],
        )['description'] ?? '';

        SendMailNotification::to(
            $adminEmail,
            new PromotionEnrollmentMail($store?->name, $this->mailType($promotion, 'request'), $offer?->title, $subject),
        );
    }

    private function settingKey(string $promotion, string $audience): string
    {
        return $audience === 'admin'
            ? ($promotion === BogoOffer::PROMOTION ? 'bogo_offer_request' : 'happy_hour_request')
            : ($promotion === BogoOffer::PROMOTION ? 'bogo_offer_enrollment' : 'happy_hour_enrollment');
    }

    private function customerSettingKey(string $promotion): string
    {
        return $promotion === BogoOffer::PROMOTION ? 'customer_bogo_offer' : 'customer_happy_hour_offer';
    }

    private function customerMessageKey(string $promotion): string
    {
        return $promotion === BogoOffer::PROMOTION ? 'customer_bogo_offer_live' : 'customer_happy_hour_offer_live';
    }

    private function payloadType(string $promotion): string
    {
        return $promotion === BogoOffer::PROMOTION ? 'bogo_offer' : 'happy_hour';
    }

    private function messageKey(string $promotion, string $event): string
    {
        $isBogo = $promotion === BogoOffer::PROMOTION;

        return match ($event) {
            'admin_withdrawn' => $isBogo ? 'admin_bogo_offer_withdrawn' : 'admin_happy_hour_withdrawn',
            default => str_replace('{p}', $promotion, $event),
        };
    }

    private function mailType(string $promotion, string $outcome): string
    {
        return $promotion.'_'.$outcome;
    }

    private function hydrate($store): ?Store
    {
        if ($store instanceof Store) {
            return $store->loadMissing(['vendor', 'module', 'zone']);
        }

        if (! $store) {
            return null;
        }

        return $this->hydratedStores[$store] ??= Store::with(['vendor', 'module', 'zone'])->find($store);
    }

    private function guard(callable $send): void
    {
        try {
            $send();
        } catch (\Throwable $exception) {
            Log::channel(NotificationConfig::logChannel())->warning('promotion.notification_failed', [
                'error' => $exception->getMessage(),
                'file' => $exception->getFile().':'.$exception->getLine(),
            ]);
        }
    }
}
